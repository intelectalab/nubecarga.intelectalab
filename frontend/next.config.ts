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
  // Sucursales y Rutas pasaron a ser pestañas: los enlaces guardados siguen sirviendo.
  async redirects() {
    return [
      { source: "/panel/sucursales", destination: "/panel/usuarios/sucursales", permanent: false },
      { source: "/panel/rutas/:resto*", destination: "/panel/tarifario/rutas/:resto*", permanent: false },
    ];
  },
  async headers() {
    return [{
      source: "/:ruta*",
      headers: [
        // Nadie puede mostrar NubeCarga dentro de otra página para robar clics o contraseñas.
        { key: "Content-Security-Policy", value: "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'" },
        { key: "X-Frame-Options", value: "DENY" },
        { key: "X-Content-Type-Options", value: "nosniff" },
        { key: "Referrer-Policy", value: "same-origin" },
      ],
    }];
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
