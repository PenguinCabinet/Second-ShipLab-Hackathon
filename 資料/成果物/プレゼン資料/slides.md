---
theme: default
title: 見積のわけ
layout: none
defaults:
  layout: none
canvasWidth: 1280
aspectRatio: 16/9
colorSchema: light
drawings:
  enabled: false
fonts:
  provider: none
transition: none
---

<section class="folio front">
  <div class="edition">第2回 ShipLab Hackathon</div>
  <h1>見積のわけ</h1>
  <div class="binding"><span>板金工場の見積記録</span><span>ペンギン内閣</span></div>
</section>

<!--
**発表メモ**
- 「この仕事は2時間見ろ」。その一言を聞けるのが今年限りだとしたら、何を残しますか。
-->

---

<section class="folio pitch">
  <div class="index">02</div>
  <div>職人が見積を直した理由を聞き取り、<br><strong>次の見積に生かす。</strong></div>
</section>

<!--
**発表メモ**
- 見積のわけは、職人に何を聞けばよいかをAIが一問ずつ提案するWebサービスです。まずは、曲げ加工の見積をご覧ください。
-->

---

<section class="folio demo">
  <div class="index">03</div>
  <h2>デモ動画</h2>
  <div class="demo-card">
    <img src="/demo-preview.jpg" alt="新しい案件の見積画面。参考工数の2時間と、その根拠が表示されている。">
    <div class="demo-links">
      <a href="https://www.youtube.com/watch?v=7fvyn_C4BeY" target="_blank" rel="noopener noreferrer">YouTubeで見る</a>
      <a href="https://github.com/PenguinCabinet/Second-ShipLab-Hackathon" target="_blank" rel="noopener noreferrer">リポジトリで見る</a>
    </div>
  </div>
</section>

<!--
**発表メモ**
- 60秒の操作例。職人の回答が次の案件の根拠になるところまで見せます。
-->

---

<section class="folio">
  <div class="index">04</div>
  <h2>職人に直接聞ける最後の一年</h2>
  <div class="intro">従業員12人の板金工場を想定した架空の例です。</div>
  <div class="pair">
    <div><span>社長</span><div>高橋美咲さん</div><p>翌日までに見積を返したい。<br>加工時間をどう読めばいいか。</p></div>
    <div><span>ベテラン職人</span><div>鈴木実さん</div><p>図面を見て工数を見直す。<br>2027年に引退する予定。</p></div>
  </div>
</section>

<!--
**発表メモ**
- 2026年のうちに、鈴木さんが図面のどこを見ているのか、美咲さんが後から確かめられるようにします。


**出典**
- 資料/ペルソナ/ペルソナ.md 第2節、第3節
-->

---

<section class="folio">
  <div class="index">05</div>
  <h2>同じ図面でなぜ工数が変わるのか？</h2>
  <div class="pair times">
    <div><span>美咲さんの計算</span><div>54分</div><p>段取り30分と曲げ8か所分</p></div>
    <div><span>鈴木さんの見立て</span><div>2時間</div><p>板が跳ねるので1枚ずつ支える</p></div>
  </div>
  <div class="ending">日報に工数だけが残ると、次も本人に聞くことになります。</div>
</section>

<!--
**発表メモ**
- 1か所3分で8か所、段取りを足して54分です。図面から板の張り出しに気づいた鈴木さんは、手で支える分まで見込んでいました。


**出典**
- 資料/ペルソナ/ペルソナ.md 第2節
- 資料/解決策の要件定義/要件定義.md 判断カードの例
-->

---

<section class="folio">
  <div class="index">06</div>
  <h2>「2時間見ろ」の続きをAIが聞く</h2>
  <dl>
    <dt>理由を聞く</dt><dd>なぜ54分では足りないのですか？</dd>
    <dt>例外を聞く</dt><dd>どんな板なら手で支えずに済みますか？</dd>
    <dt>本人が確認する</dt><dd>鈴木さんが回答の原文と記録を見比べ、<br>修正してから承認します。</dd>
  </dl>
</section>

<!--
**発表メモ**
- 例えば張り出しが短い場合、同じ見方は使えません。例外も一緒に残すと、次の案件に当てはまるかを判断できます。


**出典**
- 資料/解決策の要件定義/要件定義.md 1件の聞き取りから次の見積まで
-->

---

<section class="folio">
  <div class="index">07</div>
  <h2>Google Cloudへのデプロイを検証</h2>
  <dl class="model">
    <dt>Cloud Run</dt><dd>東京リージョンでコンテナを起動し、<br>認証付きのリクエストで画面表示を確認。</dd>
    <dt>Cloud SQL</dt><dd>MySQLに接続し、判断記録のテーブルを作成。<br>アプリを更新しても記録は残る。</dd>
    <dt>推論サーバー</dt><dd>専用モデルが追加質問と下書きを作る。<br>承認済みの工数はデータベースから引く。</dd>
  </dl>
</section>

<!--
**発表メモ**
- Cloud Runから専用サービスアカウントでCloud SQLに接続し、マイグレーションの完了とHTTP 200を確認しました。クラウド検証は模擬応答で行い、検証直後に一時環境を削除しました。Adaptionへの接続はローカルで確認しました。


**出典**
- 資料/解決策の要件定義/要件定義.md Adaptionと記録の扱い
-->

---

<section class="folio">
  <div class="index">08</div>
  <h2>Adaptionで聞き取り用のモデルを育てる</h2>
  <dl class="model">
    <dt>学習データ</dt><dd>架空の板金案件300件をAdaptionで生成し、<br>同分野の例700件を加えた。</dd>
    <dt>ベースモデル</dt><dd>Qwen3 4B BaseをAutoScientistで<br>追加学習した。</dd>
    <dt>アプリでの利用</dt><dd>専用モデルが理由や例外を聞き、<br>回答を判断カードの下書きにまとめる。</dd>
  </dl>
</section>

<!--
**発表メモ**
- 学習例には板金案件の条件、職人の回答、次の質問、判断カード、見積根拠を含めました。AutoScientistの評価ではベースモデルとの比較勝率が75%でした。学習済みの重みをローカルで動かし、承認や見積での条件照合はLaravelが担当します。


**出典**
- 資料/解決策の要件定義/要件定義.md Adaptionと記録の扱い
- [Adaption 使い方ガイド](https://docs.google.com/document/d/12wifIwzcq80jeLvEv8G2WRoobZPi9uCXw90upA7qHH4/edit?tab=t.0)
-->

---

<section class="folio">
  <div class="index">09</div>
  <h2>2026年、鈴木さんに聞けるうちに</h2>
  <div class="intro">AIが日報を要約できても、「2時間」と決めた理由は日報にない。</div>
  <div class="pair">
    <div><span>2026年　引退前</span><div>AIが鈴木さんに聞く</div><p>「なぜ2時間ですか？」<br>「板が跳ねるから1枚ずつ支える」</p></div>
    <div><span>2027年　引退後</span><div>美咲さんが見積もる</div><p>「今回も板を支える？」<br>図面で板の張り出しを確かめる。</p></div>
  </div>
</section>

<!--
**発表メモ**
- 生成AIが進歩しても、日報にない理由を後から本人に確かめる機会は、引退とともに失われます。だから、鈴木さんがいる2026年にAIを聞き手にします。来年、美咲さんが違う図面を前にしたときも、どこを見て工数を決めればいいか分かるようにするためです。
-->
