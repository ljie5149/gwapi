<?php
	/*
	 * 機敏設定載入器
	 *
	 * 密碼、金鑰等機敏值不寫在原始碼裡，改放在 config/secrets.php（不納入 git）。
	 * 可用環境變數 GWAPI_SECRETS 指定其他路徑（例如放在網站根目錄之外）。
	 * 範本請參考 config/secrets.example.php。
	 */
	if (!function_exists('gw_config')) {
		function gw_config($name, $default = null)
		{
			static $cfg = null;
			if ($cfg === null) {
				$cfg  = [];
				$path = getenv('GWAPI_SECRETS');
				if (empty($path)) $path = dirname(__DIR__).'/config/secrets.php';
				if (is_file($path)) {
					$loaded = include $path;
					if (is_array($loaded)) $cfg = $loaded;
				} else {
					error_log('[gwapi] secrets file not found: '.$path);
				}
			}
			return array_key_exists($name, $cfg) ? $cfg[$name] : $default;
		}
	}
