<?php
    /*************************************************/
    /*                                               */
    /*  JTG_passport：以諾歐 pcLogin 帳密換取 sso_token  */
    /*                                               */
    /*  取代 JTG_exhancetoken（寫死的 api_key）。        */
    /*  gwapi 自行呼叫諾歐 pcLogin 驗證帳密與 MAC 白名單，  */
    /*  通過後發出會過期的隨機 sso_token。帳密不保存。     */
    /*                                               */
    /*************************************************/
    include("./../common/entry.php");

    header('Content-Type: application/json');
    header('Cache-Control: no-store');

    $API_name   = 'JTG_passport';
    $null_array = array();
    // 失敗次數限制使用實際連線 IP（X-Forwarded-For 可被偽造）
    $client_ip  = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(result_message("false", "0x0200", "Method Not Allowed", $null_array), JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($g_passport_require_https && !passport_is_secure_request()) {
        echo json_encode(result_message("false", "0x0205", "HTTPS is required", $null_array), JSON_UNESCAPED_UNICODE);
        return;
    }

    $src_data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($src_data)) {
        echo json_encode(result_message("false", "0x020E", "JSON decode error", $null_array), JSON_UNESCAPED_UNICODE);
        return;
    }

    $account     = isset($src_data['account'])          ? trim((string)$src_data['account'])          : '';
    $password    = isset($src_data['password'])         ? (string)$src_data['password']               : '';
    $mac         = isset($src_data['pc_authorization']) ? trim((string)$src_data['pc_authorization']) : '';
    $app_version = isset($src_data['app_version'])      ? trim((string)$src_data['app_version'])      : '';
    $mac         = mb_substr($mac, 0, 50, 'UTF-8');

    if ($account === '' || $password === '' || $mac === '') {
        echo json_encode(result_message("false", "0x0206", "驗證失敗，[account]、[password]、[pc_authorization] 為必填欄位！", $null_array), JSON_UNESCAPED_UNICODE);
        return;
    }

    $db = new CXDB($client_ip);
    $link = null; $member_id = "system";
    $data = result_message("false", "0x0209", "Exception error!", $null_array);
    try {
        $conn_res = $db->connect($link, "", "");
        if ($conn_res["status"] != "true") {
            $data = result_message("false", "0x0209", "資料庫連線失敗", $null_array);
        } else if (passport_is_blocked($link, $client_ip, $mac)) {
            $data = result_message("false", "0x0205", "登入失敗次數過多，請稍後再試！", $null_array);
            passport_record_attempt($link, $client_ip, $mac, $account, false, 'blocked');
        } else {
            $neo = passport_neo_login($account, $password, $mac);
            if (!$neo['ok']) {
                $data = result_message("false", "0x0204", "帳號、密碼或設備授權錯誤！", $null_array);
                passport_record_attempt($link, $client_ip, $mac, $account, false, $neo['reason']);
            } else {
                $member_id = passport_api_member($link);
                if ($member_id === '') {
                    $data = result_message("false", "0x0209", "API 使用者未設定", $null_array);
                    passport_record_attempt($link, $client_ip, $mac, $account, false, 'api member not found');
                } else {
                    list($token, $ttl) = passport_issue_token($link, $member_id, $account, $mac, $neo['facilities'], $client_ip, $app_version);
                    if ($token === null) {
                        $data = result_message("false", "0x0209", "Token 建立失敗", $null_array);
                        passport_record_attempt($link, $client_ip, $mac, $account, false, 'issue failed');
                    } else {
                        // 回應格式與 JTG_exhancetoken 相同（data.sso_token、data.type），另加 expires_in（秒）
                        $data = result_message("true", "0x0200", "Token 取得成功", [
                            'sso_token'  => $token,
                            'type'       => 'Bearer',
                            'expires_in' => $ttl,
                        ]);
                        passport_record_attempt($link, $client_ip, $mac, $account, true, 'ok');
                        $db->saveLog($link, mysqli_real_escape_string($link, $member_id), 'pc-client 呼叫 api', $API_name, 'Token 取得成功', 'passport ok');
                    }
                }
            }
        }
    } catch (Exception $e) {
        error_log('JTG_passport: ' . $e->getMessage());
        $data = result_message("false", "0x0209", "Exception error!", $null_array);
    } finally {
        $data_close_conn = close_connection_finally($link, $client_ip, $member_id);
        if ($data_close_conn["status"] == "false") $data = $data_close_conn;
    }

    echo json_encode($data, JSON_UNESCAPED_UNICODE);
?>
