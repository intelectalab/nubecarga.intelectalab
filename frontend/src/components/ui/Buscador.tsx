"use client";

import { Search } from "lucide-react";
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
    <div className={`relative ${className}`}>
      <Search aria-hidden size={16} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-gris" />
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
        className="h-10 w-full rounded border border-control bg-superficie pr-3 pl-9 text-sm text-tinta placeholder:text-gris focus:border-azul"
      />
    </div>
  );
}
