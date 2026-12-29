"use client";

import { useEffect, useRef, useState } from "react";

/** Espera a que la persona deje de escribir antes de buscar. */
export function Buscador({ etiqueta, valor, alBuscar, className = "" }: {
  etiqueta: string;
  valor: string;
  alBuscar: (texto: string) => void;
  className?: string;
}) {
  const [texto, setTexto] = useState(valor);
  const [anterior, setAnterior] = useState(valor);
  const espera = useRef<ReturnType<typeof setTimeout>>(undefined);
  useEffect(() => () => clearTimeout(espera.current), []);

  // «Limpiar filtros» vacía el buscador desde afuera.
  if (valor !== anterior) {
    setAnterior(valor);
    if (valor !== texto.trim()) setTexto(valor);
  }

  return (
    <input
      type="search"
      aria-label={etiqueta}
      placeholder={etiqueta}
      maxLength={100}
      value={texto}
      onChange={(e) => {
        const nuevo = e.target.value;
        setTexto(nuevo);
        clearTimeout(espera.current);
        espera.current = setTimeout(() => alBuscar(nuevo.trim()), 300);
      }}
      className={`h-10 rounded border border-control bg-superficie px-3 text-sm text-tinta placeholder:text-gris focus:border-azul ${className}`}
    />
  );
}
