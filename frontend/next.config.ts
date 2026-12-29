import type { NextConfig } from "next";

const API_URL = process.env.API_URL ?? "http://127.0.0.1:8030";

const nextConfig: NextConfig = {
  cacheComponents: true,
  partialPrefetching: true,
  poweredByHeader: false,
  // El navegador llama a /api/v1 en este mismo sitio y Next lo pasa a Laravel: así no hace falta CORS.
  async rewrites() {
    return [{ source: "/api/v1/:ruta*", destination: `${API_URL}/api/v1/:ruta*` }];
  },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
