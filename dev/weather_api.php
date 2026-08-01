<?php
class WeatherApiService
{
    //各プロパティ値の宣言
    private $pdo;
    private $user_id;
    private $city_id;
    private $user_info;
    private $pref_city;

    //コンストラクタ
    //外からの引数を宣言したプロパティにセット(何回も引数として使用するのは面倒なため、クラスの中で保持させる)
    public function __construct($user_id, $city_id, $pdo)
    {
        $this->pdo = $pdo;
        $this->user_id = $user_id;
        $this->city_id = $city_id;
    }

    //全体の処理をrun()にまとめる
    //外から呼べるようにpublicで設定
    public function run()
    {
        //開始ログ保存
        $this->logCronMessage('お天気情報の保存を開始しました。');

        //DBから各ユーザの地域情報を取得する処理
        //取得した情報をuser_infoプロパティにセット(配列)
        $this->user_info = $this->getWeatherInfo();

        if ($this->user_info === false) {
            return false;
        }

        //登録した地域名を取得
        $this->pref_city = $this->user_info['prefecture'].' '.$this->user_info['city'];

        //お天気APIからお天気情報を取得
        //取得した情報をforecastDataプロパティにセット(APIの情報全体)
        $forecastData = $this->fetchWeatherApiData();
        //お天気情報の実行確認
        if ($forecastData === false) {
            $this->logCronMessage('お天気API取得に失敗しました。');
            //falseの場合はfalseを返し、保存処理は行わない
            return false;
        }

        //取得したお天気情報をDBに保存
        $saved = $this->saveForecasts($forecastData);
        if ($saved === false) {
            $this->logCronMessage('お天気情報 '.$this->pref_city.' の保存に失敗しました。');
            //falseの場合はfalseを返し、保存処理は行わない
            return false;
        }

        //終了ログ保存
        $this->logCronMessage('お天気情報 '.$this->pref_city.' の保存に成功しました。');
    }

    //DBから各ユーザの地域情報を取得
    private function getWeatherInfo()
    {
        $weather_list_sql = 'select prefecture, city from weather_setting where user_id = :user_id and city_id = :city_id limit 1';
        $stmt = $this->pdo->prepare($weather_list_sql);
        $stmt->execute(array(
            ':user_id'=>$this->user_id,
            ':city_id'=>$this->city_id
        ));

        //返り値は配列
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    //お天気APIからお天気情報を取得
    private function fetchWeatherApiData()
    {
        //お天気情報取得
        $url = 'https://weather.tsukumijima.net/api/forecast?city='.$this->city_id.'';

        $json_data = file_get_contents($url);
        //存在チェック
        //サーバー落ち、URL間違い、ネットワークエラーなどはfalseを返す
        if ($json_data === false) {
            return false;
        }

        //データ取得
        $arr = json_decode($json_data);
        //存在チェック
        if (!isset($arr->forecasts)) {
            return false;
        }

        //ループ処理の前にdateを昇順(今日、明日、明後日)で並び替え
        usort($arr->forecasts, function ($a, $b) {
            return strcmp($a->date, $b->date);
        });

        //返り値は配列もしくはfalse
        return $arr;
    }

    //取得したお天気情報をDBに保存
    private function saveForecasts($forecastData)
    {
        //引数の存在チェック
        if ($forecastData === false) {
            return false;
        }

        //description取得
        //天気概況文の発表時刻（ISO8601 形式 / 例・2020-09-01T04:52:00+09:00）
        //formatがMySQLのdatetimeでは無いため、形式を変換
        $public_time = date('Y-m-d H:i:s', strtotime($forecastData->description->publicTime));
        //天気概況文の発表時刻（例・2020/09/01 04:52:00）
        //formatがMySQLのdatetimeでは無いため、形式を変換
        $public_time_formatted = date('Y-m-d H:i:s', strtotime($forecastData->description->publicTimeFormatted));
        //天気概況文（見出しのみ）
        $head_line_text = $forecastData->description->headlineText;
        //天気概況文（本文のみ）
        $body_text = $forecastData->description->bodyText;
        //天気概況文
        $text = $forecastData->description->text;

        //weather情報取得
        foreach ($forecastData->forecasts as $forecast) {
            //予報日
            $date = $forecast->date;
            //予報日(YYYY-MM-DD形式)
            $date_label = $forecast->dateLabel;
            //天気（今日、明日、明後日）
            $weather = $forecast->telop;
            //最低気温
            $min_temp = $forecast->temperature->min->celsius;
            //最高気温
            $max_temp = $forecast->temperature->max->celsius;
            //降水確率(0時~6時までの降水確率)
            $chance_of_rain_0006 = $forecast->chanceOfRain->T00_06;
            //降水確率(6時~12時までの降水確率)
            $chance_of_rain_0612 = $forecast->chanceOfRain->T06_12;
            //降水確率(12時~18時までの降水確率)
            $chance_of_rain_1218 = $forecast->chanceOfRain->T12_18;
            //降水確率(18時~24時までの降水確率)
            $chance_of_rain_1824 = $forecast->chanceOfRain->T18_24;
            //風速
            $wind_speed = $forecast->detail->wave;
            //風向き
            $wind_direction = $forecast->detail->wind;

            //SQL
            $weather_update = 'update weather_setting
                                    set
                                    weather = :weather,
                                    min_temperature = :min_temperature,
                                    max_temperature = :max_temperature,
                                    precipitation_t00_06 = :precipitation_t00_06,
                                    precipitation_t06_12 = :precipitation_t06_12,
                                    precipitation_t12_18 = :precipitation_t12_18,
                                    precipitation_t18_24 = :precipitation_t18_24,
                                    wind_speed = :wind_speed,
                                    wind_direction = :wind_direction,
                                    public_time = :public_time,
                                    public_time_formatted = :public_time_formatted,
                                    headline = :headline,
                                    bodytext = :bodytext,
                                    text = :text,
                                    date = :date,
                                    date_label = :date_label,
                                    updated_at = now()
                                    where user_id = :user_id
                                    and city_id = :city_id
                                    and date is NULL
                                    ';
            $stmt = $this->pdo->prepare($weather_update);
            $stmt->execute(array(
                    ':weather'=>$weather,
                    ':min_temperature'=>$min_temp,
                    ':max_temperature'=>$max_temp,
                    ':precipitation_t00_06'=>$chance_of_rain_0006,
                    ':precipitation_t06_12'=>$chance_of_rain_0612,
                    ':precipitation_t12_18'=>$chance_of_rain_1218,
                    ':precipitation_t18_24'=>$chance_of_rain_1824,
                    ':wind_speed'=>$wind_speed,
                    ':wind_direction'=>$wind_direction,
                    ':public_time'=>$public_time,
                    ':public_time_formatted'=>$public_time_formatted,
                    ':headline'=>$head_line_text,
                    ':bodytext'=>$body_text,
                    ':text'=>$text,
                    ':date'=>$date,
                    ':date_label'=>$date_label,
                    ':user_id'=>$this->user_id,
                    ':city_id'=>$this->city_id
                ));

            //date=NULLのレコードがない場合は同日のレコードを更新
            if ($stmt->rowCount() === 0) {
                $weather_today = 'update weather_setting
                                    set
                                    weather = :weather,
                                    min_temperature = :min_temperature,
                                    max_temperature = :max_temperature,
                                    precipitation_t00_06 = :precipitation_t00_06,
                                    precipitation_t06_12 = :precipitation_t06_12,
                                    precipitation_t12_18 = :precipitation_t12_18,
                                    precipitation_t18_24 = :precipitation_t18_24,
                                    wind_speed = :wind_speed,
                                    wind_direction = :wind_direction,
                                    public_time = :public_time,
                                    public_time_formatted = :public_time_formatted,
                                    headline = :headline,
                                    bodytext = :bodytext,
                                    text = :text,
                                    date = :set_date,
                                    date_label = :date_label,
                                    updated_at = now()
                                    where user_id = :user_id
                                    and city_id = :city_id
                                    and date = :where_date
                                    ';
            $stmt = $this->pdo->prepare($weather_today);
            $stmt->execute(array(
                    ':weather'=>$weather,
                    ':min_temperature'=>$min_temp,
                    ':max_temperature'=>$max_temp,
                    ':precipitation_t00_06'=>$chance_of_rain_0006,
                    ':precipitation_t06_12'=>$chance_of_rain_0612,
                    ':precipitation_t12_18'=>$chance_of_rain_1218,
                    ':precipitation_t18_24'=>$chance_of_rain_1824,
                    ':wind_speed'=>$wind_speed,
                    ':wind_direction'=>$wind_direction,
                    ':public_time'=>$public_time,
                    ':public_time_formatted'=>$public_time_formatted,
                    ':headline'=>$head_line_text,
                    ':bodytext'=>$body_text,
                    ':text'=>$text,
                    ':set_date'=>$date,
                    ':where_date'=>$date,
                    ':date_label'=>$date_label,
                    ':user_id'=>$this->user_id,
                    ':city_id'=>$this->city_id
                ));
                //上記結果で、同日のデータも存在しない場合は新規登録
                if ($stmt->rowCount() === 0) {
                    $weather_insert = 'insert into weather_setting 
                                    ( 
                                    user_id,prefecture,city,city_id,weather,min_temperature,max_temperature,precipitation_t00_06,
                                    precipitation_t06_12,precipitation_t12_18, precipitation_t18_24,wind_speed,wind_direction,public_time,
                                    public_time_formatted,headline, bodytext,text,date,date_label,created_at,updated_at 
                                    ) 
                                    values 
                                    ( 
                                    :user_id,:prefecture,:city,:city_id,:weather,:min_temperature,:max_temperature,:precipitation_t00_06,
                                    :precipitation_t06_12,:precipitation_t12_18, :precipitation_t18_24,:wind_speed,:wind_direction,:public_time,
                                    :public_time_formatted,:headline, :bodytext,:text,:date,:date_label,now(),now() 
                                    )';
                    $stmt = $this->pdo->prepare($weather_insert);
                    $stmt->execute(array( 
                                    ':user_id'=>$this->user_id, 
                                    ':prefecture'=>$this->user_info['prefecture'], 
                                    ':city'=>$this->user_info['city'],
                                    ':city_id'=>$this->city_id,
                                    ':weather'=>$weather, 
                                    ':min_temperature'=>$min_temp, 
                                    ':max_temperature'=>$max_temp, 
                                    ':precipitation_t00_06'=>$chance_of_rain_0006, 
                                    ':precipitation_t06_12'=>$chance_of_rain_0612, 
                                    ':precipitation_t12_18'=>$chance_of_rain_1218, 
                                    ':precipitation_t18_24'=>$chance_of_rain_1824, 
                                    ':wind_speed'=>$wind_speed, 
                                    ':wind_direction'=>$wind_direction, 
                                    ':public_time'=>$public_time, 
                                    ':public_time_formatted'=>$public_time_formatted, 
                                    ':headline'=>$head_line_text, 
                                    ':bodytext'=>$body_text, 
                                    ':text'=>$text, 
                                    ':date'=>$date,
                                    ':date_label'=>$date_label
                    ));
                }
            }
        }

        return true;
    }

    //実行ログをDBに保存
    private function logCronMessage($message)
    {
        $log_save_sql = 'insert into cron_log
                        (
                        user_id, cron_message, created_at
                        )
                        values
                        (
                        :user_id, :cron_message, now()
                        )';
        $stmt = $this->pdo->prepare($log_save_sql);
        $stmt->execute(array(
                    ':user_id'=>$this->user_id, 
                    ':cron_message'=>$message
                ));
    }
}
?>