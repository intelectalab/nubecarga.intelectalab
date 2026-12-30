"use client";

import { useEffect, useState } from "react";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "./api";

export type Ubigeo = { codigo: string; departamento: string; provincia: string; distrito: string };

let pedido: Promise<Ubigeo[]> | undefined;

/** Los distritos del INEI. Casi no cambian: se piden una sola vez mientras la página está abierta. */
export function useUbigeos() {
  const [ubigeos, setUbigeos] = useState<Ubigeo[]>();
  const [error, setError] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedido ??= pedir<Ubigeo[]>("/ubigeos");
    pedido
      .then((u) => { if (vigente) { setUbigeos(u); setError(undefined); } })
      .catch((causa) => { pedido = undefined; if (vigente) setError(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  return { ubigeos, error, reintentar: () => setVuelta((v) => v + 1) };
}

/** Departamentos, provincias o distritos: `largo` es cuántas cifras del código los identifican (2, 4 o 6). */
export function lugares(ubigeos: Ubigeo[] | undefined, largo: 2 | 4 | 6, dentroDe = ""): { codigo: string; nombre: string }[] {
  const campo = ({ 2: "departamento", 4: "provincia", 6: "distrito" } as const)[largo];
  const unicos = new Map<string, string>();
  for (const u of ubigeos ?? []) if (u.codigo.startsWith(dentroDe)) unicos.set(u.codigo.slice(0, largo), u[campo]);
  return [...unicos].map(([codigo, nombre]) => ({ codigo, nombre })).sort((a, b) => a.nombre.localeCompare(b.nombre, "es"));
}
