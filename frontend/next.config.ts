import type { NextConfig } from "next";

/** Base URL of the ready Finik backend (API.md contract). */
const finikApiUrl = process.env.FINIK_API_URL ?? "http://localhost:8080";

const nextConfig: NextConfig = {
  output: "standalone",
  typescript: {
    ignoreBuildErrors: true,
  },
  reactStrictMode: false,
  /**
   * Same-origin proxy to the Finik backend. The SPA talks to `/finik-api/*`
   * by default (no CORS, no hardcoded host); override with NEXT_PUBLIC_API_URL
   * to call the backend directly. `/swagger` and its UI assets are also
   * proxied so the API docs are reachable on the same port as the app.
   */
  async rewrites() {
    return [
      {
        source: "/swagger",
        destination: `${finikApiUrl}/swagger`,
      },
      {
        source: "/swagger/:path*",
        destination: `${finikApiUrl}/swagger/:path*`,
      },
      {
        source: "/assets/:path*",
        destination: `${finikApiUrl}/assets/:path*`,
      },
      {
        source: "/finik-api/:path*",
        destination: `${finikApiUrl}/:path*`,
      },
    ];
  },
};

export default nextConfig;
