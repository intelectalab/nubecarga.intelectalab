"use client";

import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Etiqueta, Indicador, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { haceCuanto } from "@/lib/fechas";
import { AvisoDeError } from "../AvisoDeError";
import { ListaUsuarios } from "./ListaUsuarios";
import { MatrizDePermisos } from "./MatrizDePermisos";
import type { Opciones, Resumen } from "./tipos";

export function PantallaUsuarios() {
  const { puede } = useSesion();
  if (!puede("GESTIONAR_USUARIOS")) {
    return <Aviso tono="alerta" titulo="No tiene permiso para gestionar usuarios">Pídalo al administrador de su empresa.</Aviso>;
  }
  return <Contenido />;
}

function Contenido() {
  const [resumen, setResumen] = useState<Resumen>();
  const [opciones, setOpciones] = useState<Opciones>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const alCambiar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    Promise.all([pedir<Resumen>("/usuarios/resumen"), pedir<Opciones>("/usuarios/opciones")])
      .then(([r, o]) => {
        if (!vigente) return;
        setResumen(r);
        setOpciones(o);
        setFalla(undefined);
      })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  return (
    <div className="grid gap-5">
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          <Boton tono="linea" tamano="chico" onClick={alCambiar}>Volver a intentar</Boton>
        </div>
      )}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Usuarios activos" valor={resumen?.activos ?? "…"} detalle={resumen ? `en ${resumen.roles} ${resumen.roles === 1 ? "rol" : "roles"}` : ""} />
        <Indicador titulo="Administradores" valor={resumen?.administradores ?? "…"} detalle="acceso total" tono="alerta" />
        <Indicador titulo="Último acceso" valor={resumen ? (resumen.ultimo_acceso ? haceCuanto(resumen.ultimo_acceso.fecha) : "Ninguno") : "…"} detalle={resumen?.ultimo_acceso?.nombre ?? ""} />
        <Indicador titulo="Accesos fallidos" valor={resumen?.fallidos_24h ?? "…"} detalle="últimas 24 horas" tono={resumen?.fallidos_24h ? "critico" : "ok"} />
      </dl>

      <ListaUsuarios opciones={opciones} alCambiar={alCambiar} />
      <MatrizDePermisos alCambiar={alCambiar} />

      <div className="grid items-start gap-5 xl:grid-cols-[1.45fr_1fr]">
        <Tarjeta>
          <h2 className="border-b border-linea px-4 py-3 font-bold">Revocación de accesos</h2>
          <dl className="divide-y divide-linea px-4 text-sm">
            <div className="flex items-start justify-between gap-4 py-3">
              <dt>
                <span className="font-semibold">Sesiones web abiertas</span>
                <span className="block text-gris">Para cerrar las de una persona, ábrala desde la lista.</span>
              </dt>
              <dd className="font-titulo text-lg font-extrabold tabular-nums">{resumen?.sesiones_abiertas ?? "…"}</dd>
            </div>
            {[
              ["Equipos de conductores", "Podrá revocar el acceso de un equipo cuando exista la app del conductor."],
              ["Portal de clientes", "Podrá suspender a un cliente cuando exista el portal."],
            ].map(([nombre, detalle]) => (
              <div key={nombre} className="flex items-start justify-between gap-4 py-3">
                <dt>
                  <span className="font-semibold">{nombre}</span>
                  <span className="block text-gris">{detalle}</span>
                </dt>
                <dd><Etiqueta>Aún no disponible</Etiqueta></dd>
              </div>
            ))}
          </dl>
        </Tarjeta>
        <Tarjeta>
          <h2 className="border-b border-linea px-4 py-3 font-bold">Reglas que el sistema impone</h2>
          <ul className="grid list-disc gap-2 py-3 pr-4 pl-8 text-sm leading-relaxed">
            <li>Los permisos van por rol, con excepciones por persona.</li>
            <li>Cada persona está limitada también a sus sucursales.</li>
            <li>Nadie puede darse, ni dar a otros, un permiso que no tiene.</li>
            <li>Un conductor que consulta una orden ajena recibe un error, no los datos de otro.</li>
          </ul>
        </Tarjeta>
      </div>
    </div>
  );
}
