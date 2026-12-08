import path from 'node:path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: {
      '@': path.resolve(import.meta.dirname, './src'),
      '@spa-shared': path.resolve(import.meta.dirname, '../packages/spa-shared/src'),
    },
  },
  server: {
    port: 5174,
  },
})
