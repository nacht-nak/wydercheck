import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')

  return {
    plugins: [react()],
    server: {
      // Local dev: forward /api to Laravel (php artisan serve) so no CORS setup is needed.
      proxy: {
        '/api': env.DEV_API_PROXY ?? 'http://127.0.0.1:8000',
      },
    },
  }
})
