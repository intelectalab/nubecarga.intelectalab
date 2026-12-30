import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";

/** Inicio de una ficha: ícono, nombre, un dato para reconocerla, su estado y sus botones. */
export function EncabezadoDeFicha({ icono: Icono, nombre, detalle, estado, acciones }: { icono: LucideIcon; nombre: string; detalle: ReactNode; estado: ReactNode; acciones?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex min-w-0 flex-[1_1_16rem] items-start gap-3.5">
        <span aria-hidden className="grid size-12 shrink-0 place-items-center rounded-lg bg-azul-tinte text-azul"><Icono size={24} /></span>
        <div className="min-w-0">
          <h2 className="text-2xl font-extrabold tracking-tight wrap-anywhere text-azul">{nombre}</h2>
          <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1"><span className="tabular-nums">{detalle}</span>{estado}</p>
        </div>
      </div>
      {acciones && <div className="flex flex-wrap gap-2">{acciones}</div>}
    </div>
  );
}
