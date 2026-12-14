<?php
	/*********************************************************/
	/*                                                       */
	/*  security.php : 後台登入 session、輸入驗證、輸出跳脫    */
	/*                                                       */
	/*  由 entry.php 載入。對應弱掃報告                       */
	/*  gwapi_semgrep_report.v01 的 M-01、M-02 與 S 系列項目。 */
	/*                                                       */
	/*********************************************************/

	define('SEC_LOGIN_KEY', 'jtg_backend_login');
	define('SEC_LOGIN_TTL', 86400); // 與原本 cookie 有效期相同：24 小時

	// 啟動 session（HttpOnly、SameSite=Lax；HTTPS 時加上 Secure）
	function sec_start_session()
	{
		if (session_status() === PHP_SESSION_ACTIVE) return;
		if (headers_sent()) return;
		$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
		session_set_cookie_params([
			'lifetime' => 0,
			'path'     => '/',
			'secure'   => $https,
			'httponly' => true,
			'samesite' => 'Lax',
		]);
		session_start();
	}

	// 登入成功後寫入伺服器端 session（取代可被偽造的 cookie）
	function sec_login_user($acc_id, $acc_name, $user_role)
	{
		sec_start_session();
		session_regenerate_id(true);
		$_SESSION[SEC_LOGIN_KEY] = [
			'acc_id'    => (string)$acc_id,
			'acc_name'  => (string)$acc_name,
			'user_role' => (string)$user_role,
			'login_at'  => time(),
		];
	}

	// 取得目前登入者；未登入或逾時回傳 null
	function sec_get_login()
	{
		sec_start_session();
		$info = $_SESSION[SEC_LOGIN_KEY] ?? null;
		if (!is_array($info)) return null;
		if (time() - (int)($info['login_at'] ?? 0) > SEC_LOGIN_TTL) {
			unset($_SESSION[SEC_LOGIN_KEY]);
			return null;
		}
		return $info;
	}

	// 登出：清除 session 與舊版登入 cookie
	function sec_logout()
	{
		sec_start_session();
		$_SESSION = [];
		if (session_status() === PHP_SESSION_ACTIVE) {
			$p = session_get_cookie_params();
			setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'httponly' => true, 'samesite' => 'Lax']);
			session_destroy();
		}
		foreach (['acc_id', 'acc_name', 'user_role'] as $c) {
			setcookie($c, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
		}
	}

	// 後台 API 用：未登入時回傳 JSON 錯誤並結束
	function sec_require_login_json()
	{
		if (sec_get_login() !== null) return;
		if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
		echo json_encode(result_message("false", "0x0205", "尚未登入或登入已逾時，請重新登入", array()), JSON_UNESCAPED_UNICODE);
		exit;
	}

	// 資料表名稱：只允許英數底線，且必須存在於目前資料庫
	function sec_is_valid_table($link, $table)
	{
		if (!is_string($table) || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $table)) return false;
		if (!$link) return false;
		$stmt = mysqli_prepare($link, "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1");
		if (!$stmt) return false;
		mysqli_stmt_bind_param($stmt, "s", $table);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_store_result($stmt);
		$ok = (mysqli_stmt_num_rows($stmt) > 0);
		mysqli_stmt_close($stmt);
		return $ok;
	}

	// 欄位名稱（可含反引號）
	function sec_is_identifier($s)
	{
		return is_string($s) && preg_match('/^`?[A-Za-z0-9_]{1,64}`?$/', $s);
	}

	// SELECT 欄位清單：* 或以逗號分隔的欄位名稱
	function sec_is_select_list($s)
	{
		return is_string($s) && preg_match('/^\s*(\*|`?[A-Za-z0-9_]+`?(\s*,\s*`?[A-Za-z0-9_]+`?)*)\s*$/', $s);
	}

	// ORDER BY 內容：欄位 [ASC|DESC] [, 欄位 [ASC|DESC] ...]
	function sec_is_sort_list($s)
	{
		return is_string($s) && preg_match('/^\s*`?[A-Za-z0-9_]+`?(\s+(ASC|DESC))?(\s*,\s*`?[A-Za-z0-9_]+`?(\s+(ASC|DESC))?)*\s*$/i', $s);
	}

	// 排序方向
	function sec_sort_dir($s, $default = 'ASC')
	{
		$s = strtoupper(trim((string)$s));
		return ($s === 'ASC' || $s === 'DESC') ? $s : $default;
	}

	// 識別用代碼（mode 等）：只保留英數底線與減號
	function sec_code($s)
	{
		return preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$s);
	}

	// 純數字（記錄編號等）；不符合回傳空字串
	function sec_digits($s)
	{
		$s = trim((string)$s);
		return preg_match('/^\d{1,20}$/', $s) ? $s : '';
	}

	// SQL 字串值跳脫（字串需放在引號內使用）
	function sec_sql($link, $v)
	{
		return mysqli_real_escape_string($link, (string)$v);
	}

	// 上傳/輸出檔案的相對路徑：不可為絕對路徑、不可含 .. 或磁碟代號
	function sec_is_safe_rel_path($path)
	{
		$path = (string)$path;
		if ($path === '') return true;
		if (strpos($path, "\0") !== false) return false;
		if (preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $path)) return false;
		if (preg_match('#^([\\\\/]|[A-Za-z]:)#', $path)) return false;
		return true;
	}

	// 檔名（不含路徑）：不可含路徑分隔、.. 或控制字元
	function sec_is_safe_filename($name)
	{
		$name = (string)$name;
		if ($name === '' || strpos($name, '..') !== false) return false;
		return !preg_match('#[\\\\/:*?"<>|\x00-\x1F]#', $name);
	}

	// 副檔名白名單
	function sec_allowed_ext($ext, $kind)
	{
		$ext = strtolower((string)$ext);
		$allow = [
			'image'      => ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'],
			'pdf'        => ['pdf'],
			'attachment' => ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'pdf', 'txt', 'csv', 'xls', 'xlsx', 'doc', 'docx', 'ppt', 'pptx', 'zip'],
		];
		return in_array($ext, $allow[$kind] ?? [], true);
	}

	// HTML 輸出跳脫
	function sec_h($v)
	{
		return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
	}
?>
