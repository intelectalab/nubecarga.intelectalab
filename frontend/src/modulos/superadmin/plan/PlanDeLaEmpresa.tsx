"use client";

import { useState } from "react";
import { Boton, Confirmacion, Dialogo, Etiqueta, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { dinero } from "@/lib/dinero";
import { fechaCompleta, fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import type { FichaCompleta } from "../empresas/tipos";
import { PanelDePlanDeEmpresa } from "./PanelDePlanDeEmpresa";
import { ESTADO_DEL_PLAN, precioDelPlan, vehiculosActivos, type PlanRegistrado } from "./tipos";

/** Plan contratado, en la ficha de la empresa, con todo lo que tuvo antes. */
export function PlanDeLaEmpresa({ empresa, alTerminar }: { empresa: FichaCompleta; alTerminar: (mensaje: string) => void }) {
  const [abierto, setAbierto] = useState(false);
  const [anulando, setAnulando] = useState<PlanRegistrado>();
  const actual = empresa.planes.find((p) => p.estado === "VIGENTE");
  const otros = empresa.planes.filter((p) => p !== actual);

  return (
    <Tarjeta className="p-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h3 className="font-bold text-azul">Plan contratado</h3>
        <Boton tono="linea" tamano="chico" onClick={() => setAbierto(true)}>{actual ? "Cambiar plan" : "Asignar plan"}</Boton>
      </div>
      {actual ? (
        <div className="mt-3">
          <p className="font-titulo text-lg font-extrabold">{actual.nombre}</p>
          <p>{precioDelPlan(actual)}, desde el {fechaCorta(actual.desde)}</p>
          {empresa.al_mes && actual.modalidad === "VEHICULO_MES" && <p className="mt-1">Con {vehiculosActivos(empresa.vehiculos)} hoy, corresponden <b>{dinero(empresa.al_mes)}</b> al mes.</p>}
          {actual.nota && <p className="mt-1 wrap-anywhere text-gris">{actual.nota}</p>}
        </div>
      ) : <p className="mt-3 text-gris">Hoy no tiene un plan.</p>}
      {otros.length > 0 && (
        <ul className="mt-4 divide-y divide-linea border-t border-linea">
          {otros.map((p) => (
            <li key={p.id} className="flex flex-wrap items-start justify-between gap-3 py-3 last:pb-0">
              <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1 font-medium">{p.nombre} <Etiqueta tono={ESTADO_DEL_PLAN[p.estado].tono}>{ESTADO_DEL_PLAN[p.estado].nombre}</Etiqueta></p>
                <p>{precioDelPlan(p)}, {p.hasta ? `del ${fechaCorta(p.desde)} al ${fechaCorta(p.hasta)}` : `desde el ${fechaCorta(p.desde)}`}</p>
                {p.nota && <p className="wrap-anywhere text-gris">{p.nota}</p>}
                <p className="text-sm text-gris">{p.persona}, {fechaCompleta(p.fecha)}</p>
              </div>
              {p.estado === "PROGRAMADO" && <Boton tono="linea" tamano="chico" onClick={() => setAnulando(p)}>Anular cambio</Boton>}
            </li>
          ))}
        </ul>
      )}
      {abierto && <PanelDePlanDeEmpresa empresa={empresa} alCerrar={() => setAbierto(false)} alTerminar={(m) => { setAbierto(false); alTerminar(m); }} />}
      {anulando && <Anular empresa={empresa} plan={anulando} alCerrar={() => setAnulando(undefined)} alTerminar={(m) => { setAnulando(undefined); alTerminar(m); }} />}
    </Tarjeta>
  );
}

function Anular({ empresa, plan, alCerrar, alTerminar }: { empresa: FichaCompleta; plan: PlanRegistrado; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/superadmin/empresas/${empresa.id}/planes/${plan.id}`, { metodo: "DELETE" });
      alTerminar("Se anuló el cambio de plan programado.");
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Anular cambio de plan" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Anular cambio" enCurso="Anulando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿Anular el plan {plan.nombre} previsto desde el {fechaCorta(plan.desde)}?</p>
        <p>{empresa.razon_social} seguirá con lo que tiene hoy. El cambio anulado queda en el historial.</p>
      </Confirmacion>
    </Dialogo>
  );
}
