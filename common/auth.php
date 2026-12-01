<?php
	/*
	 * 伺服器端 Session 身分驗證
	 *
	 * 登入狀態只存在伺服器端 $_SESSION['gw_auth']，瀏覽器只持有 Session ID。
	 * 不再信任用戶端 Cookie（acc_id / acc_name / user_role），因為那些值可以被任意偽造。
	 *
	 *  - gw_session_start()  啟動 Session（HttpOnly、SameSite=Lax、HTTPS 時加 Secure）
	 *  - gw_login_user()     登入成功後呼叫：更換 Session ID 並寫入使用者資訊
	 *  - gw_current_user()   取得目前登入者，未登入或逾時回傳 null
	 *  - requireLogin()      頁面用：未登入導向登入頁
	 *  - requireApiLogin()   API 用：未登入回 401 JSON
	 *  - gw_logout()         清除 Session 與舊版登入 Cookie
	 */

	define('GW_SESSION_NAME'    , 'GWAPISESSID');
	define('GW_SESSION_LIFETIME', 24 * 60 * 60); // 登入後最長有效 24 小時（與舊版 Cookie 相同）

	function gw_is_https()
	{
		if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') return true;
		if (($_SERVER['SERVER_PORT'] ?? '') == 443) return true;
		if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return true;
		return false;
	}

	function gw_session_start()
	{
		if (PHP_SAPI === 'cli') return;
		if (session_status() === PHP_SESSION_ACTIVE) return;
		if (headers_sent()) return;

		ini_set('session.use_strict_mode', '1');
		ini_set('session.use_only_cookies', '1');
		ini_set('session.cookie_httponly', '1');
		session_name(GW_SESSION_NAME);
		session_set_cookie_params([
			'lifetime' => 0,        // 關閉瀏覽器即失效；伺服器端另有 24 小時上限
			'path'     => '/',
			'secure'   => gw_is_https(),
			'httponly' => true,
			'samesite' => 'Lax',
		]);
		session_start();
	}

	function gw_login_user($acc_id, $acc_name, $role, $sso_token = '', $facility_id = 0)
	{
		gw_session_start();
		session_regenerate_id(true); // 防止 Session Fixation
		$_SESSION['gw_auth'] = [
			'acc_id'      => (string)$acc_id,
			'acc_name'    => (string)$acc_name,
			'role'        => (string)$role,
			'facility_id' => (int)$facility_id, // 機構資料隔離用（api/web/* 代理會強制套用）
			'login_at'    => time(),
		];
		$_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
		if (!empty($sso_token)) $_SESSION['sso_token'] = $sso_token;
	}

	// CSRF token：頁面載入時輸出給 JS，非 GET 請求須以 X-CSRF-Token header 回傳
	function gw_csrf_token()
	{
		gw_session_start();
		if (empty($_SESSION['gw_csrf'])) $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
		return $_SESSION['gw_csrf'];
	}

	function gw_csrf_check()
	{
		$sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
		$real = $_SESSION['gw_csrf'] ?? '';
		return ($sent !== '' && $real !== '' && hash_equals($real, $sent));
	}

	// 輸出到頁面 <script> 內：包裝 window.fetch，所有非 GET 請求自動帶上 X-CSRF-Token
	function gw_csrf_fetch_js()
	{
		$t = json_encode(gw_csrf_token());
		return "(function () {\n".
		       "            const csrf = {$t};\n".
		       "            const origFetch = window.fetch.bind(window);\n".
		       "            window.fetch = function (url, opts) {\n".
		       "                opts = opts || {};\n".
		       "                const m = (opts.method || 'GET').toUpperCase();\n".
		       "                if (m !== 'GET' && m !== 'HEAD') {\n".
		       "                    const h = new Headers(opts.headers || {});\n".
		       "                    h.set('X-CSRF-Token', csrf);\n".
		       "                    opts.headers = h;\n".
		       "                }\n".
		       "                return origFetch(url, opts);\n".
		       "            };\n".
		       "        })();";
	}

	function gw_current_user()
	{
		gw_session_start();
		$u = $_SESSION['gw_auth'] ?? null;
		if (!is_array($u) || empty($u['acc_id'])) return null;
		if (time() - (int)($u['login_at'] ?? 0) > GW_SESSION_LIFETIME) {
			gw_logout();
			return null;
		}
		return $u;
	}

	// 依目前請求推算專案根目錄的網址路徑，不受 $g_root_url（正式/本機）設定影響
	function gw_login_url()
	{
		global $g_root_url;
		$root   = realpath(dirname(__DIR__));
		$script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
		$name   = $_SERVER['SCRIPT_NAME'] ?? '';
		if ($root && $script && $name !== '' && stripos($script, $root) === 0) {
			$rel   = trim(str_replace('\\', '/', substr(dirname($script), strlen($root))), '/');
			$depth = ($rel === '') ? 0 : substr_count($rel, '/') + 1;
			$base  = str_replace('\\', '/', dirname($name));
			for ($i = 0; $i < $depth; $i++) $base = str_replace('\\', '/', dirname($base));
			$segs = array_map('rawurlencode', explode('/', trim($base, '/')));
			return '/'.implode('/', array_filter($segs, 'strlen')).'/login.php';
		}
		return rtrim((string)$g_root_url, '/').'/login.php';
	}

	function requireLogin()
	{
		$u = gw_current_user();
		if ($u === null) {
			header('Location: '.gw_login_url());
			exit;
		}
		return $u;
	}

	function requireApiLogin()
	{
		$u = gw_current_user();
		if ($u === null) {
			http_response_code(401);
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['status' => 'false', 'code' => '0x0401', 'responseMessage' => '尚未登入或登入已逾時', 'data' => ''], JSON_UNESCAPED_UNICODE);
			exit;
		}
		return $u;
	}

	function gw_logout()
	{
		gw_session_start();
		$_SESSION = [];
		if (session_status() === PHP_SESSION_ACTIVE) {
			$p = session_get_cookie_params();
			setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
			session_destroy();
		}
		// 清除舊版登入 Cookie
		foreach (['acc_id', 'acc_name', 'user_role', 'sso_token'] as $c) {
			if (isset($_COOKIE[$c])) setcookie($c, '', ['expires' => time() - 3600, 'path' => '/']);
		}
	}
