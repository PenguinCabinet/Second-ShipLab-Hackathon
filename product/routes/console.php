<?php

use App\InterviewModel;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('adaption:check', function (InterviewModel $model) {
    if (!config('adaption.local_model') && (!config('adaption.token') || !config('adaption.model'))) {
        $this->error('ADAPTION_API_KEY と ADAPTION_MODEL_ID の両方が必要です。');
        return 1;
    }
    try {
        $result = $model->predict([
            'task' => 'interview',
            'job' => ['material' => 'SPCC', 'thickness' => 1.6, 'machine' => 'PB-11',
                'bends' => 8, 'quantity' => 1, 'minutes' => 54],
            'answers' => ['曲げ工数は2時間見てください。'],
        ]);
        if (blank($result['question'])) {
            $this->error('質問が空です。');
            return 1;
        }
        $this->info('設定された推論サーバーから質問を取得しました。');
        return 0;
    } catch (RequestException $e) {
        $this->error('Responses API HTTP '.$e->response->status());
    } catch (Throwable $e) {
        $this->error('接続または応答形式を確認してください。'.get_class($e));
    }
    return 1;
})->purpose('架空の案件を1件送信してAdaptionの実接続を検証する');
