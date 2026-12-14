<?php
	/*********************************************************/
	/*                                                       */
	/*  passport.php : JtgHealth 以諾歐 pcLogin 換取 sso_token */
	/*                                                       */
	/*  由 entry.php 載入。對應弱掃第 2 階段：                 */
	/*  JtgHealth S-01（寫死的 gateway_api_key）、            */
	/*  gwapi M-03 / M-04（api_key 即密碼、token 含密碼不過期）。*/
	/*                                                       */
	/*  流程：用戶端送諾歐帳密與 MAC → gwapi 自行呼叫諾歐        */
	/*  pcLogin 驗證 → 通過後發隨機 sso_token（資料庫只存雜湊）。 */
	/*                                                       */
	/*********************************************************/

	define('PASSPORT_TOKEN_PREFIX', 'jtp_');

	// 是否為 passport 發出的 token（舊 token 是 AES 加密字串，不會以 jtp_ 開頭）
	function passport_is_token($val)
	{
		return is_string($val) && strncmp($val, PASSPORT_TOKEN_PREFIX, strlen(PASSPORT_TOKEN_PREFIX)) === 0;
	}

	function passport_hash($token)
	{
		return hash('sha256', $token);
	}

	// 產生新 token：jtp_ + 32 bytes 亂數（base64url）
	function passport_new_token()
	{
		return PASSPORT_TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}

	// 是否經由 HTTPS 呼叫（本機測試例外）
	function passport_is_secure_request()
	{
		if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
		if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') return true;
		$addr = $_SERVER['REMOTE_ADDR'] ?? '';
		return in_array($addr, ['127.0.0.1', '::1'], true);
	}

	// 限制失敗次數：同一 IP 或同一 MAC 在時間窗內失敗太多次即暫停
	// 使用 REMOTE_ADDR（不採用可偽造的 X-Forwarded-For）
	function passport_is_blocked($link, $ip, $mac)
	{
		global $g_passport_max_fail, $g_passport_fail_window_min;
		$sql = "SELECT COUNT(*) FROM api_passport_attempt
				WHERE success = 0 AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
				  AND (remote_ip = ? OR (? <> '' AND pc_mac = ?))";
		$stmt = mysqli_prepare($link, $sql);
		if (!$stmt) return false;
		$win = (int)$g_passport_fail_window_min;
		mysqli_stmt_bind_param($stmt, "isss", $win, $ip, $mac, $mac);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_bind_result($stmt, $cnt);
		mysqli_stmt_fetch($stmt);
		mysqli_stmt_close($stmt);
		return ((int)$cnt >= (int)$g_passport_max_fail);
	}

	function passport_record_attempt($link, $ip, $mac, $account, $success, $reason)
	{
		$sql = "INSERT INTO api_passport_attempt (remote_ip, pc_mac, account, success, reason, created_at)
				VALUES (?, ?, ?, ?, ?, NOW())";
		$stmt = mysqli_prepare($link, $sql);
		if (!$stmt) return;
		$ok = $success ? 1 : 0;
		$account = mb_substr((string)$account, 0, 100, 'UTF-8');
		$reason  = mb_substr((string)$reason, 0, 200, 'UTF-8');
		mysqli_stmt_bind_param($stmt, "sssis", $ip, $mac, $account, $ok, $reason);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
	}

	// 由 gwapi 呼叫諾歐 pcLogin（與 JtgHealth ApiNeo.pcLogin 相同的請求格式）
	// 成功回傳 ['ok'=>true, 'facilities'=>[...]]；失敗回傳 ['ok'=>false, 'reason'=>...]
	function passport_neo_login($account, $password, $mac)
	{
		global $g_neo_api_url;
		if (empty($g_neo_api_url)) return ['ok' => false, 'reason' => 'neo url not configured'];

		$url  = rtrim($g_neo_api_url, '/') . '/backstage/auth/pcLogin';
		$body = json_encode(['account' => $account, 'password' => $password, 'pc_authorization' => $mac], JSON_UNESCAPED_UNICODE);

		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8', 'Accept: application/json'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
		]);
		$resp = curl_exec($ch);
		$err  = curl_error($ch);
		curl_close($ch);

		if ($resp === false) return ['ok' => false, 'reason' => 'neo unreachable: ' . $err];

		$json = json_decode($resp, true);
		if (!is_array($json)) return ['ok' => false, 'reason' => 'neo invalid response'];

		$status = $json['status'] ?? null;
		$access = $json['result']['identity']['access_token'] ?? '';
		if ((string)$status === '200' && is_string($access) && $access !== '') {
			$facilities = $json['result']['facilities'] ?? [];
			return ['ok' => true, 'facilities' => is_array($facilities) ? $facilities : []];
		}
		return ['ok' => false, 'reason' => 'neo login rejected (status ' . (is_scalar($status) ? $status : '?') . ')'];
	}

	// 取得 passport token 對應的 API 使用者（與 JTG_exhancetoken 相同的 data_user 帳號）
	function passport_api_member($link)
	{
		global $g_k;
		$stmt = mysqli_prepare($link, "SELECT mid FROM data_user WHERE pwd = ? LIMIT 1");
		if (!$stmt) return '';
		mysqli_stmt_bind_param($stmt, "s", $g_k);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_bind_result($stmt, $mid);
		$found = mysqli_stmt_fetch($stmt);
		mysqli_stmt_close($stmt);
		return $found ? (string)$mid : '';
	}

	// 發出新 token，回傳 [token, expires_in 秒]
	function passport_issue_token($link, $member_id, $account, $mac, $facilities, $ip, $app_version)
	{
		global $g_token_expire_sec;
		$token   = passport_new_token();
		$hash    = passport_hash($token);
		$ttl     = (int)$g_token_expire_sec;
		$fac     = json_encode($facilities, JSON_UNESCAPED_UNICODE);
		$account = mb_substr((string)$account, 0, 100, 'UTF-8');
		$app_version = mb_substr((string)$app_version, 0, 30, 'UTF-8');

		$sql = "INSERT INTO api_session (token_hash, member_id, account, pc_mac, facilities, remote_ip, app_version, created_at, expires_at, revoked)
				VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND), 0)";
		$stmt = mysqli_prepare($link, $sql);
		if (!$stmt) return [null, 0];
		mysqli_stmt_bind_param($stmt, "sssssssi", $hash, $member_id, $account, $mac, $fac, $ip, $app_version, $ttl);
		$ok = mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
		return $ok ? [$token, $ttl] : [null, 0];
	}

	// 驗證 passport token；格式與 validToken4ApiUser 的回傳相同
	function passport_valid_token($val, &$member_id)
	{
		$remote_ip = get_remote_ip();
		$db = new CXDB($remote_ip);
		$link = null;
		$data = result_message("false", "0x0205", "token is invalid or expired", array());
		try {
			$conn = $db->connect($link, "", "");
			if ($conn["status"] != "true") return $conn;

			$hash = passport_hash($val);
			$sql = "SELECT s.member_id FROM api_session s
					INNER JOIN data_user u ON u.mid = s.member_id
					WHERE s.token_hash = ? AND s.revoked = 0 AND s.expires_at > NOW() LIMIT 1";
			$stmt = mysqli_prepare($link, $sql);
			if ($stmt) {
				mysqli_stmt_bind_param($stmt, "s", $hash);
				mysqli_stmt_execute($stmt);
				mysqli_stmt_bind_result($stmt, $mid);
				if (mysqli_stmt_fetch($stmt)) {
					$member_id = (string)$mid;
					$data = result_message("true", "0x0200", "token is validate.", array());
				}
				mysqli_stmt_close($stmt);
			}
		} catch (Exception $e) {
			error_log('passport_valid_token: ' . $e->getMessage());
			$data = result_message("false", "0x0205", "token validate error", array());
		} finally {
			close_connection_finally($link, $remote_ip, $member_id);
		}
		return $data;
	}
?>
