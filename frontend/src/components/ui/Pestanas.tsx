"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

export type Pestana = { ruta: string; nombre: string };

/** Partes de un mismo módulo. Cada una tiene su dirección: sirven «Atrás», recargar y los enlaces guardados. */
export function Pestanas({ descripcion, pestanas }: { descripcion: string; pestanas: Pestana[] }) {
  const ruta = usePathname();
  return (
    <nav aria-label={descripcion} className="mb-5 overflow-x-auto border-b border-linea">
      <ul className="flex w-max gap-1">
        {pestanas.map((p) => (
          <li key={p.ruta}>
            <Link
              href={p.ruta}
              aria-current={p.ruta === ruta ? "page" : undefined}
              className={`flex min-h-11 items-center border-b-3 px-3 text-sm font-medium whitespace-nowrap -outline-offset-3! sm:px-4 sm:text-base ${p.ruta === ruta ? "border-azul text-azul" : "border-transparent text-gris hover:border-azul-borde hover:text-azul"}`}
            >
              {p.nombre}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
