import { defineConfig } from 'vite'

// Windows で既存の出力を消す際に Node が異常終了するため、上書きで更新する。
export default defineConfig({ build: { emptyOutDir: false } })

