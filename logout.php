<?php
    include("./common/entry.php");
	sec_start_session();

	$login      = sec_get_login();
	$member_id  = $login['acc_id']   ?? (isset($_SESSION['userid'] ) ? $_SESSION['userid'  ]: '');
	$accname    = $login['acc_name'] ?? (isset($_SESSION['accname']) ? $_SESSION['accname' ]: '');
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
        // 清除伺服器端 session 與登入 cookie 後回到登入頁（原本只清 session，cookie 仍有效，等於沒有登出）
        sec_logout();
        header("Location: login.php");
    }
?>
