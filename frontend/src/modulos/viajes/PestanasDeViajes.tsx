import { Pestanas } from "@/components/ui";
import { RUTA, RUTA_SOLICITUDES, RUTA_TERCEROS } from "./tipos";

export function PestanasDeViajes() {
  return <Pestanas descripcion="Partes de Órdenes de viaje" pestanas={[{ ruta: RUTA, nombre: "Órdenes" }, { ruta: RUTA_SOLICITUDES, nombre: "Solicitudes" }, { ruta: RUTA_TERCEROS, nombre: "Transportistas" }]} />;
}
