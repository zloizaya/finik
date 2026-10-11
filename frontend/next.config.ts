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
  typescript: { ignoreBuildErrors: true },
  turbopack: {},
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
        { key: 'Content-Security-Policy', value: "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'" },
      ],
    },
  ],
};

export default withPWA(nextConfig);
