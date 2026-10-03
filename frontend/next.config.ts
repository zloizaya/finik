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
};

export default withPWA(nextConfig);
