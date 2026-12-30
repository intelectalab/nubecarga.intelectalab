"use client";

import { useEffect, useState } from "react";
import { comoErrorDeApi, pedir, SESION_TERMINADA, type ErrorDeApi } from "@/lib/api";

/** Lee la sesión al abrir el panel y la cierra al salir. Si se termina, vuelve al ingreso. */
export function useSesionDelMarco<S>(direccion: string, irAlIngreso: () => void) {
  const [sesion, setSesion] = useState<S>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [saliendo, setSaliendo] = useState(false);

  useEffect(() => {
    let vigente = true;
    window.addEventListener(SESION_TERMINADA, irAlIngreso);
    pedir<S>(direccion)
      .then((datos) => { if (vigente) setSesion(datos); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => {
      vigente = false;
      window.removeEventListener(SESION_TERMINADA, irAlIngreso);
    };
  }, [direccion, irAlIngreso]);

  async function alSalir() {
    setSaliendo(true);
    setFalla(undefined);
    try {
      await pedir(direccion, { metodo: "DELETE" });
      irAlIngreso();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setSaliendo(false);
    }
  }

  return { sesion, falla, saliendo, alSalir };
}
