import type { Metadata } from "next";
import { Archivo, IBM_Plex_Sans } from "next/font/google";
import "./globals.css";

const titulo = Archivo({ variable: "--fuente-titulo", subsets: ["latin"] });
const texto = IBM_Plex_Sans({ variable: "--fuente-texto", subsets: ["latin"], weight: ["400", "500", "600"] });

export const metadata: Metadata = {
  title: "NubeCarga",
  description: "Gestión integral de transporte de carga",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="es-PE" className={`${titulo.variable} ${texto.variable} antialiased`}>
      <body className="min-h-dvh">{children}</body>
    </html>
  );
}
