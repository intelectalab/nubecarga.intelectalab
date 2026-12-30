import type { Metadata } from "next";
import { ListaDeSolicitudes } from "@/modulos/superadmin/solicitudes/ListaDeSolicitudes";

export const metadata: Metadata = { title: "Lista de solicitudes | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <ListaDeSolicitudes />;
}
