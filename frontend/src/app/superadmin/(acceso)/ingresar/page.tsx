import type { Metadata } from "next";
import { IngresoDeSuperadmin } from "@/modulos/superadmin/ingreso/IngresoDeSuperadmin";

export const metadata: Metadata = { title: "Administración | NubeCarga" };

export default function Pagina() {
  return <IngresoDeSuperadmin />;
}
