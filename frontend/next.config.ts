import type { NextConfig } from "next";

const securityHeaders = [
  { key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
];

const nextConfig: NextConfig = {
  // Self-contained server for the Docker image (frontend/Dockerfile); Vercel ignores it.
  output: "standalone",
  poweredByHeader: false,
  // HSTS is ignored by browsers over plain http, so sending it everywhere is harmless locally.
  headers: async () => [{ source: "/:path*", headers: securityHeaders }],
};

export default nextConfig;
