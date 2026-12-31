"use client";

import { Route } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Confirmacion, Dialogo, EncabezadoDeFicha, Etiqueta, Tarjeta, TarjetaDeDatos, TarjetaPendiente } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { VentanaDeDocumentos } from "@/modulos/guias/DocumentosDeLaCarga";
import { TarjetaDeGuia } from "@/modulos/guias/TarjetaDeGuia";
import { soles } from "../tarifario/conceptos";
import { Renglon } from "../tarifario/Resultado";
import { ConPermiso } from "./ConPermiso";
import { FormularioDeViaje } from "./FormularioDeViaje";
import { Historial } from "./seguimiento/Historial";
import { Incidencias, type AccionDeIncidencia } from "./seguimiento/Incidencias";
import { Recorrido } from "./seguimiento/Recorrido";
import type { Incidencia, Paso, Seguimiento } from "./seguimiento/tipos";
import { VentanaDeAnularIncidencia, VentanaDeCierre, VentanaDeEvidencia, VentanaDeIncidencia, VentanaDeRetorno } from "./seguimiento/VentanasDeIncidencia";
import { VentanaDeAnulacion, VentanaDeConductor, VentanaDePaso, VentanaDeTermino } from "./seguimiento/VentanasDelViaje";
import { VentanaDePago } from "./terceros/VentanaDePago";
import { ESTADOS, kilos, nombreDe, placasDe, RUTA, RUTA_SOLICITUDES, type FichaViaje, type Opciones, type Propuesta } from "./tipos";

type Abierta = { cual: "paso"; paso: Paso } | { cual: "conductor" | "termino" | "anulacion" | "incidencia" | "pago" | "documentos" } | { cual: AccionDeIncidencia; i: Incidencia };

/** Un borrador se sigue llenando. Una programada se corrige con «Editar» hasta que sale; desde ahí se registra lo que pasa. */
export function FichaDeViaje({ id, propuesta }: { id: string; /** Donde se soltó un borrador en la programación. */ propuesta?: Propuesta }) {
  return <ConPermiso><Contenido id={id} propuesta={propuesta} /></ConPermiso>;
}

function Contenido({ id, propuesta }: { id: string; propuesta?: Propuesta }) {
  const { puede } = useSesion();
  const router = useRouter();
  const [abierto, setAbierto] = useState<{ v: FichaViaje; s?: Seguimiento; opciones?: Opciones; vuelta: number }>();
  const [editando, setEditando] = useState(false);
  const [descartando, setDescartando] = useState(false);
  const [ventana, setVentana] = useState<Abierta>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const programa = puede("PROGRAMAR_VIAJES");

  useEffect(() => {
    let vigente = true;
    pedir<FichaViaje>(`/viajes/${encodeURIComponent(id)}`)
      .then(async (v) => {
        const [opciones, s] = await Promise.all([programa && v.se_edita ? pedir<Opciones>("/viajes/opciones") : undefined, v.numero !== null ? pedir<Seguimiento>(`/viajes/${v.id}/seguimiento`) : undefined]);
        return { v, s, opciones, vuelta };
      })
      .then((nuevo) => { if (vigente) { setAbierto(nuevo); setEditando(false); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta, programa]);

  // Next guarda la página oculta al salir: al volver se pide de nuevo, sin cambios a medio escribir.
  useEffect(() => () => { setAbierto(undefined); setEditando(false); setDescartando(false); setVentana(undefined); }, []);

  const v = abierto?.v;
  const borrador = v?.estado === "BORRADOR";
  const placas = v && placasDe(v);
  const s = abierto?.s;
  // Con la guía en espera o aceptada, la orden debe seguir diciendo lo mismo.
  const conGuia = v?.estado === "PROGRAMADO" && s?.guia.emitida?.vigente ? "Primero anule la guía de remisión." : undefined;
  const detenido = v?.estado === "INCIDENCIA";
  // El paso que sigue al último registrado.
  const siguiente = s?.puede.registrar_pasos ? s.pasos[s.pasos.findLastIndex((p) => p.hecho) + 1] : undefined;
  const deVentana = { alCerrar: () => setVentana(undefined), alTerminar: (mensaje: string) => { setVentana(undefined); avisar(mensaje); setVuelta((n) => n + 1); } };
  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={RUTA} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a órdenes de viaje</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((n) => n + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!v && !falla && <p role="status" className="text-gris">Cargando la orden…</p>}
      {v && (
        <>
          <EncabezadoDeFicha
            icono={Route}
            nombre={nombreDe(v)}
            detalle={`${v.cliente} · ${v.ruta}`}
            estado={<Etiqueta ajustar tono={ESTADOS[v.estado].tono}>{ESTADOS[v.estado].nombre}</Etiqueta>}
            acciones={programa && !editando && <>
              {borrador && <Boton tono="linea" tamano="chico" onClick={() => setDescartando(true)}>Descartar borrador</Boton>}
              {s?.puede.anular && <Boton tono="linea" tamano="chico" disabled={Boolean(conGuia)} title={conGuia} onClick={() => setVentana({ cual: "anulacion" })}>Anular</Boton>}
              {!borrador && abierto.opciones && <Boton tono="linea" tamano="chico" disabled={Boolean(conGuia)} title={conGuia} onClick={() => setEditando(true)}>Editar</Boton>}
              {s?.puede.salir && <Boton tamano="chico" onClick={() => setVentana({ cual: "paso", paso: s.pasos[0] })}>Registrar salida</Boton>}
              {s?.puede.cambiar_conductor && <Boton tono="linea" tamano="chico" onClick={() => setVentana({ cual: "conductor" })}>Cambiar conductor</Boton>}
              {s?.puede.registrar_incidencia && <Boton tono="linea" tamano="chico" onClick={() => setVentana({ cual: "incidencia" })}>Registrar incidencia</Boton>}
              {siguiente && !(detenido && siguiente.tipo === "DESCARGADO") && <Boton tamano="chico" onClick={() => setVentana({ cual: "paso", paso: siguiente })}>Registrar {siguiente.nombre.toLowerCase()}</Boton>}
            </>}
          />
          {!editando && s?.anulacion && <Aviso titulo="Orden anulada">{s.anulacion.autor}, {fechaCompleta(s.anulacion.fecha)}<span className="block">Motivo: {s.anulacion.motivo}</span></Aviso>}
          {!editando && s && s.avisos.length > 0 && <Aviso tono="alerta" titulo="Por revisar"><ul className={s.avisos.length > 1 ? "list-disc pl-5" : ""}>{s.avisos.map((a) => <li key={a}>{a}</li>)}</ul></Aviso>}
          {abierto.opciones && (borrador || editando) ? (
            <FormularioDeViaje key={abierto.vuelta} opciones={abierto.opciones} guardado={v} propuesta={borrador ? propuesta : undefined} alCancelar={editando ? () => setEditando(false) : undefined} alGuardar={(nuevo, programo) => {
              avisar(!programo ? "Se guardó el borrador." : borrador ? `Se programó la orden ${nuevo.numero}.` : `Se guardaron los cambios de la orden ${nuevo.numero}.`);
              setVuelta((n) => n + 1);
            }} />
          ) : (
            <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
              <div className="grid grid-cols-1 gap-5">
                {s && !s.anulacion && <Recorrido s={s} gestiona={programa} detenido={detenido} alAbrir={(paso) => setVentana({ cual: "paso", paso })} />}
                {s && (s.incidencias.length > 0 || s.puede.registrar_incidencia) && <Incidencias lista={s.incidencias} gestiona={programa} alAbrir={(cual, i) => setVentana({ cual, i })} />}
                <TarjetaDeDatos grupos={[
                  { titulo: "Viaje", filas: [
                    ...(v.carga_propia ? [
                      ["Carga", "Propia, de la empresa"], ["Motivo del traslado", v.motivo ?? "Sin elegir"],
                      ...(v.proveedor_nombre ? [["Se compró a", <>{v.proveedor_nombre}<span className="block font-normal text-gris tabular-nums">{v.proveedor_tipo_documento} {v.proveedor_numero_documento}</span></>]] : []),
                    ] as [string, ReactNode][] : [["Cliente", v.cliente] as [string, ReactNode]]),
                    ["Ruta", `${v.ruta} (${v.km.toLocaleString("es-PE")} km)`],
                    ["Se recoge en", <>{v.origen_local && <span className="block">Local {v.origen_local}</span>}{v.origen_direccion ?? "Sin dirección"}<span className="block font-normal text-gris">{v.origen_distrito}</span></>],
                    ["Se entrega en", <>{v.destino_local && <span className="block">Local {v.destino_local}</span>}{v.destino_direccion ?? "Sin dirección"}<span className="block font-normal text-gris">{v.destino_distrito}</span></>],
                    ["Sale", v.salida ? fechaCompleta(v.salida) : "Sin fecha"],
                    ["Termina (estimado)", <>{v.fin ? fechaCompleta(v.fin) : "Sin fecha"}{programa && s?.puede.cambiar_termino && <button type="button" onClick={() => setVentana({ cual: "termino" })} className="ml-3 min-h-10 text-sm font-medium text-azul hover:underline" aria-label="Cambiar hora de término">Cambiar</button>}</>],
                    ["Regreso", v.vuelve_vacio ? "Vuelve vacío" : "No se incluye"],
                    ["Sucursal", v.sucursal ?? "Toda la empresa"],
                  ] },
                  v.es_de_tercero ? { titulo: "Transportista contratado", filas: [
                    ["Transportista", v.tercero ?? "Sin elegir"],
                    ["Contacto", v.tercero_contacto ?? "Sin contacto"],
                    ["Tipo de unidad", v.configuracion ?? "—"],
                    ["Carga útil según la norma", v.carga_util_norma_kg === null ? "No figura" : kilos(v.carga_util_norma_kg)],
                    ["Su comprobante", v.comprobante_tercero ?? "Todavía no"],
                  ] } : { titulo: "Unidad y conductor", filas: [
                    ["Unidad", placas ?? "Sin asignar"],
                    ["Configuración", v.configuracion ?? "—"],
                    ["Conductor", <>{v.conductor ?? "Sin asignar"}{s?.conductores.slice(0, -1).map((c) => <span key={c.desde} className="block text-sm font-normal text-gris">Antes: {c.nombre}, desde el {fechaCompleta(c.desde)}</span>)}</>],
                    ["Carga útil de la unidad", kilos(v.carga_util_kg)],
                    ["Carga útil según la norma", v.carga_util_norma_kg === null ? "No figura" : kilos(v.carga_util_norma_kg)],
                  ] },
                  { titulo: "Carga", filas: [
                    ["Tipo", v.carga],
                    ["Qué se lleva", v.descripcion_carga ?? "Sin detalle"],
                    ["Declarado", v.declarado ?? "Sin declarar"],
                    ["Peso", kilos(v.peso_kg)],
                    ["Bultos", v.bultos?.toLocaleString("es-PE") ?? "Sin indicar"],
                    ["Quién envía", parteDe(v, "remitente")],
                    ["Quién recibe", parteDe(v, "destinatario")],
                  ] },
                  { titulo: "Registro", filas: [
                    ["Solicitud", v.solicitud ? <Link href={`${RUTA_SOLICITUDES}/${v.solicitud_id}`} className="text-azul hover:underline">{v.solicitud}</Link> : "Sin solicitud"],
                    ["Creada por", `${v.autor}, ${fechaCompleta(v.creada)}`],
                    ["Programada por", v.programada ? `${v.programador}, ${fechaCompleta(v.programada)}` : "Todavía no"],
                  ] },
                ]} />
              </div>
              <div className="grid grid-cols-1 gap-5">
                <Tarjeta>
                  <div className="flex flex-wrap items-center justify-between gap-2 border-b border-linea px-4 py-3">
                    <h3 className="font-bold text-azul">Flete</h3>
                    {v.fuera_de_tarifario && <Etiqueta tono="alerta">Fuera de tarifario</Etiqueta>}
                  </div>
                  {v.subtotal === null ? <p className="p-4 text-gris">{v.carga_propia ? "No se cobra: es carga de la empresa." : "Todavía sin precio."}</p> : (
                    <dl className="px-4 py-1">
                      <Renglon nombre="Flete" detalle={v.origen_precio === "COTIZACION" ? `Acordado en ${v.cotizacion}` : v.origen_precio === "MANUAL" ? "Precio escrito a mano" : "Según el Tarifario"} valor={soles(v.solo_flete ?? 0)} />
                      {v.recargos.map((x) => <Renglon key={x.tipo} nombre={x.nombre} detalle={x.horas === null ? undefined : `${x.horas} ${x.horas === 1 ? "hora" : "horas"}`} valor={soles(x.monto)} />)}
                      <Renglon grande nombre="Subtotal sin IGV" valor={soles(v.subtotal)} />
                      {v.costo_tercero !== null && <Renglon nombre="Se le paga al transportista" detalle="Sin IGV" valor={soles(v.costo_tercero)} />}
                      {v.margen_tercero && <Renglon grande nombre="Margen" detalle={`${v.margen_tercero.porcentaje} % del subtotal`} valor={soles(v.margen_tercero.monto)} />}
                    </dl>
                  )}
                  {programa && s?.puede.anotar_tercero && <div className="border-t border-linea p-4"><Boton tono="linea" tamano="chico" onClick={() => setVentana({ cual: "pago" })}>{v.comprobante_tercero ? "Corregir pago o comprobante" : "Anotar comprobante"}</Boton></div>}
                </Tarjeta>
                {s && !s.anulacion && <TarjetaDeGuia v={v} s={s} alAnotar={s.puede.anotar_documentos && (programa || puede("EMITIR_GRE")) ? () => setVentana({ cual: "documentos" }) : undefined} />}
                <TarjetaPendiente titulo="Durante y después del viaje" cifras={["Detracción", "Gastos", "Liquidación"]} cuando={v.estado === "DESCARGADO" ? "el viaje ya descargó y su liquidación se abrirá aquí cuando exista ese módulo." : "se llenará al construir los gastos y la liquidación."} />
                {s && s.historial.length > 0 && <Historial eventos={s.historial} />}
              </div>
            </div>
          )}
          {ventana?.cual === "paso" && s && <VentanaDePaso v={v} paso={ventana.paso} guia={s.guia} {...deVentana} />}
          {ventana?.cual === "conductor" && <VentanaDeConductor v={v} {...deVentana} />}
          {ventana?.cual === "documentos" && s && <VentanaDeDocumentos viaje={v.id} esPropia={v.carga_propia} sustento={s.sustento} {...deVentana} />}
          {ventana?.cual === "termino" && <VentanaDeTermino v={v} {...deVentana} />}
          {ventana?.cual === "pago" && <VentanaDePago v={v} {...deVentana} />}
          {ventana?.cual === "anulacion" && <VentanaDeAnulacion v={v} {...deVentana} />}
          {ventana?.cual === "incidencia" && <VentanaDeIncidencia v={v} {...deVentana} />}
          {ventana?.cual === "retorno" && <VentanaDeRetorno i={ventana.i} {...deVentana} />}
          {ventana?.cual === "cierre" && <VentanaDeCierre i={ventana.i} {...deVentana} />}
          {ventana?.cual === "anular" && <VentanaDeAnularIncidencia i={ventana.i} {...deVentana} />}
          {ventana?.cual === "evidencia" && <VentanaDeEvidencia i={ventana.i} {...deVentana} />}
          {descartando && <Descarte v={v} alCerrar={() => setDescartando(false)} alTerminar={() => { avisar("Se descartó el borrador."); router.replace(RUTA); }} />}
        </>
      )}
    </div>
  );
}

function parteDe(v: FichaViaje, que: "remitente" | "destinatario") {
  if (v[que] === null) return "Sin indicar";
  return v[que] === "CLIENTE" ? "El cliente" : v[que] === "EMPRESA" ? "La empresa" : <>{v[`${que}_nombre`]}<span className="block font-normal text-gris tabular-nums">{v[`${que}_tipo_documento`]} {v[`${que}_numero_documento`]}</span></>;
}

function Descarte({ v, alCerrar, alTerminar }: { v: FichaViaje; alCerrar: () => void; alTerminar: () => void }) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/viajes/${v.id}`, { metodo: "DELETE" });
      alTerminar();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Descartar borrador" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Descartar" enCurso="Descartando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p>El borrador {v.carga_propia ? "de" : "para"} <strong>{v.carga_propia ? "carga propia" : v.cliente}</strong> saldrá de la lista y no se podrá recuperar.</p>
        {v.solicitud && <p>La solicitud {v.solicitud} volverá a quedar pendiente.</p>}
      </Confirmacion>
    </Dialogo>
  );
}
