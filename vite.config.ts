import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: [
      {
        find: '@/components',
        replacement: fileURLToPath(new URL('./app/ui/resources/js/Components', import.meta.url)),
      },
      {
        find: '@',
        replacement: fileURLToPath(new URL('./app/ui/resources/js', import.meta.url)),
      },
    ],
  },
  publicDir: false,
  build: {
    outDir: 'public/build',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: ['app/ui/resources/js/app.ts'],
      output: {
        manualChunks(id) {
          if (
            id.includes('node_modules/codemirror')
            || id.includes('node_modules/@codemirror/')
            || id.includes('node_modules/@lezer/')
          ) {
            return 'codemirror'
          }
          if (
            id.includes('node_modules/reka-ui')
            || id.includes('node_modules/@lucide/vue')
          ) {
            return 'ui-vendor'
          }
          if (id.includes('node_modules/')) {
            return 'vendor'
          }
        },
      },
    },
  },
})
