# 聞き書き帖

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

[聞き書き帖を開く](http://127.0.0.1:8391/)。画面はBladeと静的ファイルで構成するため、Node.jsのビルドは不要です。

## 試し方

1. 「回答例を使う」で鈴木さんの言葉を入力します。工数、理由、例外の順に答えて判断カードを作ります。
2. 左の原文と右の5項目を照合します。理由を直し、参考工数が120分であることを確認して「承認して保存」を押します。
3. 「次の見積へ」で案件K-041を開きます。「例外に当たらない」を選ぶと当初の54分と過去の2時間を比較できます。「回答原文を開く」で根拠を確認します。
4. K-042、K-043、K-044に切り替えると、例外、数量違い、材質違いのため、いずれも工数の転記が止まります。

記録はSQLiteに残ります。閲覧範囲はブラウザのセッションごとに分けているため、セッションが切れると以前の記録は表示されません。

## Adaptionに接続する

初期状態では固定の質問と文字列の照合を使い、画面に「デモモード」と表示します。学習済みモデルを使うには、次の2項目をローカルの `.env` に設定し、`php artisan config:clear` を実行してサーバーを再起動します。

- `ADAPTION_API_KEY` にAPIキーを設定します。
- `ADAPTION_MODEL_ID` に学習済みモデルのIDを設定します。

`php artisan adaption:check` は架空の見積を1件送り、質問が返るか実際に検証します。推論にはクレジットを消費する場合があります。接続テストには提供モデル `gemma-4-26b-a4b-it` を使用しました。専用モデルに切り替える際は、AutoScientistのジョブIDとResponses APIの推論用IDを区別してください。

サーバーは[Responses API](https://docs.adaptionlabs.ai/api/resources/responses/methods/create)に質問、カード、見積の各タスクを送ります。学習用の事例は[AdaptionのInvent a Dataset](https://adaptionlabs.ai/app/dataset/6b01dc19-b24a-4a8b-9fca-318f32885ef4)で生成します。[Pythonで作成する事例](../資料/Adaption/generate.py)は評価専用です。詳しくは[生成方針](../資料/ADR/001-adaption-invent.md)を参照してください。通信や応答の解析に失敗した場合は入力を画面に残し、再試行を促します。

モデルが返す確認事項と、承認済みの工数・原文は分けて扱います。工数の転記はサーバーが案件条件と例外を照合して決めます。承認してもモデルの再学習は行いません。

## 動作確認

`php artisan test` で、承認前後の表示、条件違い、未確認の例外、APIの失敗と再試行を確認します。テストではメモリ上のSQLiteと模擬応答を使います。
