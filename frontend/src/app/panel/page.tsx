import type { Metadata } from "next";
import { SesionActual } from "@/modulos/acceso/SesionActual";

export const metadata: Metadata = { title: "Panel | NubeCarga", robots: { index: false } };

export default function PaginaPanel() {
  return <SesionActual />;
}
