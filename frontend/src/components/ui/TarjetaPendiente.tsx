import { Tarjeta } from "./Tarjeta";

/** Cifras de una ficha que dependen de módulos que aún no existen: el aviso se dice una sola vez. */
export function TarjetaPendiente({ titulo, cifras, cuando }: { titulo: string; cifras: string[]; cuando: string }) {
  return (
    <Tarjeta className="p-4">
      <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <h3 className="font-bold text-azul">{titulo}</h3>
        <p className="text-sm text-gris">Aún no disponible: {cuando}</p>
      </div>
      <dl className="mt-3 grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-x-6 gap-y-4">
        {cifras.map((nombre) => (
          <div key={nombre} className="flex min-w-0 flex-col justify-between">
            <dt className="text-sm text-gris">{nombre}</dt>
            <dd className="mt-0.5 font-titulo text-xl font-bold text-gris"><span aria-hidden>—</span><span className="sr-only">Aún no disponible</span></dd>
          </div>
        ))}
      </dl>
    </Tarjeta>
  );
}
