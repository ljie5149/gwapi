<?php
    include("./../common/entry.php");
    $gw_user = requireApiLogin(); // 未登入回 401
    header('Content-Type: application/json');

	$remote_ip = get_remote_ip();
    $data = array();
	$member_id = $gw_user['acc_id']; // 改用登入者身分，不信任前端傳入的值
	$file_name  = isset($_POST['filename']) ? $_POST['filename']: '';
	$flag       = isset($_POST['flag'   ]) ? $_POST['flag'   ]: '';
    $percentage  = 0;

    $db = new CXDB($remote_ip);
    try {
        $data = $db->connect($link, $member_id, "");
        if ($data["status"] == "true") {
            $db->deleteProgress($link, $member_id, $file_name, $flag);
            $ret_str = '刪除 progress 成功';
            $data = result_message("true", "0x0200", $ret_str, "");
        }
    } catch (Exception $e) {
        $ret_str .= $e->getMessage();
    } finally {
        $data_close_conn = close_connection_finally($link, $remote_ip, $member_id);
        if ($data_close_conn["status"] == "false") $data = $data_close_conn;
    }
    echo (json_encode($data, JSON_UNESCAPED_UNICODE));
?>