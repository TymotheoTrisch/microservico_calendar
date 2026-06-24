import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const configDirectory = fileURLToPath(new URL('.', import.meta.url));
const certificatePath = resolve(configDirectory, 'certs/admin-panel.pem');
const certificateKeyPath = resolve(configDirectory, 'certs/admin-panel-key.pem');
const proxyTarget = process.env.VITE_PROXY_TARGET ?? 'http://127.0.0.1:48080';
const useHttps = process.env.VITE_ADMIN_HTTPS !== 'false';
const https = useHttps && existsSync(certificatePath) && existsSync(certificateKeyPath)
  ? {
      cert: readFileSync(certificatePath),
      key: readFileSync(certificateKeyPath),
    }
  : undefined;

export default defineConfig({
  plugins: [react()],
  build: {
    manifest: true,
    rollupOptions: {
      output: {
        manualChunks(id) {
          if (!id.includes('node_modules')) {
            return undefined;
          }

          if (id.includes('@azure/msal-browser')) {
            return 'msalClient';
          }

          if (id.includes('react') || id.includes('react-dom')) {
            return 'react';
          }

          if (id.includes('react-router-dom') || id.includes('@remix-run')) {
            return 'router';
          }

          if (id.includes('@tanstack/react-query')) {
            return 'query';
          }

          if (id.includes('axios')) {
            return 'http';
          }

          if (id.includes('zod')) {
            return 'validation';
          }

          if (id.includes('lucide-react')) {
            return 'icons';
          }

          return 'vendor';
        },
      },
    },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    allowedHosts: [
      '10.1.2.35',
      'WDSBRCBO-00096',
      'wdsbrcbo-00096',
      'WDSBRCBO-00096.secullum.intra',
      'wdsbrcbo-00096.secullum.intra',
      'localhost',
      '127.0.0.1',
    ],
    https,
    proxy: {
      '/api/admin': {
        target: proxyTarget,
        changeOrigin: true,
      },
      '/api/auth': {
        target: proxyTarget,
        changeOrigin: true,
      },
    },
  },
});
