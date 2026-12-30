"use client";

import { createContext, useContext } from "react";

/** Una persona del equipo de NubeCarga. */
export type Superadmin = { id: string; nombre: string; correo: string; /** Gestiona al equipo. */ administra: boolean };

export const ContextoSuperadmin = createContext<Superadmin | null>(null);

export function useSuperadmin(): Superadmin {
  const sesion = useContext(ContextoSuperadmin);
  if (!sesion) throw new Error("useSuperadmin solo funciona dentro del superadmin");
  return sesion;
}

const PENDIENTE = "nubecarga:superadmin:volver";

/** Recuerda qué página se quería abrir, por ejemplo la solicitud del correo, para mostrarla después de ingresar. */
export function recordarDestino(ruta: string) {
  try {
    sessionStorage.setItem(PENDIENTE, ruta);
  } catch {
    // Sin memoria del navegador se abre la primera pantalla.
  }
}

export function destinoPendiente(): string {
  try {
    const ruta = sessionStorage.getItem(PENDIENTE);
    sessionStorage.removeItem(PENDIENTE);
    if (ruta && /^\/superadmin\/(?!ingresar|activar)[a-z-]+(\/[\w-]+)?$/.test(ruta)) return ruta;
  } catch {
    // Igual que arriba.
  }
  return "/superadmin/inicio";
}
