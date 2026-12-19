# 見積のわけ

職人が曲げ工数を見直した理由を記録し、次の見積で原文を確認するための試作です。案件と登場人物は架空です。承認者は鈴木実さんに固定しています。本人認証はないため、実際の図面や顧客情報は入力しないでください。

## ローカルで起動する

PHP 8.3以上、PDO SQLite、Composerを使います。初回はこのディレクトリで次のコマンドを実行します。既存の `.env` は上書きしません。

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
if (-not (Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8391
```

[見積のわけを開く](http://127.0.0.1:8391/)。画面はBladeと静的ファイルで構成するため、Node.jsのビルドは不要です。

## 試し方

1. 「回答例を使う」で鈴木さんの言葉を入力します。工数、理由、例外の順に答えて判断カードを作ります。
2. 左の原文と右の5項目を照合します。理由を直し、参考工数が120分であることを確認して「承認して保存」を押します。
3. 「次の見積へ」で案件K-041を開きます。「例外に当たらない」を選ぶと当初の54分と過去の2時間を比較できます。「回答原文を開く」で根拠を確認します。
4. K-042、K-043、K-044に切り替えると、例外、数量違い、材質違いのため、いずれも工数の転記が止まります。

記録はSQLiteに残ります。閲覧範囲はブラウザのセッションごとに分けているため、セッションが切れると以前の記録は表示されません。

## Adaptionで学習した専用モデルをローカルで使う

AdaptionのInvent a Datasetで、板金案件の条件、架空の職人の回答、次の質問、判断カード、見積根拠を含む300行を生成しました。同分野の700行を追加し、計1,000行で `Qwen/Qwen3-4B-Base` をAutoScientistでLoRA追加学習しました。AutoScientistでのベースモデルとの比較勝率は75%です。

Laravelは専用モデルに、理由や例外を聞く追加質問と、判断カードの下書きの生成を依頼します。職人が原文と照合して修正・承認した後、Laravelが次の案件との条件を照合します。参考工数、判断理由、回答原文は承認済みの記録から表示します。見積の確認事項もLaravelが条件に応じて表示します。

既存の `storage/app/private/adaption/` にある `base.gguf`、`adapter.gguf`、`adapter/chat_template.jinja` を使います。ベースはQwen3 4B Baseで、LoRAはAutoScientistの学習ジョブから取得した重みです。保存済みの3ファイルが揃っていれば再取得・再変換は不要です。このフォルダはGitとコンテナに含めません。

`product` ディレクトリから、`llama-server` が利用できる端末で次を実行します。

```powershell
Set-Location storage/app/private/adaption
llama-server -m base.gguf --lora adapter.gguf --chat-template-file adapter/chat_template.jinja --alias kikigaki-autoscientist --host 127.0.0.1 --port 8395 -ngl 99 -c 4096
```

GPUが使えない場合は `-ngl 0` を指定します。別の端末で `curl.exe -fsS http://127.0.0.1:8395/health` が `{"status":"ok"}` を返したら、Laravelの `.env` に `ADAPTION_LOCAL_MODEL_ID=kikigaki-autoscientist` を設定します。次に `product` で `php artisan config:clear` と `php artisan adaption:check` を実行します。

画面に「Adaption 専用モデル・ローカル推論」と表示されます。この設定はクラウドのモデル設定より優先され、推論リクエストにAdaptionのAPIキーを送りません。クラウド提供モデルを使う場合は `ADAPTION_LOCAL_MODEL_ID` を空にします。

## AdaptionのクラウドAPIに接続する

設定がない場合は画面に「デモモード」と表示します。Adaptionのクラウド推論を使うには、次の2項目を `.env` に設定し、`php artisan config:clear` を実行してサーバーを再起動します。

- `ADAPTION_API_KEY` にAPIキーを設定します。
- `ADAPTION_MODEL_ID` に、同じAPIキーで [List models](https://docs.adaptionlabs.ai/api/resources/models/methods/list) に表示される推論IDか、利用可能な [Inference Stack](https://docs.adaptionlabs.ai/api/resources/stacks/methods/get) の `model_id` を設定します。

`php artisan adaption:check` は架空の見積を1件送り、質問が返るか実際に検証します。推論にはクレジットを消費する場合があります。接続テストには提供モデル `gemma-4-26b-a4b-it` を使用しました。

### AutoScientistの専用モデルの接続状況

Qwen3 4B Baseの学習は完了し、[AutoScientistのAPI](https://docs.adaptionlabs.ai/api/resources/autoscientist/methods/get) で `succeeded` とチェックポイントのダウンロード可を確認しました。ジョブID `d7109d89-732a-43b8-b182-3e94e19fdbfc` をResponses APIの `model` に指定すると `404 Model not found` になります。

現在のキーで取得した推論モデル一覧に専用モデルはなく、Inference Stackも登録されていません。公式の学習手順は[チェックポイントのエクスポート](https://docs.adaptionlabs.ai/autoscientist/download-the-model/)までを案内しています。このチェックポイントをAdaption上のクラウド推論に登録する手順は公開資料で確認できていません。Adaptionから推論用IDまたは専用モデルを提供するスタックの `model_id` が発行された時点で、同じResponses APIを使って接続を検証できます。

[AutoScientistの学習結果画面](https://adaptionlabs.ai/app/dataset/2a67baa5-66b0-49e3-8062-dd841da1e983#autoscientist)で学習成功と `Training model name` の `adaption_qwen3_4b_base_kikigaki_sheet_metal_qa_d7109d89` を確認しました。この名前でもResponses APIは `404 Model not found` を返します。画面の `Weights export` は重みのエクスポートで、`API` タブはデータセットの取得コードを表示します。

サーバーは[Responses API](https://docs.adaptionlabs.ai/api/resources/responses/methods/create)には質問とカードの生成を依頼します。学習用の事例は[AdaptionのInvent a Dataset](https://adaptionlabs.ai/app/dataset/6b01dc19-b24a-4a8b-9fca-318f32885ef4)で生成します。[Pythonで作成する事例](../資料/Adaption/generate.py)は評価専用です。詳しくは[生成方針](../資料/ADR/001-adaption-invent.md)を参照してください。通信や応答の解析に失敗した場合は入力を画面に残し、再試行を促します。

モデルが返す確認事項と、承認済みの工数・原文は分けて扱います。工数の転記はサーバーが案件条件と例外を照合して決めます。承認してもモデルの再学習は行いません。

## 動作確認

`php artisan test` で、承認前後の表示、条件違い、未確認の例外、APIの失敗と再試行を確認します。テストではメモリ上のSQLiteと模擬応答を使います。
