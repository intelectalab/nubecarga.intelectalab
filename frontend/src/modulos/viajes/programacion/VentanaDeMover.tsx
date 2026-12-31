"use client";

import { useEffect, useState } from "react";
import { Aviso, Campo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta, hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles } from "../../tarifario/conceptos";
import { useVentana, Ventana, type DeVentana } from "../seguimiento/Ventana";
import { aLocal } from "../tipos";
import type { RevisionDeCambio, Tablero, ViajeDelTablero } from "./tipos";

/** A dónde se soltó. Sin destino, se eligen a mano. */
export type Destino = { unidad: string; dia: string };

/** Nada se guarda al soltar: aquí se ve cómo quedaría y se confirma. */
export function VentanaDeMover({ v, destino, tablero, alCerrar, alTerminar }: DeVentana & { v: ViajeDelTablero; destino?: Destino; tablero: Tablero }) {
  const unidades = tablero.unidades.filter((u) => u.activa);
  const f = useVentana(() => {
    const salida = aLocal(v.salida);
    return {
      salida: destino ? `${destino.dia}T${salida.slice(11)}` : salida, vehiculo_id: destino?.unidad ?? v.vehiculo_id ?? "", conductor_id: v.conductor_id ?? "",
      // Un camión no jala la carreta de un tracto.
      remolque_id: destino && destino.unidad !== v.vehiculo_id && unidades.find((u) => u.id === destino.unidad)?.tipo === "CAMION" ? "" : v.remolque_id ?? "",
    };
  });
  const { datos } = f;
  const [respuesta, setRespuesta] = useState<{ pedido: string; r?: RevisionDeCambio; error?: ErrorDeApi }>();
  const [vuelta, setVuelta] = useState(0);
  const envio = { ...datos, remolque_id: datos.remolque_id || null };
  const pedido = datos.salida && datos.vehiculo_id && datos.conductor_id ? JSON.stringify(envio) : "";

  // Las mismas reglas con que se guarda, en el servidor.
  useEffect(() => {
    if (!pedido) return;
    let vigente = true;
    const espera = setTimeout(() => {
      pedir<RevisionDeCambio>(`/viajes/${v.id}/programacion/revision`, { metodo: "POST", datos: JSON.parse(pedido) })
        .then((r) => { if (vigente) setRespuesta({ pedido, r }); })
        .catch((causa) => { if (vigente) setRespuesta({ pedido, error: comoErrorDeApi(causa) }); });
    }, 200);
    return () => { vigente = false; clearTimeout(espera); };
  }, [pedido, v.id, vuelta]);

  const r = respuesta?.r;
  const alDia = respuesta?.pedido === pedido && r;
  const error = respuesta?.pedido === pedido ? respuesta.error : undefined;
  const impide = [...(r?.impedimentos ?? []).map((i) => i.mensaje), ...(r?.falta ? [r.falta.mensaje] : [])];
  const vehiculo = unidades.find((u) => u.id === datos.vehiculo_id);
  const opcion = (de: "vehiculo_id" | "remolque_id" | "conductor_id", id: string, nombre: string) => {
    const motivo = r?.no_disponibles[de][id];
    return <option key={id} value={id} disabled={Boolean(motivo)}>{motivo ? `${nombre}. No disponible: ${motivo}` : nombre}</option>;
  };

  const enviar = () => {
    if (pedido && (!alDia || impide.length > 0)) return;
    void f.enviar({
      ruta: `/viajes/${v.id}/programacion`, metodo: "PUT", envio: { ...envio, subtotal_centimos: r?.subtotal ?? null }, propios: { fecha_programada: "salida" },
      faltan: { salida: !datos.salida && "Elija cuándo sale.", vehiculo_id: !datos.vehiculo_id && "Elija la unidad.", conductor_id: !datos.conductor_id && "Elija el conductor." },
      alTerminar: () => alTerminar(`Se movió la orden ${v.numero}.`),
    }).then(() => setVuelta((n) => n + 1)); // Si no se pudo, lo revisado ya no sirve.
  };

  return (
    <Ventana titulo={`Mover orden ${v.numero}`} accion="Mover orden" enCurso="Moviendo…" bloqueada={Boolean(pedido) && (!alDia || impide.length > 0)} alEnviar={enviar} alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}>
      <p><strong>{v.cliente}</strong><span className="block text-gris">{v.ruta}</span></p>
      <Campo autoFocus type="datetime-local" etiqueta="Sale" min={`${hoy()}T00:00`} {...f.campo("salida")} ayuda={alDia ? `Dura lo mismo que antes. Termina el ${fechaCompleta(r.fin)}` : "Dura lo mismo que antes."} />
      <Selector etiqueta="Tracto o camión" {...f.campo("vehiculo_id")}>
        <option value="">Elija la unidad</option>
        {unidades.map((u) => opcion("vehiculo_id", u.id, `${u.placa} (${u.configuracion})`))}
      </Selector>
      <Selector etiqueta={vehiculo?.tipo === "CAMION" ? "Remolque (opcional)" : "Carreta"} {...f.campo("remolque_id")}>
        <option value="">{vehiculo?.tipo === "CAMION" ? "Sin remolque" : "Sin asignar"}</option>
        {tablero.remolques.map((x) => opcion("remolque_id", x.id, `${x.placa} (${x.configuracion})`))}
      </Selector>
      <Selector etiqueta="Conductor" {...f.campo("conductor_id")}>
        <option value="">Elija el conductor</option>
        {tablero.conductores.map((c) => opcion("conductor_id", c.id, `${c.nombre} (${c.licencia ?? "sin licencia"})`))}
      </Selector>
      <div className="grid gap-3" aria-live="polite" aria-busy={Boolean(pedido) && !alDia && !error}>
        {error ? <AvisoDeError error={error} /> : pedido && !alDia ? <p className="text-sm text-gris">Revisando…</p> : r && (
          <>
            {impide.length > 0 && <Aviso tono="critico" titulo="Así no se puede mover"><ul className="grid list-disc gap-1 pl-4">{impide.map((m) => <li key={m}>{m}</li>)}</ul></Aviso>}
            {r.avisos.length > 0 && <Aviso tono="alerta" titulo="Se puede mover, pero revise esto"><ul className="grid list-disc gap-1 pl-4">{r.avisos.map((a) => <li key={a}>{a}</li>)}</ul></Aviso>}
            {r.subtotal !== null && r.subtotal_actual !== null && r.subtotal !== r.subtotal_actual && <Aviso tono="alerta" titulo="El flete cambia">Era {soles(r.subtotal_actual)} y quedaría en {soles(r.subtotal)}, sin IGV.</Aviso>}
          </>
        )}
      </div>
    </Ventana>
  );
}
