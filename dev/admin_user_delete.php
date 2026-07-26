<?php
//エラーメッセージ表示処理
ini_set('display_errors', 1);
error_reporting(E_ALL);
//ファイルをインポート
require_once('config.php');
require_once('functions.php');
//Session宣言
session_start();

//ログインチェック機能
if (!isset($_SESSION['ADMIN_USER'])) {
    header('Location:'.SITE_URL.'/index.php');
    exit;
}

//セッション情報を取得
$admin_user = $_SESSION['ADMIN_USER'];

$id = (int)($_POST['id'] ?? 0);

//DB接続
$pdo = connectDb();

try {
    //トランザクション
    $pdo->beginTransaction();
    //SQL
    //usersTBLから削除
    $sql_delete_user = 'delete from users where id = :id';
    $stmt = $pdo->prepare($sql_delete_user);
    $stmt->execute(array(':id'=>$id));

    //weather_settingTBLから削除
    $sql_delete_weather = 'delete from weather_setting where user_id = :id';
    $stmt = $pdo->prepare($sql_delete_weather);
    $stmt->execute(array(':id'=>$id));

    //cron_logTBLから削除
    $sql_delete_cron = 'delete from cron_log where user_id = :id';
    $stmt = $pdo->prepare($sql_delete_cron);
    $stmt->execute(array(':id'=>$id));

    //全ての処理が問題なければ実行
    $pdo->commit();

    //ユーザー退会処理完了画面へ遷移
    header('Location:'.SITE_URL.'/admin_user_delete_complete.php');
    unset($pdo);
    exit;
} catch (Exception $e) {
    //エラーの場合は処理を取り消す
    $pdo->rollBack();

    error_log($e->getMessage());
    exit('システムエラーが発生しました。');
}
?>