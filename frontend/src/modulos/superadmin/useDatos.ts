"use client";

import { useCallback, useEffect, useState } from "react";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";

/** Lee datos de la API al abrir la pantalla. `recargar` los vuelve a pedir sin vaciar lo que se ve. */
export function useDatos<T>(ruta: string) {
  const [datos, setDatos] = useState<T>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vez, setVez] = useState(0);
  const recargar = useCallback(() => setVez((n) => n + 1), []);

  useEffect(() => {
    let vigente = true;
    pedir<T>(ruta)
      .then((d) => { if (vigente) { setDatos(d); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [ruta, vez]);

  return { datos, falla, recargar };
}
