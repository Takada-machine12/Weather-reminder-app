<?php
require_once('config.php');
require_once('functions.php');
require_once('weather_api.php');

date_default_timezone_set('Asia/Tokyo');

//DB接続
$pdo = connectDb();
//SQL(ユーザ取得)
$user_list_sql = 'select * from users';
$stmt = $pdo->prepare($user_list_sql);
$stmt->execute();
$user_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
$current_hour = (int)date('G');
$isMorningUpdate = ($current_hour === 8);

//1ユーザずつ取得
foreach ($user_list as $user) {
    $user_id = $user['id'];
    $user_email = $user['user_email'];
    $delivery_hour_am = $user['delivery_hour_am'];
    $delivery_hour_pm = $user['delivery_hour_pm'];

    //毎朝8時にお天気情報を一括更新
    if ($isMorningUpdate) {
        //お天気情報を取得
        $weather_info_sql = 'select city_id from weather_setting where user_id = :user_id order by city';
        $stmt = $pdo->prepare($weather_info_sql);
        $stmt->execute(array(':user_id'=>$user_id));
        $cities = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($cities as $city) {
            $weather = new WeatherApiService(
                $user_id,
                $city['city_id'],
                $pdo
            );
            $weather->run();
        }
    }
    
    //通知時間の場合
    if ((int)$delivery_hour_am === $current_hour || (int)$delivery_hour_pm === $current_hour) {
        //DBから3日間のお天気情報を取得
        $weather_info_sql = 'select * from weather_setting where user_id = :user_id and date >= current_date() order by city, date';
        $stmt = $pdo->prepare($weather_info_sql);
        $stmt->execute(array(':user_id'=>$user_id));
        $weathers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        //もし対象データがなければメール送信スキップ
        if (empty($weathers)) {
            continue;
        }

        //メール送信準備
        mb_language('japanese');
        mb_internal_encoding('UTF-8');

        $mail_title = '【お天気情報アプリ】お天気情報通知';
        $mail_body = '登録した地域のお天気情報を通知します。'.PHP_EOL.PHP_EOL;

        foreach ($weathers as $weather) {
            //必要な情報を取得し、メールボディに追加
            $mail_body.= '日付：'.displayWeatherValue($weather['date_label']).' '.displayWeatherValue($weather['date']).PHP_EOL;
            $mail_body.= '地域：'.$weather['prefecture'].$weather['city'].PHP_EOL;
            $mail_body.= '天気：'.displayWeatherValue($weather['weather']).PHP_EOL;
            $mail_body.= '最高気温：'.displayTemperature($weather['max_temperature']).PHP_EOL;
            $mail_body.= '最低気温：'.displayTemperature($weather['min_temperature']).PHP_EOL;
            $mail_body.= '降水確率(0時-6時)：'.displayWeatherValue($weather['precipitation_t00_06']).PHP_EOL;
            $mail_body.= '降水確率(6時-12時)：'.displayWeatherValue($weather['precipitation_t06_12']).PHP_EOL;
            $mail_body.= '降水確率(12時-18時)：'.displayWeatherValue($weather['precipitation_t12_18']).PHP_EOL;
            $mail_body.= '降水確率(18時-24時)：'.displayWeatherValue($weather['precipitation_t18_24']).PHP_EOL;
            $mail_body.= '風向き：'.displayWeatherValue($weather['wind_direction']).PHP_EOL;
            $mail_body.= '風速：'.displayWeatherValue($weather['wind_speed']).PHP_EOL;
            $mail_body.= '-------------------------------------------------------------------'.PHP_EOL;
        } //foreach(weather)

        $mail_body.= PHP_EOL;
        $mail_body.= SITE_URL;
        //メール送信
        $send_mail_result = mb_send_mail($user_email, $mail_title, $mail_body);

        //メール送信完了後、実行ログを保存
        if ($send_mail_result === true) {
            $cron_message = '正常にメール送信が完了しました。';
            $log_insert_sql = 'insert into cron_log (user_id, cron_message, created_at) values(:user_id, :cron_message, now())';
            $stmt = $pdo->prepare($log_insert_sql);
            $stmt->execute(array(':user_id'=>$user['id'],':cron_message'=>$cron_message));
        } else {
            $cron_message = 'メール送信に失敗しました。';
            $log_insert_sql = 'insert into cron_log (user_id, cron_message, created_at) values(:user_id, :cron_message, now())';
            $stmt = $pdo->prepare($log_insert_sql);
            $stmt->execute(array(':user_id'=>$user['id'],':cron_message'=>$cron_message));
        }
    } //if文(通知時間判定)
} //foreach(user)
unset($pdo);
exit;
?>