"use client";

import { createContext, useContext } from "react";

export type Sesion = {
  usuario: { id: string; nombre: string; correo: string; rol: { codigo: string; nombre: string }; todas_las_sucursales: boolean; sucursales: string[] };
  empresa: { nombre: string; ruc: string };
  permisos: string[];
};

export const ContextoSesion = createContext<Sesion | null>(null);

/** Quién ingresó y qué puede hacer. Sirve para mostrar u ocultar; quien decide es la API. */
export function useSesion(): Sesion & { puede: (permiso: string) => boolean; esAdministrador: boolean } {
  const sesion = useContext(ContextoSesion);
  if (!sesion) throw new Error("useSesion solo funciona dentro del panel");
  return { ...sesion, puede: (permiso) => sesion.permisos.includes(permiso), esAdministrador: sesion.usuario.rol.codigo === "ADMINISTRADOR" };
}
