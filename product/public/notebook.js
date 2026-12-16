const $ = id => document.getElementById(id);
let state=window.initial;
const examples=['2時間見ろ','張り出しが長くて板が跳ねる。1枚ずつ手で支える分、時間がかかる。','張り出しが短い場合は支えなくていい。'];
const esc = value => String(value??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
let busy=false;
async function send(path,payload,done){
 if(busy)return;
 busy=true;document.body.classList.add('busy');$('alert').hidden=true;
 try{
  const res=await fetch('/'+path,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify(payload)});
  const data=await res.json();
  if(!res.ok) throw Error(Object.values(data.errors||{}).flat()[0]||'画面を更新してもう一度お試しください。');
  done(data);
 }catch(e){
  $('alert').textContent=e instanceof TypeError ? '通信に失敗しました。もう一度お試しください。' : e.message;
  $('alert').hidden=false;
 }finally{busy=false;document.body.classList.remove('busy');}
}
function job(variant='original'){
 const items={'材質':variant==='material'?'SPCC':'SUS304','板厚':'1.5 mm','曲げ':'8か所','数量':variant==='quantity'?'20枚':'10枚','設備':'PB-98','張り出し':variant==='short'?'短い':'長い'};
 $('spec').innerHTML=Object.entries(items).map(([key,value])=>'<div><dt>'+key+'</dt><dd>'+value+'</dd></div>').join('');
 $('code').textContent=({original:'K-026',same:'K-041',short:'K-042',quantity:'K-043',material:'K-044'})[variant];
 $('jobTitle').textContent=variant==='original'?'取付ブラケット':'取付ブラケット ・ 新規';
}
function layout(tab,title,caption){
 $('title').textContent=title;$('eyebrow').textContent=caption;
 for(const id of ['interview','review','estimate']) $(id).classList.toggle('active',tab===id);
 $('job').hidden=tab==='review';$('original').hidden=tab!=='review';
 $('review').disabled=!state.card;$('restart').hidden=!state.answers.length;
 $('alert').hidden=true;
}
function originals(answers){
 return answers.map((answer,i)=>'<div class="answer"><small>'+['最初の判断','理由','例外'][i]+'</small><p>'+esc(answer)+'</p></div>').join('');
}
function interview(){
 if(state.card){review();return;}
 const step=state.answers.length;
 layout('interview','職人に聞く','01　/　聞き取り');job();
 $('work').innerHTML='<div class="row"><span class="tag">質問 '+(step+1)+'　・　'+esc(state.prompt.field)+'</span><span class="muted">鈴木 実さんに聞く</span></div>'+
 (step?'<blockquote><small>直前の回答</small><p>'+esc(state.answers.at(-1))+'</p></blockquote>':'')+
 '<h2>'+esc(state.prompt.question)+'</h2><div class="row"><label for="answer">鈴木さんの回答</label><button class="link" id="example">回答例を使う</button></div>'+
 '<textarea rows="3" id="answer" maxlength="300" placeholder="聞き取った言葉を、そのまま入力してください。"></textarea>'+
 '<div class="actions"><button id="unknown" class="link">未確認にする</button><button class="primary" id="next">'+(step===2?'判断カードを作る':'次の質問へ')+'　→</button></div>';
 $('example').onclick=()=>{$('answer').value=examples[step];$('answer').focus();};
 $('unknown').onclick=()=>{$('answer').value='未確認';};
 $('next').onclick=()=>{
  const answer=$('answer').value.trim();if(!answer){$('answer').focus();return;}
  send('answer',{step,answer},data=>{state=data;interview();});
 };
}
function review(){
 const card=state.card, approved=!!card.approved_at;
 layout('review','判断を確かめる','02　/　判断カード');
 $('original').innerHTML='<div class="row"><b>鈴木さんの回答原文</b><code>K-026</code></div>'+originals(card.answers)+'<div class="initial">当初の見積工数<strong>54<em> 分</em></strong></div>';
 $('work').innerHTML='<div class="row"><b>判断カード</b><span id="saved" class="tag">'+(approved?'承認済み':'下書き')+'</span></div>'+
 Object.entries(window.fields).map(([key,label])=>'<label class="field"><span>'+label+'</span><textarea maxlength="1000" rows="'+(key==='reason'?3:1)+'" id="'+key+'" '+(approved?'readonly':'')+'>'+esc(card.fields[key])+'</textarea></label>').join('')+
 '<label class="field"><span>参考工数（分）</span><input type="number" id="minutes" min="1" max="1440" value="'+esc(card.minutes)+'" '+(approved?'readonly':'')+'></label>'+
 '<p class="muted">'+(approved?'鈴木 実　承認　'+new Date(card.approved_at).toLocaleString('ja-JP'):'鈴木 実さんが原文と照らし合わせて承認します。')+'</p><div class="actions">'+
 (approved?'<button class="primary" id="go">次の見積へ　→</button>':'<button class="sub" id="draft">下書き保存</button><button class="primary" id="approve">承認して保存</button>')+'</div>';
 if(approved){$('go').onclick=()=>estimate();return;}
 const save=approve=>send('save',{approve,minutes:$('minutes').value,fields:Object.fromEntries(Object.keys(window.fields).map(key=>[key,$(key).value]))},data=>{
  state.card=data.card;review();if(!approve)$('saved').textContent='下書き保存済み';
 });
 $('draft').onclick=()=>save(false);$('approve').onclick=()=>save(true);
}
function estimate(variant='same',exception='unknown'){
 send('estimate',{variant,exception},data=>{
  layout('estimate','次の案件で見積もる','03　/　見積の下書き');job(variant);
  const messages={none:'条件に合う承認済みの記録がありません。',mismatch:'数量が前回の10枚から20枚に変わりました。工数を再確認してください。',unknown:'前回の例外に当たるか確認してください。',exception:'例外に当たるため、過去の工数は使いません。',match:'案件条件が一致し、例外に当たらないことを確認しました。'};
  $('work').innerHTML='<div class="row"><b>新しい案件</b><span class="tag">見積の下書き</span></div>'+
   '<select id="variant" aria-label="新しい案件" style="margin:13px 0"><option value="same">K-041　同じ加工条件</option><option value="short">K-042　張り出しが短い</option><option value="quantity">K-043　数量が異なる</option><option value="material">K-044　材質が異なる</option></select>'+
   (variant==='same'&&data.status!=='none'?'<p>今回の張り出しは、手で支えなくて済む長さですか？</p><button class="choice '+(exception==='match'?'active':'')+'" id="match">例外に当たらない</button><button class="choice '+(exception==='exception'?'active':'')+'" id="except">例外に当たる</button>':'')+
   '<div class="result"><small>承認済みの参考工数</small><strong>'+(data.minutes?format(data.minutes):'—')+'</strong><p>'+messages[data.status]+'</p></div>'+
   (data.source?'<b>根拠　・　'+esc(data.source.job_id)+'</b><p>'+esc(data.basis)+'</p><details><summary>回答原文を開く</summary>'+originals(data.source.answers)+'</details>':'')+
   '<p class="muted" style="margin-top:12px">'+esc(data.check)+'</p>';
   $('variant').value=variant;$('variant').onchange=()=>estimate($('variant').value);
   if($('match')){$('match').onclick=()=>estimate(variant,'match');$('except').onclick=()=>estimate(variant,'exception');}
 });
}
function format(minutes){return (minutes>=60?Math.floor(minutes/60)+'時間':'')+(minutes%60?minutes%60+'分':'');}
$('interview').onclick=interview;$('review').onclick=review;$('estimate').onclick=()=>estimate();
$('restart').onclick=()=>send('restart',{},data=>{state=data;interview();});
interview();
