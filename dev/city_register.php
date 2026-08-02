<?php
//ファイルをインポート
require_once('config.php');
require_once('functions.php');
require_once(__DIR__.'/prefectures.php');
require_once(__DIR__.'/city.php');
require_once(__DIR__.'/weather_api.php');

//Session宣言
session_start();

//ログインチェック機能
if (!isset($_SESSION['USER'])) {
    header('Location:'.SITE_URL.'/index.php');
    exit;
}

$user = $_SESSION['USER'];

//変数初期化
$error = array();
$complete_message = '';
$register_city = array();

//DB接続
$pdo = connectDb();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    //CSRF対策
    setToken();

    if (isset($_GET['complete'])) {
        $complete_message = '地域の登録が完了しました。';
    }

    //変数初期化
    $pref_no = 99;
    $city = $cities[99];

    //登録した地域を取得しHTMLで表示させる
    $weather_list = 'select
                        prefecture
                        ,city_id
                        ,city
                    from weather_setting
                    where user_id = :user_id
                    group by prefecture, city_id, city
                    order by prefecture, city';
    $stmt = $pdo->prepare($weather_list);
    $stmt->execute(array(':user_id'=>$user['id']));
    $register_city = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    //CSRF対策
    checkToken();

    $pref_no = (int)($_POST['pref'] ?? 99); //デフォルトは99
    $city = $cities[99];

    //「決定」ボタンと「登録」ボタンで処理内容を分ける
    //「決定」ボタン押下時の処理
    if (isset($_POST['select'])) {

        //都道府県を選ばずに「決定」ボタンを押した時
        if ($pref_no === 99) {
            $error['prefecture'] = '地域を選択してください。';
        } else {
            //「決定」ボタン押下時、都道府県Noで市区町村名を逆引きで取得
            $city = $cities[$pref_no] ?? $cities[99];

            //「決定」ボタンを押したことをSessionに保存
            $_SESSION['city_selected'] = true;
        }
    } elseif (isset($_POST['register'])) {
        //「登録」ボタン押下時の処理
        //都道府県未選択の状態で「登録」ボタンを押した時
        if ($pref_no === 99) {
            $error['prefecture'] = '地域を選択してください。';
        } elseif (empty($_SESSION['city_selected'])) {
            $error['prefecture'] = '決定ボタンを押してください。';
        } else {
            $city_id = $_POST['city'] ?? '';

            //市区町村が未選択または存在しない場合の処理
            if ($city_id === '' || !isset($cities[$pref_no][$city_id])) {
                $error['city'] = '決定ボタンを押してください。';
            } else {
                //登録前に存在チェック
                $sql_cnt = 'select count(*) from weather_setting where user_id = :user_id and city_id = :city_id';
                $stmt = $pdo->prepare($sql_cnt);
                $stmt->execute(array(':user_id'=>$user['id'],':city_id'=>$city_id));
                $cnt = (int)$stmt->fetchColumn();
                
                if ($cnt === 0) {
                    //「登録」ボタン押下時、DBに情報を登録
                    //SQL
                    $sql = 'insert into weather_setting (user_id, prefecture, city, city_id, created_at, updated_at)
                            values(:user_id, :prefecture, :city, :city_id, now(), now())';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(array(
                                    ':user_id'=>$user['id'],
                                    ':prefecture'=>$prefectures[$pref_no],
                                    ':city'=>$cities[$pref_no][$city_id],
                                    ':city_id'=>$city_id
                                ));

                    //天気情報取得関数呼び出し
                    //DBへデータを格納
                    $service = new WeatherApiService($user['id'], $city_id, $pdo);
                    $service->run();

                    //「決定」ボタンを押した情報を削除
                    unset($_SESSION['city_selected']);
                    $complete_message = '地域の登録が完了しました。';
                } else {
                    $error['register_city'] = 'この地域は既に登録されています。再度決定ボタンを押して異なる地域を選んでください。';
                }
            }
        }
    }
}
unset($pdo);
?>

<!DOCTYPE html>
<html lang="ja">
    <head>
        <meta charset="utf-8" />
        <title>地域登録画面 | <?php echo SERVICE_NAME; ?></title>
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
                    <a class="navbar-brand" href="<?php echo SITE_URL.'/home.php'; ?>"><?php echo SERVICE_SHORT_NAME; ?></a>
                    <ul class="nav navbar-nav">
                        <li class="active"><a href="./city_register.php">地域登録</a></li>
                        <li><a href="./weather_list.php">お天気情報一覧</a></li>
                        <li><a href="./register.php">通知時間設定</a></li>
                        <li><a href="./user_edit.php">ユーザー情報設定</a></li>
                        <li>
                            <form action="logout.php" method="POST">
                                <input type="hidden" name="token" value="<?php echo xss($_SESSION['sstoken']); ?>">
                                <input type="submit" value="ログアウト" class="btn btn-link navbar-btn">
                            </form>
                        </li>
                    </ul><!-- ul -->
                </div><!-- container -->
            </div><!-- navbar-inner -->
        </div><!-- navbar-inverse -->

        <div class="container">
            <h1>地域登録画面</h1>
            <?php if ($complete_message): ?>
                <div class="alert alert-success">
                    <?php echo xss($complete_message); ?>
                </div>
            <?php endif; ?>
            <div class="alert alert-info">
                お住まいの地域を選んで登録してください。
            </div>
            <form method="POST" class="panel panel-default panel-body">
                <!-- 都道府県 -->
                <div class="form-group <?php if(!empty($error['prefecture'])) {echo "has-error";} ?>">
                    <label>お住まいの地域を設定(都道府県)</label>
                    <?php echo arrayToSelect('pref', $prefectures, $pref_no); ?>
                    <span class="help-block"><?php echo xss($error['prefecture'] ?? ''); ?></span>
                    <button name="select" class="btn" type="submit">決定</button>
                </div><!-- form-group -->

                <!-- 市区町村 -->
                <div class="form-group <?php if(!empty($error['city'])) {echo "has-error";} ?>">
                    <label>お住まいの地域を設定(市区町村)</label>
                    <?php echo arrayToSelect('city', $city, $pref_no); ?>
                    <span class="help-block"><?php echo xss($error['city'] ?? ''); ?></span>
                </div><!-- form-group -->

                <div class="form-group <?php if(!empty($error['register_city'])) {echo "has-error";}?>">
                    <input type="submit" name="register" class="btn btn-success btn-block" value="登録" />
                    <span class="help-block"><?php echo xss($error['register_city'] ?? ''); ?></span>
                </div><!-- form-group -->
                <!-- トークンをPOSTで送信 -->
                <input type="hidden" name="token" value="<?php echo xss($_SESSION['sstoken'] ?? ''); ?>" />
            </form>

            <!-- 登録した地域を表示 -->
            <h3>登録済み地域</h3>
            <div class="table-responsive">
                <table class="table table-bordered table-striped"  width="100%" border="1">
                    <tr>
                        <th>地域</th>
                        <th></th>
                    </tr>
                    <?php foreach($register_city as $city):?>
                        <tr>
                            <td>
                                <?php echo xss($city['prefecture'].' '.$city['city']);?>
                            </td>
                            <td>
                                <form action="city_delete.php" method="POST" style="margin:0;">
                                    <input type="hidden" name="city_id" value="<?php echo xss($city['city_id']);?>">
                                    <input type="hidden" name="token" value="<?php echo xss($_SESSION['sstoken']);?>">
                                    <input type="submit" class="btn btn-danger bnt-sm"  value="削除"  />
                                </form>
                            </td>
                        </tr>
                    <?php endforeach;?>
                </table>
            </div>
            <a href="./home.php">戻る</a>
            <hr>
            <footer class="footer">
                <p><?php echo COPYRIGHT; ?></p>
            </footer><!-- footer -->
        </div><!-- container -->
    </body>
</html>