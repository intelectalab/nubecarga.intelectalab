"use client";

import { useSesion } from "@/components/marco/sesion";
import { Aviso, Tarjeta } from "@/components/ui";

/** Llegada provisional tras el ingreso, hasta tener el tablero (doc 21). */
export function SesionActual() {
  const { usuario, empresa } = useSesion();
  const datos = [
    ["Empresa", empresa.nombre],
    ["RUC", empresa.ruc],
    ["Correo", usuario.correo],
    ["Rol", usuario.rol.nombre],
    ["Sucursales", usuario.todas_las_sucursales ? "Todas" : usuario.sucursales.join(", ") || "Ninguna asignada"],
  ];

  return (
    <div className="max-w-3xl">
      <h2 className="text-2xl font-extrabold tracking-tight text-azul">Hola, {usuario.nombre}</h2>
      <Aviso className="mt-5">Ya ingresó. El tablero y los módulos aparecerán aquí conforme se construyan.</Aviso>
      <Tarjeta className="mt-6">
        <dl className="divide-y divide-linea">
          {datos.map(([nombre, valor]) => (
            <div key={nombre} className="grid gap-x-4 px-5 py-3 sm:grid-cols-[9rem_1fr]">
              <dt className="text-sm text-gris">{nombre}</dt>
              <dd className="font-medium wrap-break-word">{valor}</dd>
            </div>
          ))}
        </dl>
      </Tarjeta>
    </div>
  );
}
