<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>聞き書き帖｜曲げ工数の記録</title>
<link rel="stylesheet" href="/notebook.css">
</head>
<body>
<header><div class="wrap bar">
<div class="brand"><svg width="35" height="35" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M4 7h13l4 3 4-3h11v25H25l-4 3-4-3H4zM21 10v25M9 14h7m-7 6h7m-7 6h7m10-12h6m-6 6h6"/></svg>聞き書き帖</div>
<span class="mode">{{ $demo ? 'デモモード ・ 模擬応答' : (config('adaption.local_model') ? 'Adaption 専用モデル・ローカル推論' : 'Adaption 接続モード') }}</span>
<div class="user"><i>高</i>高橋 美咲</div>
</div></header>
<main class="wrap">
<nav><button id="interview">聞き取り</button><button id="review">判断カード</button><button id="estimate">見積の下書き</button></nav>
<div class="title"><div><small id="eyebrow"></small><h1 id="title"></h1></div><button class="sub" id="restart">＋ 新しい聞き取り</button></div>
<div id="alert" role="alert" hidden></div>
<div class="grid">
<aside class="paper" id="job">
<div class="row"><b id="jobTitle">取付ブラケット</b><code id="code">K-026</code></div>
<figure>
<svg viewBox="0 0 380 205" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="板金ブラケットの曲げ形状を示す参考図">
<g stroke="#28646c" stroke-width="1.6" stroke-linejoin="round">
<path fill="#dcecea" d="M47 99 222 37 259 53 84 116Z"/>
<path fill="#9ac3c1" d="M84 116 259 53V86L84 150Z"/>
<path fill="#eaf4f2" d="M84 150 259 86 307 107 132 172Z"/>
<path fill="#c5dedb" d="M132 172 307 107V72L132 135Z"/>
<path fill="#eff6f4" d="M132 135 307 72 340 87 165 150Z"/>
<path fill="none" stroke-width="3" d="M47 99 84 116V150L132 172V135L165 150"/>
<g fill="#f9fcfb" transform="rotate(-19)"><ellipse cx="58" cy="122" rx="10" ry="4"/><ellipse cx="186" cy="120" rx="10" ry="4"/><ellipse cx="121" cy="195" rx="10" ry="4"/><ellipse cx="248" cy="192" rx="10" ry="4"/></g>
<g stroke-width=".9"><path d="M47 92V58M222 30V2M47 67 222 5M42 64l9 6M217 2l10 7M174 156l20 10M347 91l18 10M187 162l172-64M189 155l-4 13M361 91l-5 14"/></g>
</g><g font-family="monospace" font-size="11" fill="#28646c"><text transform="translate(113 36) rotate(-20)">320</text><text x="16" y="186">ISOMETRIC</text><text x="305" y="186">参考図</text></g></svg>
</figure>
<dl id="spec"></dl>
<div class="initial">当初の見積工数 <strong>54<em> 分</em></strong></div>
</aside>
<aside class="paper" id="original" hidden></aside>
<section class="paper" id="work" aria-live="polite"></section>
</div>
<footer>聞き書き帖　 /　 板金加工 ・ 曲げ工程 <span>架空の案件を使った試作版</span></footer>
</main>
<script>window.initial={{ Js::from($state) }}; window.fields={{ Js::from($labels) }};</script>
<script src="/notebook.js"></script>
</body></html>
