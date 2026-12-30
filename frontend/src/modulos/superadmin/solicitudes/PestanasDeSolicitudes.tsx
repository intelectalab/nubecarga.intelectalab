import { Pestanas } from "@/components/ui";

export function PestanasDeSolicitudes() {
  return <Pestanas descripcion="Formas de ver las solicitudes" pestanas={[{ ruta: "/superadmin/solicitudes", nombre: "Tablero" }, { ruta: "/superadmin/solicitudes/lista", nombre: "Lista" }]} />;
}
