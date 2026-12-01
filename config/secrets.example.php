<?php
	/*
	 * 機敏設定範本：複製成 config/secrets.php 後填入實際值。
	 * config/secrets.php 已加入 .gitignore，請勿提交到版本控制。
	 */
	return [
		// 是否顯示 PHP 錯誤訊息（正式環境務必為 false）
		'debug'              => false,

		// 資料庫密碼（依 define.php 的 $g_is_remote 選用）
		'db_pwd_local'       => '',
		'db_pwd_remote'      => '',

		// Google Maps（請在 GCP 設定 HTTP referrer 限制）
		'google_map_api_key' => '',

		// 加密 / Token 相關（更換會使既有 token 失效）
		'crypt_key'          => '',
		'crypt_iv'           => '',
		'api_key_g_k'        => '',
		'gateway_token'      => '',

		// SMTP（Gmail 應用程式密碼）
		'smtp_user'          => '',
		'smtp_pass'          => '',
	];
