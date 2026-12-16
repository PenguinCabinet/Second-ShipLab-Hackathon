import { chromium } from 'playwright-core'
import { preview } from 'vite'
import { existsSync, mkdirSync } from 'node:fs'
import { strict as assert } from 'node:assert'
const server = await preview({ preview: { host: '127.0.0.1', port: 4197, strictPort: true } })
const browser = await chromium.launch({ channel: 'chrome', headless: true })
try {
  const p = await browser.newPage({viewport: {width: 1280, height: 720}})
  p.on('pageerror', error => console.error(error.message))
  mkdirSync('.slidev', { recursive: true })
  for(let i=1; i<=9; i++) {
    await p.goto('http://127.0.0.1:4197/'+i)
    await p.waitForSelector('.folio:visible')
    await p.waitForTimeout(450)
    await p.mouse.move(1200, 400)
    await p.screenshot({path: '.slidev/'+i+'.png'})
    const check = await p.evaluate(() => [...document.querySelectorAll('.folio')].filter(el=>el.getBoundingClientRect().width && el.checkVisibility({visibilityProperty:true})).map(el=>[el.innerText.slice(0,20),el.scrollWidth,el.scrollHeight,el.querySelector('h2')?.offsetHeight]))
    console.log(i,check)
    assert.equal(check.length, 1)
    assert.deepEqual(check[0].slice(1,3), [1280, 720])
    if (i === 3 && existsSync('dist/demo.mp4')) {
      const video = p.locator('video:visible')
      await p.waitForFunction(() => document.querySelector('video')?.currentTime > 0, null, { timeout: 8000 })
      const duration = await video.evaluate(el => el.duration)
      assert(Math.abs(duration - 60) < 0.1)
      console.log('動画秒数', duration)
    }
  }
} finally {
  await browser.close()
  await server.close()
}
