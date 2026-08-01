<?php
//ファイルをインポート
require_once('config.php');
require_once('functions.php');
//Session宣言
session_start();

//ログインチェック機能
if (!isset($_SESSION['USER'])) {
    header('Location:'.SITE_URL.'/index.php');
    exit;
}

//CSRF対策
checkToken();

$user = $_SESSION['USER'];
$city_id = (int)$_POST['city_id'];

//DB接続
$pdo = connectDb();
//SQL(削除対象の地域取得)
$sql_pref_list = 'select prefecture, city from weather_setting where user_id = :user_id and city_id = :city_id';
$stmt = $pdo->prepare($sql_pref_list);
$stmt->execute(array(':user_id'=>$user['id'], ':city_id'=>$city_id));
$pref_city = $stmt->fetch(PDO::FETCH_ASSOC);
$pref = $pref_city['prefecture'];
$city = $pref_city['city'];
//SQL(地域削除)
$sql_delete = 'delete from weather_setting where user_id = :user_id and city_id = :city_id';
$stmt = $pdo->prepare($sql_delete);
$result = $stmt->execute(array(':user_id'=>$user['id'],':city_id'=>$city_id));

//SQL(実行ログ保存)
if ($result === true) {
    $cron_message = '正常に'.$pref. $city.'を削除しました。';
    $log_insert_sql = 'insert into cron_log (user_id, cron_message, created_at) values(:user_id, :cron_message, now())';
    $stmt = $pdo->prepare($log_insert_sql);
    $stmt->execute(array(':user_id'=>$user['id'],':cron_message'=>$cron_message));
} else {
    $cron_message = ''.$pref. $city.'の削除に失敗しました。';
    $log_insert_sql = 'insert into cron_log (user_id, cron_message, created_at) values(:user_id, :cron_message, now())';
    $stmt = $pdo->prepare($log_insert_sql);
    $stmt->execute(array(':user_id'=>$user['id'],':cron_message'=>$cron_message));
}

header('Location:'.SITE_URL.'/city_register.php');
exit;
?>