import { Check } from "lucide-react";
import { Etiqueta } from "./Etiqueta";
import { Tarjeta } from "./Tarjeta";

export type Proxima = { nombre: string; idea: string; tendra: string[]; cuando: string };

/** Lo que habrá en una sección que todavía no está hecha. */
export function PantallaProxima({ seccion }: { seccion: Proxima }) {
  return (
    <Tarjeta className="max-w-3xl p-5 sm:p-7">
      <Etiqueta tono="info">Próximamente</Etiqueta>
      <h2 className="mt-3 max-w-[50ch] text-xl leading-snug font-extrabold text-azul">{seccion.idea}</h2>
      <h3 className="mt-6 font-bold">Qué va a tener</h3>
      <ul className="mt-3 grid gap-2.5">{seccion.tendra.map((t) => <li key={t} className="flex gap-2.5"><Check aria-hidden size={18} className="mt-0.5 shrink-0 text-gris" />{t}</li>)}</ul>
      <h3 className="mt-6 font-bold">Cuándo</h3>
      <p className="mt-1 text-gris">{seccion.cuando}</p>
    </Tarjeta>
  );
}
