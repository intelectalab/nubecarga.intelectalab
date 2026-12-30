"use client";

import { useSyncExternalStore } from "react";

const CLAVE = "nubecarga:menu-plegado";
const CAMBIO = "nubecarga:menu-plegado-cambio";
// Si el navegador no deja guardar, el menú se pliega igual; solo no se recuerda.
let sinGuardar: boolean | undefined;

function leer(): boolean {
  if (sinGuardar !== undefined) return sinGuardar;
  try {
    return localStorage.getItem(CLAVE) === "si";
  } catch {
    return false;
  }
}

function escuchar(alCambiar: () => void) {
  window.addEventListener(CAMBIO, alCambiar);
  window.addEventListener("storage", alCambiar);
  return () => {
    window.removeEventListener(CAMBIO, alCambiar);
    window.removeEventListener("storage", alCambiar);
  };
}

/** Si el menú de computadora está plegado a íconos. Se recuerda en este navegador. */
export function usePlegado(): [boolean, (plegado: boolean) => void] {
  const plegado = useSyncExternalStore(escuchar, leer, () => false);
  return [plegado, (nuevo) => {
    try {
      localStorage.setItem(CLAVE, nuevo ? "si" : "no");
      sinGuardar = undefined;
    } catch {
      sinGuardar = nuevo;
    }
    window.dispatchEvent(new Event(CAMBIO));
  }];
}
