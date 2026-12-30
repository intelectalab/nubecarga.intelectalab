"use client";

import { useSesion } from "@/components/marco/sesion";
import { Pestanas } from "@/components/ui";

/** Las sucursales son solo para administradores: a los demás no se les muestra su pestaña. */
export function PestanasDeUsuarios() {
  const { puede, esAdministrador } = useSesion();
  if (!puede("GESTIONAR_USUARIOS")) return null;
  return (
    <Pestanas descripcion="Partes de Usuarios y roles" pestanas={[
      { ruta: "/panel/usuarios", nombre: "Usuarios" },
      { ruta: "/panel/usuarios/permisos", nombre: "Matriz de permisos" },
      ...(esAdministrador ? [{ ruta: "/panel/usuarios/sucursales", nombre: "Sucursales" }] : []),
    ]} />
  );
}
