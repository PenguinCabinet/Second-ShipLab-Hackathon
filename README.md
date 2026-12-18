# 聞き書き帖（ききがきちょう）

職人が見積を直した理由を聞き取り、次の見積に生かす板金工場向けの試作です。職人が判断カードを確認して承認すると、後任は次の案件で参考工数と回答原文を確認できます。

![聞き書き帖の判断カード確認画面](image/product_introduction.png)

画像は紹介動画のデモ画面です。案件と登場人物は架空です。

## ローカルで起動する

Git、PHP 8.3以上とPDO SQLite、Composer、[llama.cppのllama-server](https://github.com/ggml-org/llama.cpp/releases) を用意します。以下はPowerShellでの手順です。

```powershell
git clone https://github.com/PenguinCabinet/Second-ShipLab-Hackathon.git
Set-Location Second-ShipLab-Hackathon/product
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
if (!(Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
php artisan migrate
New-Item -ItemType Directory -Force storage/app/private/adaption | Out-Null
Set-Location storage/app/private/adaption
```

既存の `base.gguf`、`adapter.gguf`、`adapter/chat_template.jinja` があれば、このディレクトリに置いてモデル取得を省略できます。初回はAdaptionのAPIキーを環境変数 `ADAPTION_API_KEY` に設定して実行します。

```powershell
curl.exe --fail --location --output base.gguf https://huggingface.co/mradermacher/Qwen3-4B-Base-GGUF/resolve/main/Qwen3-4B-Base.Q4_K_M.gguf
Invoke-WebRequest https://api.prod.adaptionlabs.ai/api/v1/autoscientist/<学習したModel UUID>/download -Headers @{Authorization = "Bearer $env:ADAPTION_API_KEY"} -OutFile checkpoint.tgz
New-Item -ItemType Directory -Force adapter | Out-Null
tar -xf checkpoint.tgz -C adapter
git clone --depth 1 https://github.com/ggml-org/llama.cpp.git
python -m pip install torch transformers safetensors gguf
python llama.cpp/convert_lora_to_gguf.py --base-model-id Qwen/Qwen3-4B-Base --outfile adapter.gguf adapter
```

```powershell
llama-server -m base.gguf --lora adapter.gguf --chat-template-file adapter/chat_template.jinja --alias kikigaki-autoscientist --host 127.0.0.1 --port 8395 -ngl 0 -c 4096
```

別の端末で `product` を開き、Laravelを起動します。

```powershell
curl.exe --fail http://127.0.0.1:8395/health
(Get-Content .env -Raw) -replace '(?m)^ADAPTION_LOCAL_MODEL_ID=.*$', 'ADAPTION_LOCAL_MODEL_ID=kikigaki-autoscientist' | Set-Content .env -NoNewline
php artisan config:clear
php artisan adaption:check
php artisan serve --host=127.0.0.1 --port=8391
```

[聞き書き帖を開く](http://127.0.0.1:8391/)。回答例で追加質問に答え、判断カードを修正して承認します。次の見積で「例外に当たらない」を選ぶと、判断理由と回答原文を確認できます。

## コンポーネント間の関係

```mermaid
flowchart LR
    Browser[ブラウザ] --> Laravel[Laravel]
    Laravel -->|追加質問とカードの下書きを依頼| Model[llama-serverと専用モデル]
    Laravel -->|承認済みカードの保存と参照| DB[(データベース)]
```

## Google Cloudでデプロイを検証する

Google Cloud CLIにログイン済みで、課金が有効なプロジェクトとPythonを用意します。先にローカル手順で `base.gguf`、`adapter.gguf`、`adapter/chat_template.jinja` を配置してください。デプロイ用スクリプトはこの3ファイルを再利用します。

```powershell
git clone https://github.com/PenguinCabinet/Second-ShipLab-Hackathon.git
Set-Location Second-ShipLab-Hackathon/product
$project = 'YOUR_PROJECT_ID'
gcloud services enable run.googleapis.com sqladmin.googleapis.com cloudbuild.googleapis.com artifactregistry.googleapis.com storage.googleapis.com iam.googleapis.com --project $project
python deploy/verify.py --project $project --region asia-northeast1
```

実行アカウントには一時リソースの作成・削除とサービスアカウントの権限設定が必要です。Cloud Buildの実行アカウントには、ソースとモデルの読み取りおよびイメージの書き込みが必要です。検証中はCloud Run、Cloud Build、Cloud SQL、ストレージなどの費用が発生する場合があります。スクリプトは検証が終わると作成した一時リソースを削除します。

### Google Cloudの構成

```mermaid
flowchart LR
    Client[認証付きクライアント] --> Laravel
    subgraph Run[Cloud Run 非公開サービス]
        Laravel[Laravelコンテナ]
        Inference[llama.cpp CPU推論コンテナ]
        Laravel -->|localhost 8395| Inference
    end
    Laravel -->|Unixソケット| SQL[(Cloud SQL for MySQL)]
    Build[Cloud Build] --> Registry[Artifact Registry]
    Registry --> Run
```

推論コンテナは学習済みの重みを読み込みます。Laravelと同じCloud Runインスタンス内で通信し、推論ポートを外部に公開しません。承認記録とセッションはCloud SQLに保存します。

2026年12月18日に東京リージョンで検証しました。専用モデルで質問2件と判断カード5項目を生成し、カードを修正して承認しました。次の見積でCloud SQLから参考工数120分、修正後の理由、回答原文を取得し、例外に該当すると工数が空欄になることを確認しました。検証では2問目が例外条件を直接尋ねられなかったため、承認時に職人が確認する手順が必要です。

検証直後にCloud Runサービス、Cloud SQLインスタンス、Artifact Registryリポジトリ、一時バケット、専用サービスアカウントとIAM権限を削除し、一覧に残っていないことを確認しました。プラットフォームが管理するビルド履歴と監査ログは残ります。
## Adaptionの活用

Invent a Datasetで、板金案件の条件、架空の職人の回答、追加質問、判断カード、見積根拠を含む300行を生成しました。同分野の700行を加え、計1,000行で `Qwen/Qwen3-4B-Base` をAutoScientistでLoRA追加学習しました。Adaption上の評価ではベースモデルとの比較勝率は75%でした。

[学習結果](https://adaptionlabs.ai/app/dataset/2a67baa5-66b0-49e3-8062-dd841da1e983#autoscientist)から重みをエクスポートできます。上記の取得コマンドも同じ学習ジョブを参照します。専用モデルが追加質問と判断カードの下書きを作り、職人が原文を照合して承認します。次の案件との条件照合や、承認済みの工数・理由・原文の表示はLaravelが処理します。

## ペルソナ・問題・解決策の思索

| 段階 | 決めたこと |
| --- | --- |
| [ペルソナ](資料/ペルソナ/ペルソナ.md) | ベテラン職人の引退を控えた板金工場の社長、高橋美咲さん。 |
| [問題発見](資料/問題発見の仮説の評価・決定/評価.md) | 工数を変えた理由と、その判断が当てはまる条件が記録に残らない。 |
| [解決策](資料/解決策の仮説の評価・決定/評価.md) | AIが理由を聞き、職人が承認した記録を次の見積で参照する。 |
| [要件定義](資料/解決策の要件定義/要件定義.md) | 聞き取り、判断カードの承認、次の案件での原文確認に絞る。 |
| [テーマ「2026」](資料/テーマ「2026」と聞き書き帖.md) | 職人が引退する前に、翌年の見積で使える判断理由を残す。 |
