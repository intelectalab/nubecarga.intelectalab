"use client";

import Image from "next/image";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Aviso, Boton, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "./AvisoDeError";

type Sesion = {
  usuario: { nombre: string; correo: string; rol: { codigo: string; nombre: string }; todas_las_sucursales: boolean; sucursales: string[] };
  empresa: { nombre: string; ruc: string };
};

/** Llegada provisional tras el ingreso, hasta tener el tablero (doc 21). La API es la que protege los datos. */
export function SesionActual() {
  const router = useRouter();
  const [sesion, setSesion] = useState<Sesion>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [saliendo, setSaliendo] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<Sesion>("/sesiones/actual")
      .then((datos) => { if (vigente) setSesion(datos); })
      .catch((causa) => {
        if (!vigente) return;
        const error = comoErrorDeApi(causa);
        if (error.codigo === "SESION_REQUERIDA") router.replace("/ingresar");
        else setFalla(error);
      });
    return () => { vigente = false; };
  }, [router]);

  async function salir() {
    setSaliendo(true);
    setFalla(undefined);
    try {
      await pedir("/sesiones/actual", { metodo: "DELETE" });
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.codigo !== "SESION_REQUERIDA") {
        setFalla(error);
        setSaliendo(false);
        return;
      }
    }
    router.replace("/ingresar");
  }

  const datos = sesion && [
    ["Empresa", sesion.empresa.nombre],
    ["RUC", sesion.empresa.ruc],
    ["Correo", sesion.usuario.correo],
    ["Rol", sesion.usuario.rol.nombre],
    ["Sucursales", sesion.usuario.todas_las_sucursales ? "Todas" : sesion.usuario.sucursales.join(", ") || "Ninguna asignada"],
  ];

  return (
    <>
      <header className="border-b border-linea bg-superficie">
        <div className="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-3">
          <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="h-auto w-32" priority />
          {sesion && <Boton tono="linea" onClick={salir} cargando={saliendo && "Cerrando…"}>Cerrar sesión</Boton>}
        </div>
      </header>
      <main className="mx-auto max-w-3xl px-5 py-10">
        {falla && <AvisoDeError error={falla} />}
        {!sesion && !falla && <p role="status" className="text-gris">Cargando su sesión…</p>}
        {sesion && datos && (
          <>
            <h1 className="text-2xl font-extrabold tracking-tight text-azul">Hola, {sesion.usuario.nombre}</h1>
            <Aviso className="mt-5">Ya ingresó. El tablero y los módulos aparecerán aquí conforme se construyan.</Aviso>
            <Tarjeta className="mt-6">
              <dl className="divide-y divide-linea">
                {datos.map(([nombre, valor]) => (
                  <div key={nombre} className="grid gap-x-4 px-5 py-3 sm:grid-cols-[9rem_1fr]">
                    <dt className="text-sm text-gris">{nombre}</dt>
                    <dd className="font-medium break-words">{valor}</dd>
                  </div>
                ))}
              </dl>
            </Tarjeta>
          </>
        )}
      </main>
    </>
  );
}
