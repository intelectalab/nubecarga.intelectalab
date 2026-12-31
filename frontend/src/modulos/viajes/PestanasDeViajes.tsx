import { Pestanas } from "@/components/ui";
import { RUTA, RUTA_SOLICITUDES } from "./tipos";

export function PestanasDeViajes() {
  return <Pestanas descripcion="Partes de Órdenes de viaje" pestanas={[{ ruta: RUTA, nombre: "Órdenes" }, { ruta: RUTA_SOLICITUDES, nombre: "Solicitudes" }]} />;
}
