import type { Metadata } from "next";
import { ActivarCuenta } from "@/modulos/superadmin/ingreso/ActivarCuenta";

export const metadata: Metadata = { title: "Activar cuenta | NubeCarga" };

export default function Pagina() {
  return <ActivarCuenta />;
}
