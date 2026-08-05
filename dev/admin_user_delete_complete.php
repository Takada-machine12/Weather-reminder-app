<?php
//ファイルをインポート
require_once('config.php');
require_once('functions.php');

//Session宣言
session_start();

if (!isset($_SESSION['ADMIN_USER'])) {
    header('Location:'.SITE_URL.'/index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="ja">
    <head>
        <meta charset="utf-8" />
        <title>ユーザー情報削除完了 | <?php echo SERVICE_NAME; ?></title>
        <meta name="description" content="登録した地域のお天気情報を自動で取得、通知できるシステム。自動投稿システム" />
        <meta name="keywords" content="自動通知" />
        <link href="../css/bootstrap.min.css" rel="stylesheet">
        <script src="//code.jquery.com/jquery.js"></script>
        <script src="../js/bootstrap.min.js"></script>
        <link href="../css/auto.css" rel="stylesheet">
    </head>
    <body id="main">
        <div class="nav navbar-inverse navbar-fixed-top">
            <div class="navbar-inner">
                <div class="container">
                    <a class="navbar-brand" href="<?php echo SITE_URL; ?>"><?php echo SERVICE_SHORT_NAME; ?></a>
                </div>
            </div>
        </div>

        <div class="container">
            <h1>ユーザー情報削除完了</h1>

            <div class="alert alert-success">
                ユーザーの削除が完了しました。
            </div>

            <a href="<?php echo SITE_URL.'/admin_user_list.php'?>">ユーザー登録一覧画面へ</a>

            <hr>
            <footer class="footer">
                <p><?php echo COPYRIGHT;?></p>
            </footer>
        </div>
    </body>
</html>