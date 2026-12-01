<?php
	/*
	 * 後端代理：瀏覽器 → api/web/*.php → JTG_*.php
	 *
	 * 目的：系統層級的 SSO Token 只留在伺服器，不再送到瀏覽器。
	 *  1. 以 Session 確認登入者（未登入 401）
	 *  2. 依「API＋HTTP 方法＋角色」檢查權限（不符 403）
	 *  3. 寫入請求檢查 CSRF token
	 *  4. 機構資料隔離：非 superuser 強制使用登入者的 facility_id；
	 *     修改／刪除前先查詢該筆資料，確認屬於登入者機構
	 *  5. 由伺服器帶 Bearer Token 轉呼叫 JTG_*.php，原樣回傳結果
	 *
	 * 使用方式：api/web/<名稱>.php 設定 $GW_PROXY_TARGET 後 require 本檔。
	 */
	include_once(__DIR__.'/entry.php');
	header('Content-Type: application/json; charset=utf-8');

	const GW_ROLES_ALL   = ['superuser', 'admin', 'manager', 'operator', 'user'];
	const GW_ROLES_WRITE = ['superuser', 'admin', 'manager', 'operator'];

	// 權限表（2026-12-01 確認）
	$GW_PROXY_RULES = [
		'measure'      => ['file' => 'JTG_measure.php',      'read' => GW_ROLES_ALL,   'write' => GW_ROLES_WRITE,         'facility' => true ],
		'device'       => ['file' => 'JTG_device.php',       'read' => GW_ROLES_ALL,   'write' => GW_ROLES_WRITE,         'facility' => false],
		'devselection' => ['file' => 'JTG_devselection.php', 'read' => GW_ROLES_ALL,   'write' => GW_ROLES_WRITE,         'facility' => false],
		'hostconfig'   => ['file' => 'JTG_hostconfig.php',   'read' => GW_ROLES_ALL,   'write' => ['superuser', 'admin'], 'facility' => false],
		'member'       => ['file' => 'JTG_member.php',       'read' => ['superuser'],  'write' => ['superuser'],          'facility' => false],
		'facility'     => ['file' => 'JTG_facility.php',     'read' => ['superuser'],  'write' => ['superuser'],          'facility' => false],
	];

	function gw_proxy_fail($http, $code, $msg)
	{
		http_response_code($http);
		echo json_encode(['status' => 'false', 'code' => $code, 'responseMessage' => $msg, 'data' => ''], JSON_UNESCAPED_UNICODE);
		exit;
	}

	// 移除前端傳入的 sso_token（不論單筆或多筆）
	function gw_proxy_strip_token($p)
	{
		if (!is_array($p)) return $p;
		unset($p['sso_token']);
		foreach ($p as $k => $v) if (is_int($k) && is_array($v)) unset($p[$k]['sso_token']);
		return $p;
	}

	// 呼叫 JTG API；token 失效時自動換新再試一次
	function gw_proxy_call($file, $method, $params, &$http_code)
	{
		global $g_root_url;
		$url = rtrim($g_root_url, '/').'/api/'.$file;
		for ($attempt = 0; $attempt < 2; $attempt++) {
			$token = getGoldenKey($attempt > 0);
			$ch = curl_init();
			$headers = ['Accept: application/json', 'Authorization: Bearer '.$token];
			if ($method === 'GET') {
				curl_setopt($ch, CURLOPT_URL, $url.(empty($params) ? '' : '?'.http_build_query($params)));
			} else {
				curl_setopt($ch, CURLOPT_URL, $url);
				curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
				curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params, JSON_UNESCAPED_UNICODE));
				$headers[] = 'Content-Type: application/json';
			}
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_TIMEOUT, 120);
			$body = curl_exec($ch);
			$err  = curl_error($ch);
			$http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($body === false) gw_proxy_fail(502, '0x0502', '後端 API 連線失敗：'.$err);

			// Token 失效：格式錯誤／過期（0x020E、0x0205 且訊息含 token），
			// 或系統帳號 api_key 已更換（0x0206「請重新輸入密碼」）→ 換新 Token 重試一次
			$res = json_decode($body, true);
			$code = is_array($res) ? (string)($res['code'] ?? '') : '';
			$msg  = is_array($res) ? (string)($res['responseMessage'] ?? '') : '';
			$token_err = is_array($res) && ($res['status'] ?? '') === 'false' && (
			                 (in_array($code, ['0x020E', '0x0205'], true) && stripos($msg, 'token') !== false)
			              || ($code === '0x0206' && $msg === '請重新輸入密碼'));
			if (!$token_err) return $body;
		}
		return $body;
	}

	// 從 JTG GET 回應取出資料列（相容 data 或 data.data 兩種格式）
	function gw_proxy_rows($body)
	{
		$res = json_decode($body, true);
		if (!is_array($res) || ($res['status'] ?? '') !== 'true') return [];
		$d = $res['data'] ?? [];
		if (is_array($d) && isset($d['data']) && is_array($d['data'])) $d = $d['data'];
		return is_array($d) ? array_values(array_filter($d, 'is_array')) : [];
	}

	// ------------------------------------------------------------------
	$target = $GW_PROXY_TARGET ?? '';
	if (!isset($GW_PROXY_RULES[$target])) gw_proxy_fail(404, '0x0404', 'Unknown API');
	$rule   = $GW_PROXY_RULES[$target];
	$user   = requireApiLogin();
	$role   = $user['role'];
	$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

	if (!in_array($method, ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'], true)) gw_proxy_fail(405, '0x0405', 'Method not allowed');
	$is_write = ($method !== 'GET');

	// 權限
	if (!in_array($role, $is_write ? $rule['write'] : $rule['read'], true)) {
		gw_proxy_fail(403, '0x0403', '權限不足：角色 ['.$role.'] 不可'.($is_write ? '修改' : '讀取').'此資料');
	}
	// CSRF
	if ($is_write && !gw_csrf_check()) gw_proxy_fail(403, '0x0403', 'CSRF 驗證失敗，請重新整理頁面後再試');

	// 解析參數
	if ($method === 'GET') {
		$params = $_GET;
	} else {
		$params = json_decode(file_get_contents('php://input'), true);
		if (!is_array($params)) $params = ($method === 'DELETE') ? $_GET : [];
	}
	$params = gw_proxy_strip_token($params);

	// 機構資料隔離
	if ($rule['facility'] && $role !== 'superuser') {
		$fid = (int)($user['facility_id'] ?? 0);
		if ($fid <= 0) gw_proxy_fail(403, '0x0403', '帳號未設定所屬機構，無法存取此資料');

		if ($method === 'GET') {
			$params['facility_id'] = $fid;
		} else {
			$is_list = isset($params[0]) && is_array($params[0]);
			if ($is_list) {
				foreach ($params as $k => $item) if (is_array($item)) $params[$k]['facility_id'] = $fid;
			} else if ($method !== 'DELETE') {
				$params['facility_id'] = $fid;
			}

			// 修改／刪除：先確認每一筆資料都屬於登入者機構
			if ($method !== 'POST') {
				$targets = $is_list ? $params : [$params];
				foreach ($targets as $t) {
					$id  = isset($t['id']) && is_numeric($t['id']) ? (int)$t['id'] : 0;
					$sid = isset($t['sid']) ? trim((string)$t['sid']) : '';
					if ($id <= 0 && $sid === '') gw_proxy_fail(400, '0x0400', '修改／刪除須指定 id 或 sid');
					$q = ['facility_id' => $fid];
					if ($id > 0) $q['id'] = $id; else $q['sid'] = $sid;
					$hc = 0;
					$rows = gw_proxy_rows(gw_proxy_call($rule['file'], 'GET', $q, $hc));
					$owned = false;
					foreach ($rows as $r) {
						$match = ($id > 0) ? ((int)($r['id'] ?? 0) === $id) : ((string)($r['sid'] ?? '') === $sid);
						if ($match && (int)($r['facility_id'] ?? 0) === $fid) { $owned = true; break; }
					}
					if (!$owned) gw_proxy_fail(403, '0x0403', '無權限修改其他機構的資料（或資料不存在）');
				}
			}
		}
	}

	// 轉呼叫
	$http = 0;
	$body = gw_proxy_call($rule['file'], $method, $params, $http);
	if ($http >= 400) http_response_code($http);
	echo $body;
