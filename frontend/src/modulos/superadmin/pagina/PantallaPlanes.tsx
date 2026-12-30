"use client";

import { Check, X } from "lucide-react";
import { useState } from "react";
import { Boton, Etiqueta, Tarjeta } from "@/components/ui";
import { avisar } from "@/lib/avisos";
import { dinero } from "@/lib/dinero";
import { fechaCompleta } from "@/lib/fechas";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { useDatos } from "../useDatos";
import { PanelDePlan } from "./PanelDePlan";
import type { Plan, VersionDePlan } from "./tipos";

const importe = (p: VersionDePlan) => (p.precio ? `${dinero(p.precio)} ${p.modalidad === "MES" ? "al mes" : "por vehículo activo al mes"}` : "Sin precio");

export function PantallaPlanes() {
  const { datos: planes, falla, recargar } = useDatos<Plan[]>("/superadmin/planes");
  const [editando, setEditando] = useState<Plan>();

  if (!planes) return <EstadoDeCarga falla={falla} alReintentar={recargar} />;
  return (
    <>
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-[75ch] text-gris">Lo que cambie aquí se publica en la página en uno o dos minutos. Cada cambio guarda la versión anterior.</p>
        <a href="/#planes" target="_blank" className="font-medium text-azul underline underline-offset-4">Ver en la página</a>
      </div>
      <div className="grid gap-5 xl:grid-cols-3">
        {planes.map((p) => (
          <Tarjeta key={p.codigo} className="flex flex-col p-5">
            <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="text-lg font-extrabold text-azul">{p.nombre}</h2>{p.etiqueta && <Etiqueta tono="info">{p.etiqueta}</Etiqueta>}</div>
            <p className="mt-1 text-gris">{p.para}</p>
            <p className="mt-4 font-titulo font-bold">{importe(p)}</p>
            <p className="mt-1.5">{p.precio_visible ? <Etiqueta tono="ok">El precio se ve en la página</Etiqueta> : <Etiqueta>Oculto: la página dice «Precio según su flota»</Etiqueta>}</p>
            {p.nota && <p className="mt-3 text-sm text-gris">{p.nota}</p>}
            <ul className="mt-3 mb-5 grid flex-1 content-start gap-2 text-[15px]">
              {p.incluye.map((i, n) => <li key={n} className="flex gap-2"><Check aria-hidden size={17} className="mt-0.5 shrink-0 text-ok" />{i}</li>)}
              {p.no_incluye && <li className="flex gap-2 text-gris"><X aria-hidden size={17} className="mt-0.5 shrink-0" />{p.no_incluye}</li>}
            </ul>
            <Boton tono="linea" aria-label={`Cambiar el plan ${p.nombre}`} onClick={() => setEditando(p)}>Cambiar plan</Boton>
            <p className="mt-3 text-sm text-gris">{p.persona ? `Versión ${p.version}, de ${p.persona}, ${fechaCompleta(p.fecha)}` : "Versión inicial"}</p>
            {p.anteriores.length > 0 && (
              <details className="mt-2 text-sm">
                <summary className="cursor-pointer font-medium text-azul">Versiones anteriores ({p.anteriores.length})</summary>
                <ul className="mt-2 grid gap-3">
                  {p.anteriores.map((v) => (
                    <li key={v.version} className="border-t border-linea pt-2">
                      <b>Versión {v.version}: {v.nombre}</b>
                      <span className="block text-gris">{importe(v)}{v.precio && !v.precio_visible && " (oculto)"}</span>
                      <span className="block text-gris">{v.incluye.join(" · ")}</span>
                    </li>
                  ))}
                </ul>
              </details>
            )}
          </Tarjeta>
        ))}
      </div>
      {editando && <PanelDePlan plan={editando} alCerrar={() => setEditando(undefined)} alTerminar={(nombre) => { setEditando(undefined); avisar(`Se publicó el cambio en el plan ${nombre}.`); recargar(); }} />}
    </>
  );
}
