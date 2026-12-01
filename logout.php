<?php
    include("./common/entry.php");

	$user       = gw_current_user();
	$member_id  = $user['acc_id']   ?? '';
	$accname    = $user['acc_name'] ?? '';
	$data = array();
	$remote_ip = get_remote_ip();

    $db= new CXDB($remote_ip);
    try {
        $data = $db->connect($link, $member_id, "");
        if ($data["status"] == "true") {
            $db->saveLog($link, $member_id, 'back-end', 'Logout', $accname.' 使用者登出 成功', '');
        }
    } catch (Exception $e) {
        $db->saveLog($link, $member_id, 'back-end', 'Logout', $accname.' 使用者登出 失敗', '');
    } finally {
        $data_close_conn = close_connection_finally($link, $remote_ip, $member_id);
        if ($data_close_conn["status"] == "false") $data = $data_close_conn;
        gw_logout(); // 清除 Session 與舊版登入 Cookie（舊版只清 Session，Cookie 仍有效）
        header('Location: '.gw_login_url());
        exit;
    }
?>
