"use client";

import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Etiqueta, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "../AvisoDeError";
import { VentanaDeSegundoFactor, type Tramite } from "./VentanaDeSegundoFactor";

type Estado = { activo: boolean; desde: string | null; respaldos: number };

export function PantallaMiCuenta() {
  const { usuario, empresa } = useSesion();
  const [estado, setEstado] = useState<Estado>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [tramite, setTramite] = useState<Tramite>();
  const [hecho, setHecho] = useState<string>();
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedir<Estado>("/mi-cuenta/segundo-factor")
      .then((e) => { if (vigente) { setEstado(e); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  function abrir(cual: Tramite) {
    setHecho(undefined);
    setTramite(cual);
  }

  return (
    <div className="grid max-w-3xl gap-5">
      <Tarjeta className="px-5 py-4">
        <h2 className="text-lg font-bold wrap-break-word">{usuario.nombre}</h2>
        <p className="mt-1 text-gris wrap-break-word">{usuario.correo}</p>
        <p className="text-gris">{usuario.rol.nombre} en {empresa.nombre}</p>
      </Tarjeta>

      <Tarjeta className="px-5 py-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 className="text-lg font-bold">Segundo factor</h2>
          {estado && <Etiqueta tono={estado.activo ? "ok" : "neutro"}>{estado.activo ? "Activo" : "Sin activar"}</Etiqueta>}
        </div>
        <p className="mt-2 leading-relaxed text-gris">
          Además de su contraseña, pide un código que cambia cada 30 segundos en su celular. Así, quien descubra su contraseña no podrá entrar.
        </p>
        {hecho && <Aviso tono="ok" className="mt-4">{hecho}</Aviso>}
        {falla && (
          <div className="mt-4">
            <AvisoDeError error={falla} />
            <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>
          </div>
        )}
        {!estado && !falla && <p role="status" className="mt-4 text-gris">Cargando…</p>}
        {estado?.activo && (
          <>
            {estado.desde && <p className="mt-3 text-sm text-gris">Activo desde: {fechaCompleta(estado.desde)}</p>}
            <Aviso tono={estado.respaldos <= 2 ? "alerta" : "info"} className="mt-4">
              {estado.respaldos === 0 && "No le quedan códigos de respaldo. Cree nuevos para no quedarse fuera si pierde el celular."}
              {estado.respaldos === 1 && "Le queda 1 código de respaldo. Cree nuevos antes de usarlo."}
              {estado.respaldos > 1 && `Le quedan ${estado.respaldos} códigos de respaldo para entrar sin su celular.`}
            </Aviso>
            <div className="mt-4 flex flex-wrap gap-2">
              <Boton tono="linea" tamano="chico" onClick={() => abrir("respaldos")}>Crear códigos nuevos</Boton>
              <Boton tono="linea" tamano="chico" onClick={() => abrir("desactivar")}>Desactivar</Boton>
            </div>
          </>
        )}
        {estado && !estado.activo && <Boton className="mt-4" onClick={() => abrir("activar")}>Activar segundo factor</Boton>}
      </Tarjeta>

      {tramite && (
        <VentanaDeSegundoFactor
          tramite={tramite}
          alCerrar={() => { setTramite(undefined); setVuelta((v) => v + 1); }}
          alTerminar={(mensaje) => { setTramite(undefined); setHecho(mensaje); setVuelta((v) => v + 1); }}
        />
      )}
    </div>
  );
}
