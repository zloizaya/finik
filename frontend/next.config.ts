import type { NextConfig } from 'next';

const nextConfig: NextConfig = {
  output: 'standalone',
  // Frontend-пакеты workspace отдают TS/TSX-исходники: Next должен
  // компилировать их, а не считать готовым кодом из node_modules.
  transpilePackages: [
    '@finik/feature-bizon365',
    '@finik/feature-crm',
    '@finik/feature-crm-automation',
    '@finik/feature-imbox',
    '@finik/feature-salebot',
    '@finik/feature-uis',
    '@finik/feature-wazzup',
  ],
  turbopack: {},
  experimental: {
    // В контейнере у сервиса frontend включён tty, и `next build` показывает
    // интерактивное меню обновления Next.js — сборка висит и не доходит до старта.
    // Обновляем зависимости вручную через bun, без блокирующего промпта.
    agentUpgrade: false,
    // Миграция amoCRM может идти дольше стандартных 30 секунд прокси Next.
    // Не обрываем длинный запрос на своей стороне: PHP уже работает без
    // max_execution_time, а браузер ждёт ответ до завершения операции.
    proxyTimeout: 30 * 60 * 1000,
  },
  rewrites: async () => [
    { source: '/imbox/amocrm/oauth/callback', destination: `${process.env.FINIK_API_URL || 'http://localhost:8080'}/imbox/amocrm/oauth/callback` },
    // Публичный webhook Wazzup: NPM проксирует домен на frontend, а backend
    // доступен только через rewrite-ы. Путь /wazzup/webhook/* обслуживает app.
    { source: '/wazzup/webhook/:path*', destination: `${process.env.FINIK_API_URL || 'http://localhost:8080'}/wazzup/webhook/:path*` },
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

export default nextConfig;
