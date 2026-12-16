import { copyFileSync, existsSync, mkdirSync, rmSync } from 'node:fs'
const source = new URL('../紹介動画.mp4', import.meta.url)
const target = new URL('./public/demo.mp4', import.meta.url)
mkdirSync(new URL('./public/', import.meta.url), { recursive: true })
if (existsSync(source)) copyFileSync(source, target)
else {
  if (existsSync(target)) rmSync(target)
  console.warn('紹介動画.mp4 が見つかりません。3枚目の動画は再生できません。')
}

