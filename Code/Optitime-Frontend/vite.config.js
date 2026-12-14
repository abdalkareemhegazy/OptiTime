import { networkInterfaces } from 'node:os'
import { fileURLToPath, URL } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { defineConfig, loadEnv } from 'vite'
import { apiServers } from './apiServers.js'

/**
 * Where the API listens, from `VITE_API_BASE_URL`. An address of this machine
 * is reached as 127.0.0.1: `localhost` costs Windows a fifth of a second on
 * every connection (it tries IPv6 first), and a network address changes with
 * the network.
 */
function apiOrigin(base) {
  const target = new URL(base || 'http://127.0.0.1:8000')
  const own = Object.values(networkInterfaces()).flatMap((list) => list.map((one) => one.address))
  if (target.hostname === 'localhost' || own.includes(target.hostname)) {
    target.hostname = '127.0.0.1'
  }
  return target.origin
}

/**
 * vue-i18n's development build has the browser's profiler time every phrase it
 * says, which is a tenth of a second on a long page. The words it does not
 * find are reported all the same (`src/i18n`).
 */
const quietWords = {
  name: 'quiet-words',
  transform: {
    filter: { id: /[\\/]node_modules[\\/](@intlify|vue-i18n)[\\/]/ },
    handler: (code) => code.replaceAll("process.env.NODE_ENV !== 'production'", 'false'),
  },
}

// The API under the page's own address (`api/config.js` asks it there), so the
// browser need not ask permission with a second request before each one.
const proxy = {
  '/api': apiServers(apiOrigin(loadEnv('', process.cwd()).VITE_API_BASE_URL)),
}

export default defineConfig(({ mode }) => ({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  optimizeDeps: {
    rolldownOptions: { plugins: [quietWords] },
  },
  server: {
    host: true,
    // The frame every page stands in, made ready as the server starts.
    warmup: { clientFiles: ['./src/main.js', './src/components/layout/*.vue'] },
    proxy,
  },
  // `npm run site`: the built site, served with the API under its own address too.
  preview: { host: true, proxy },
  define: mode === 'site' ? { 'import.meta.env.VITE_API_BASE_URL': '""' } : {},
}))
