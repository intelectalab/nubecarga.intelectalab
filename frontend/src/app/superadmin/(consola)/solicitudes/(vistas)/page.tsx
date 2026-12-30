import type { Metadata } from "next";
import { TableroDeSolicitudes } from "@/modulos/superadmin/solicitudes/TableroDeSolicitudes";

export const metadata: Metadata = { title: "Solicitudes | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <TableroDeSolicitudes />;
}
