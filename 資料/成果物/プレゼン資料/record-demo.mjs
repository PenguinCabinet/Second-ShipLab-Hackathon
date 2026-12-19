// ローカルの専用モデル用。実際の操作を時刻付きで収録し、字幕を焼き込む。
import { chromium } from 'playwright-core'
import { strict as assert } from 'node:assert'
import { mkdirSync, writeFileSync } from 'node:fs'
import { execFileSync } from 'node:child_process'
import { setTimeout as wait } from 'node:timers/promises'
import { performance } from 'node:perf_hooks'
const out = '.slidev/recording'
mkdirSync(out, {recursive:true})
const browser = await chromium.launch({channel:'chrome',headless:true})
const p = await browser.newPage({viewport:{width:1200,height:675}, deviceScaleFactor:1.6, locale:'ja-JP'})
p.setDefaultTimeout(120000)
const times = []
try {
  await p.goto('http://127.0.0.1:'+(process.env.DEMO_PORT||8391)+'/', { waitUntil:'networkidle' })
  assert.match(await p.locator('.mode').innerText(), /専用モデル・ローカル推論/)
  await p.locator('#example').waitFor()
  await p.addStyleTag({content:`
    body { padding-bottom:110px } ::-webkit-scrollbar { display:none }
    #film-title {position:fixed;bottom:0;left:0;width:100%;height:84px;color:#fff;background:#0e3232;z-index:9999;display:flex;align-items:center;padding:0 45px;gap:30px;pointer-events:none; font:600 25px/1.4 "Yu Gothic UI",sans-serif}
    #film-title .part {font-size:16px; color:#95e7c6;min-width:124px;letter-spacing:0.05em;border-right:1px solid #629189;line-height:1.6}
    #film-title .mode-label {font-size:15px; font-weight:400; margin-left:auto; color:#c3d9d7}
    #film-pointer {position:fixed;left:0;top:0;z-index:9998;pointer-events:none;transition:transform .48s ease-in-out;filter:drop-shadow(0 1px 3px #0006)}
    #film-pointer.hit:before {content:"";position:absolute;left:-22px;top:-22px;border:3px solid #de6f22;border-radius:50%;width:42px;height:42px;box-shadow:0 0 0 5px #fff9}
  `})
  await p.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend','<div id="film-title"><div class="part"></div><div class="caption"></div><div class="mode-label">推論の待ち時間を短縮</div></div><div id="film-pointer" style="transform:translate(1115px,500px)"><svg width="24" height="30" viewBox="0 0 24 30"><path d="M2 2L21 17 13 18 18 27 13 29 8 20 2 25Z" fill="#172526" stroke="white" stroke-width="1.6"/></svg></div>')
  })
  const caption = (part, line) => p.evaluate(([part,line])=>{
    document.querySelector('#film-title .part').textContent=part
    document.querySelector('#film-title .caption').textContent=line
  },[part,line])
  const scroll = async sel => {
    await p.locator(sel).evaluate(el=>window.scrollTo({top:el.getBoundingClientRect().top + scrollY - 20,behavior:'smooth'}))
    await wait(650)
  }
  const point = async sel => {
    const el=p.locator(sel)
    await el.waitFor()
    let r=await el.boundingBox()
    if (r.y+r.height > 584 || r.y<0) {
      await el.evaluate(n=>window.scrollBy({top:n.getBoundingClientRect().bottom-535,behavior:'smooth'}))
      await wait(620)
      r=await el.boundingBox()
    }
    const x=r.x+Math.min(r.width*.68,r.width-8), y=r.y+r.height*.60
    await p.locator('#film-pointer').evaluate((n,[x,y])=>n.style.transform='translate('+x+'px,'+y+'px)', [x,y])
    await p.mouse.move(x,y)
    await wait(610)
    return {x,y}
  }
  const click=async sel=>{
    const {x,y}=await point(sel)
    await p.locator('#film-pointer').evaluate(n=>n.classList.add('hit'))
    await wait(165)
    await p.mouse.click(x,y)
    await wait(205)
    await p.locator('#film-pointer').evaluate(n=>n.classList.remove('hit'))
    pauseAt=performance.now()
    await p.locator('body:not(.busy)').waitFor()
    skipped+=performance.now()-pauseAt
    pauseAt=0
    console.log(sel, await p.locator('#title').innerText())
    assert.equal(await p.locator('#alert').isVisible(),false)
  }
  await caption('見積のわけ','職人が見積を直した理由を、次の案件に残します。')
  const start=performance.now()
  let skipped=0, pauseAt=0
  const at=async t=>wait(Math.max(0,1000*t-(performance.now()-start-skipped)))
  let stop=false
  const capture=(async()=>{
    while(!stop && (pauseAt || performance.now()-start-skipped < 60000)){
      if(pauseAt){await wait(50);continue}
      const t=performance.now()-start-skipped
      const bytes=await p.screenshot({type:'jpeg',quality:94})
      writeFileSync(out+'/'+times.length+'.jpg',bytes)
      times.push(t)
      await wait(Math.max(0,65-(performance.now()-start-skipped-t)))
    }
  })()
  try {
    await at(3)
    await scroll('#job')
    await caption('01　聞き取り','当初の見積は54分。鈴木さんに工数を尋ねます。')
    await at(5); await click('#example')
    await at(7.7); await click('#next')
    await caption('01　聞き取り','「2時間見ろ」。なぜ54分では足りないのでしょうか。')
    await at(11.2); await click('#example')
    await caption('01　聞き取り','板が跳ねるので、1枚ずつ手で支える時間がかかります。')
    await at(15.4); await click('#next')
    await caption('01　聞き取り','どんな条件なら支えずに済むか、例外も聞きます。')
    await at(18.5); await click('#example')
    await at(21); await click('#next')
    await p.locator('#reason').waitFor()
    await scroll('#original')
    // 例示した回答原文をもとに、職人役がモデルの下書きを訂正する。
    await caption('02　承認','原文と異なる工数を鈴木さんが直し、判断の根拠を確認します。')
    await at(24)
    for(const [id,value] of Object.entries({situation:'曲げ8か所、10枚。当初の見込みは54分。',evidence:'図面の張り出し',risk:'板が跳ねる',decision:'曲げ工数は2時間と見込む。'})){const field=p.locator('#'+id); const text=await field.inputValue(); console.log(id,text); if(text!==value){await field.fill(value); await wait(310)}}
    await at(26); await click('#reason')
    await p.locator('#reason').fill('板が跳ねるため、1枚ずつ手で支える時間がかかる。張り出しが短い場合は支えなくてよい。')
    await caption('02　承認','鈴木さん本人が理由と例外を確認し、表現を直します。')
    await at(30.5); await click('#approve')
    await p.locator('#go').waitFor()
    assert.equal(await p.locator('#saved').innerText(),'承認済み')
    await caption('02　承認','承認した記録は、すぐに次の見積で参照できます。')
    await at(34.4); await click('#go')
    await p.locator('#match').waitFor()
    await scroll('#job')
    await caption('03　次の見積','別の案件を開きます。例外を確認するまで工数は空欄です。')
    await at(39.4); await click('#match')
    await p.locator('summary').waitFor()
    assert.equal(await p.locator('.result strong').innerText(),'2時間')
    await caption('03　次の見積','条件が一致し、例外にも当たらないため、参考値は2時間です。')
    await at(44); await click('summary')
    await scroll('.result')
    await caption('03　次の見積','根拠を開くと、鈴木さんが実際に答えた言葉までたどれます。')
    await at(49); await scroll('#job')
    await caption('03　次の見積','では、今回の板の張り出しが短かったら？')
    await at(51.7); await click('#except')
    assert.equal(await p.locator('.result strong').innerText(),'—')
    await caption('03　次の見積','例外に当たるので、前回の2時間は転記しません。')
    await at(55.2); await click('#match')
    await caption('見積のわけ','職人が見積を直した理由を聞き取り、次の見積に生かす。')
    await at(60)
  } finally {stop=true; await capture}
} finally {await browser.close()}
const list=times.map((t,i)=>'file '+i+'.jpg\nduration '+(((times[i+1]??60000)-(i===0?0:t))/1000).toFixed(4)).join('\n')
writeFileSync(out+'/frames.txt',list+'\nfile '+(times.length-1)+'.jpg\n')
console.log('収録フレーム数',times.length)
execFileSync('ffmpeg',['-loglevel','error','-y','-f','concat','-safe','0','-i',out+'/frames.txt','-vf','fps=25,tpad=stop_mode=clone:stop_duration=1,format=yuv420p','-frames:v','1500','-c:v','libx264','-preset','veryfast','-crf','17','-movflags','+faststart','../紹介動画.mp4'],{stdio:'inherit'})

