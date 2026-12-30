"use client";

import { useEffect, useState } from "react";
import { comoErrorDeApi, pedirLista, type ErrorDeApi, type Meta } from "./api";

export type Orden = { clave: string; direccion: "asc" | "desc" };

/** Al pulsar una columna: de menor a mayor, al revés y de vuelta al orden original de la lista. */
export function siguienteOrden(clave: string, actual: Orden, original: Orden): Orden {
  if (actual.clave !== clave) return { clave, direccion: "asc" };
  if (actual.direccion === "asc") return { clave, direccion: "desc" };
  // La columna que ya viene ordenada al revés solo alterna.
  return original.clave === clave && original.direccion === "desc" ? { clave, direccion: "asc" } : original;
}

type Guardado<F> = { filtros: F; orden: Orden; porPagina: number };
type Resultado<T> = { pedido: string; filas?: T[]; meta?: Meta; error?: ErrorDeApi };

function recordado<F>(memoria: string, inicial: Guardado<F>): Guardado<F> {
  try {
    const guardado = JSON.parse(localStorage.getItem(memoria) ?? "{}");
    return { ...inicial, ...guardado, filtros: { ...inicial.filtros, ...guardado.filtros } };
  } catch {
    return inicial;
  }
}

/**
 * Lista resuelta en el servidor: busca, filtra, ordena y pagina sobre toda la tabla.
 * Recuerda el último filtro en este navegador; lo escrito en el buscador no se guarda.
 */
export function useLista<T, F extends Record<string, string>>({ ruta, memoria, filtrosIniciales, ordenInicial }: {
  ruta: string;
  memoria: string;
  filtrosIniciales: F;
  ordenInicial: Orden;
}) {
  const [estado, setEstado] = useState(() => recordado(memoria, { filtros: filtrosIniciales, orden: ordenInicial, porPagina: 20 }));
  const [buscar, setBuscar] = useState("");
  const [pagina, setPagina] = useState(1);
  const [vuelta, setVuelta] = useState(0);
  const [resultado, setResultado] = useState<Resultado<T>>();

  const criterios = new URLSearchParams();
  for (const [clave, valor] of Object.entries({ buscar, ...estado.filtros })) if (valor) criterios.set(clave, valor);
  criterios.set("orden", estado.orden.clave);
  criterios.set("direccion", estado.orden.direccion);
  const consulta = criterios.toString();
  const direccion = `${ruta}?${consulta}&por_pagina=${estado.porPagina}&pagina=${pagina}`;
  const pedido = `${vuelta} ${direccion}`;

  useEffect(() => {
    let vigente = true;
    pedirLista<T>(direccion)
      .then(({ data, meta }) => {
        if (!vigente) return;
        if (data.length === 0 && meta.pagina > meta.paginas) setPagina(meta.paginas);
        else setResultado({ pedido, filas: data, meta });
      })
      .catch((causa) => { if (vigente) setResultado({ pedido, error: comoErrorDeApi(causa) }); });
    return () => { vigente = false; };
  }, [direccion, pedido]);

  function cambiar(cambio: Partial<Guardado<F>>) {
    const nuevo = { ...estado, ...cambio };
    setEstado(nuevo);
    setPagina(1);
    try {
      localStorage.setItem(memoria, JSON.stringify(nuevo));
    } catch {
      // Sin espacio o en modo privado: la lista funciona igual, solo no recuerda.
    }
  }

  return {
    filas: resultado?.filas,
    meta: resultado?.meta,
    error: resultado?.error,
    cargando: resultado?.pedido !== pedido,
    filtros: estado.filtros,
    orden: estado.orden,
    ordenOriginal: ordenInicial,
    porPagina: estado.porPagina,
    buscar,
    consulta,
    hayFiltros: buscar !== "" || Object.values(estado.filtros).some(Boolean),
    filtrar: (filtros: Partial<F>) => cambiar({ filtros: { ...estado.filtros, ...filtros } }),
    ordenar: (orden: Orden) => cambiar({ orden }),
    cambiarPorPagina: (porPagina: number) => cambiar({ porPagina }),
    escribir: (texto: string) => { setBuscar(texto); setPagina(1); },
    limpiar: () => { setBuscar(""); cambiar({ filtros: filtrosIniciales }); },
    irA: setPagina,
    recargar: () => setVuelta((v) => v + 1),
  };
}
