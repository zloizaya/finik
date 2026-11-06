import type { NextConfig } from 'next';

const isProd = process.env.NODE_ENV === 'production';
const withPWA = require('next-pwa')({
  dest: 'public',
  disable: !isProd,
  register: true,
  skipWaiting: true,
});

const nextConfig: NextConfig = {
  output: 'standalone',
  turbopack: {},
  experimental: {
    // В контейнере у сервиса frontend включён tty, и `next build` показывает
    // интерактивное меню обновления Next.js — сборка висит и не доходит до старта.
    // Обновляем зависимости вручную через bun, без блокирующего промпта.
    agentUpgrade: false,
  },
  rewrites: async () => [
    { source: '/finik-api/:path*', destination: `${process.env.FINIK_API_URL || 'http://localhost:8080'}/:path*` },
    { source: '/swagger/:path*', destination: `${process.env.FINIK_API_URL || 'http://localhost:8080'}/swagger/:path*` },
    { source: '/assets/:path*', destination: `${process.env.FINIK_API_URL || 'http://localhost:8080'}/assets/:path*` },
  ],
  headers: async () => [
    {
      source: '/:path*',
      headers: [
        { key: 'X-Content-Type-Options', value: 'nosniff' },
        { key: 'X-Frame-Options', value: 'DENY' },
        { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
        { key: 'Strict-Transport-Security', value: 'max-age=63072000; includeSubDomains' },
        // CSP вынесен в proxy.ts (nonce-based): статический script-src 'self'
        // блокировал инлайн-скрипты Next.js App Router, и приложение не гидрировалось.
      ],
    },
  ],
};

export default withPWA(nextConfig);
