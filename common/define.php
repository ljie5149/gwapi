<?php
	define("PHPGRID_DBTYPE","mysqli"); // mysql,oci8(for oracle),mssql,postgres,sybase
	define("PHPGRID_LIBPATH", dirname(__FILE__)."/../".DIRECTORY_SEPARATOR."gridphp_object".DIRECTORY_SEPARATOR."lib".DIRECTORY_SEPARATOR);
	
	$g_is_online 		= true;
	$g_online 			= ($g_is_online) ? "ON-LINE" : "OFF-LINE"; // ON-LINE(線上版)、OFF-LINE(離線版)
	$g_online_zhtw 		= ($g_is_online) ? "" : "[離線版]";
	$g_backend_title 	= "量測後台管理系統";
	$g_supperuser_all 	= false;
	
	$g_is_remote = true;

	$g_google_map_api_key = 'AIzaSyD_1YB9j-QJE91x2_73S7RA3jtOGIBoMKU';
	
	// 資料庫
	// -----------------------------------------------------------------------------------------------------------------
	$g_db_ip		= ($g_is_remote) ? '172.31.38.189' : '127.0.0.1'; // 當地 mysql ip，不用改
	$g_db_user		= "root";
	$g_db_pwd		= ($g_is_remote) ? "JTG@1qaz@WSX" : "";

	$g_db_name		= "gwapi";
	$g_proj_url 	= ($g_is_remote) ? 'https://clinic.healthme.com.tw/' : 'http://localhost/醫療/國健/';
	// $g_db_name		= "cdil_b2b_test"; // cdil_b2b_test
	// $g_proj_url 	= 'http://202.5.253.133/'; // 'http://202.5.253.133/'
	$g_proj_name 	= $g_db_name;

	$g_export_max = 30000;
	// 加密金鑰
	$g_jotangiwww = "gwapi";
	// -----------------------------------------------------------------------------------------------------------------
	//$key = "9Dcl8uXVFt/vSYaizaE+KkAgXtYO0807"; //prod
	$key 	= "YcL+NyCRl5FYMWhozdV5V8eu6qv3cLDL";	//uat
	$g_iv  	= "77215989@jotangi";
	$g_token_expire_sec = 3 * 24 * 60 * 60;
	// 弱掃 S-01：gateway key（$g_k）改從 web 根目錄外的設定檔讀取，新 key 不進原始碼
	// 檔案位置：DOCUMENT_ROOT 的上一層 /gwapi_secret.php，內容：<?php return ['g_k' => '新 key'];  EX./var/www/html（Apache 預設）	/var/www/gwapi_secret.php ✅
	// 檔案不存在時沿用舊 key（舊版 JtgHealth 寫死的值，已外流）；正式機換 key 後即可刪除下面的舊值
	$g_k 	= 'PRJFy9bRrZZbO2CtpMJN6IcOffu5ODscEp8sknwEoRsIr2kPFOu5ru96ovaJFW2d';
	// 弱掃 S-01：諾歐上傳用的 gateway token（$g_gateway_token）也改從同一個設定檔讀取，原始碼不再保留
	// 設定檔內容：<?php return ['g_gateway_token' => '諾歐提供的值', 'g_k' => '新 key（換 key 後才需要）'];
	// 設定檔不存在或缺少 g_gateway_token 時為空字串，上傳到諾歐會失敗並寫入 PHP error log
	$g_gateway_token = '';
	if (!empty($_SERVER["DOCUMENT_ROOT"])) {
		$g_secret_file = dirname(rtrim($_SERVER["DOCUMENT_ROOT"], '/\\')) . '/gwapi_secret.php';
		if (is_file($g_secret_file)) {
			$g_secret = include $g_secret_file;
			if (is_array($g_secret) && !empty($g_secret['g_k'])) $g_k = (string)$g_secret['g_k'];
			if (is_array($g_secret) && !empty($g_secret['g_gateway_token'])) $g_gateway_token = (string)$g_secret['g_gateway_token'];
			unset($g_secret);
		}
	}
	if ($g_gateway_token === '') error_log('gwapi: g_gateway_token 未設定，請檢查 web 根目錄上一層的 gwapi_secret.php');

	// JTG_passport（弱掃第 2 階段）：JtgHealth 以諾歐 pcLogin 帳密換取 sso_token
	// 諾歐 API 網址必須與 JtgHealth app.ini 的 NEO 相同；只能在伺服器端設定，不接受用戶端指定
	$g_neo_api_url 				= 'http://hms25.share-hope.com/api/api';
	$g_passport_require_https 	= true;		// 非 HTTPS 呼叫 JTG_passport 一律拒絕（本機 127.0.0.1 例外）
	$g_passport_max_fail 		= 10;		// 同一 IP 或 MAC 在時間窗內失敗次數上限
	$g_passport_fail_window_min = 15;		// 失敗次數計算時間窗（分鐘）
	$g_accept_legacy_token 		= true;		// 是否接受 JTG_exhancetoken 發的 token。後台網頁 getGoldenKey() 仍使用它，必須保持 true

	// 系統參數
	// -----------------------------------------------------------------------------------------------------------------
	$g_exit_symbol						= "---------------------------  ";
	$g_test_mode						= true;
	$g_skip_over_12hr_day				= true;
	$g_wjson2file_flag					= true;
	$g_wpdf2file_flag					= true;

	$g_encrypt = [
					'id'       					=> false,
					'mobile'      				=> false,
					'member_name'   			=> false,
					'image'    					=> false,
					'ignor_verify_face'    		=> true
				 ];

	$g_trace_log = [
					'JTG_wh_log'       			=> true,
					'JTG_wh_log_Exception'      => true,
					'wh_log'   					=> true,
					'wh_log_watch_dog'    		=> true,
					'wh_log_Exception'    		=> true,
					'wtask_log'    				=> true,
					'wtask_log_Exception'    	=> true
				   ];

	// 資料表定義-供各頁面使用，未來不需要改許多地方，只需改此即可
	$g_db_table= ['datamember'					=> 'data_member'					, // 會員資料表
				  'logmember'					=> 'log_member'						, // 會員紀錄資料表

				  'logmessage' 					=> 'log_message'					, // 訊息紀錄資料表
				  'logprogress' 				=> 'log_progress'					, // 匯入匯出百分比紀錄資料表
				 ];

	// 路徑
	// -----------------------------------------------------------------------------------------------------------------
	$g_root_url			 				= $g_proj_url.$g_proj_name."/"						;
	$g_download_ios_url			 		= $g_proj_url.$g_proj_name."/lds-install-ios.php"	; // 一般營業員使用ipad，通常為ios系統
	$g_root_dir			 				= $_SERVER["DOCUMENT_ROOT"].'/'.$g_proj_name.'/'	; // 網站根目錄	"/var/www/html/fhpro/"
	$g_log_path		  	 				= $g_root_dir."log/"								; // log directory
	$g_xlsx_out_path		  	 		= $g_root_dir."excel/export/"						; // excel directory
	$g_xlsx_in_path		  	 			= $g_root_dir."excel/import/"						; // excel directory
	$g_json_path	  	 				= $g_root_dir."json/"								; // json directory
	$g_images_dir 						= $g_root_dir."images/"								; // 照片 directory
	$g_live_dir 						= $g_root_dir."live/"								; // 照片 directory
	$g_attachment_dir 					= $g_root_dir."attachment/"							; // 附件照片 directory
	$g_watermark_src_url 				= $g_root_url."watermark.png"						; // 浮水印來源
	$g_xlsx_out_url		  	 			= $g_root_url."excel/export/"						; // excel directory

	$g_newsimg_path 					= "images/upload/news/"								; // 最新消息上傳照片路徑
	$g_bannerimg_path 					= "images/upload/banner/"							; // 最新消息上傳照片路徑
	$g_sightseeingimg_path				= "images/upload/sightseeing/"						; // 最新消息上傳照片路徑
	$g_storeimg_path 					= "images/upload/store/"							; // 最新消息上傳照片路徑
	$g_pdf_path 						= "images/upload/pdf/"								; // 最新消息上傳照片路徑
	$g_signaturepdf_path				= "images/upload/signature/"						; // 最新消息上傳照片路徑
	$g_signature_path					= "images/upload/signature/sign/"					; // 最新消息上傳照片路徑
	$g_attachments_path					= "images/upload/attachments/"						; // 最新消息上傳照片路徑
	$g_fcmimg_path 						= "images/upload/fcm/"								; // 最新消息上傳照片路徑
	$g_productimg_path 					= "images/upload/pdct/"								; // 最新消息上傳照片路徑
	$g_memberimg_path 					= "images/upload/member/"							; // 最新消息上傳照片路徑
	$g_notifyimg_path 					= "images/upload/notify/"							; // 最新消息上傳照片路徑
	$g_conferenceroomimg_path			= "images/upload/conferenceroom/"					; // 會議室上傳照片路徑
	$g_verifyimg_path 					= "images/verify/"									; // 最新消息上傳照片路徑
?>