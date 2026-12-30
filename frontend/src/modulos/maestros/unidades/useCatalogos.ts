"use client";

import { useEffect, useState } from "react";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import type { Catalogos } from "./tipos";

/** Configuraciones y carrocerías que se pueden elegir. */
export function useCatalogos() {
  const [catalogos, setCatalogos] = useState<Catalogos>();
  const [error, setError] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedir<Catalogos>("/unidades/catalogos")
      .then((c) => { if (vigente) { setCatalogos(c); setError(undefined); } })
      .catch((causa) => { if (vigente) setError(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  return { catalogos, error, reintentar: () => setVuelta((v) => v + 1) };
}
