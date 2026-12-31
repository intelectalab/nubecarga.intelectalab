"use client";

import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { AreaDeTexto, Aviso, Campo, Casilla, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { aLocal, type FichaViaje } from "../tipos";
import { RESPONSABLES, type Paso, type Seguimiento } from "./tipos";
import { useVentana, Ventana, type DeVentana } from "./Ventana";

export const ahora = () => aLocal(new Date().toISOString());

/** Registra un paso del viaje, o corrige el que ya estaba. La salida pide además la guía. */
export function VentanaDePaso({ v, paso, guia, alCerrar, alTerminar }: DeVentana & { v: FichaViaje; paso: Paso; guia: Seguimiento["guia"] }) {
  const { puede } = useSesion();
  const h = paso.hecho;
  const esSalida = paso.tipo === "SALIDA";
  // Emitida desde aquí, el número lo pone el sistema. En espera, solo sale con un motivo.
  const emitida = guia.emitida?.vigente ? guia.emitida : undefined;
  const conNumero = emitida ? (h ? guia.numero : emitida.estado === "ACEPTADA" ? emitida.numero : null) : null;
  const espera = Boolean(emitida) && !conNumero;
  const [marcada, setSinGuia] = useState(guia.excepcion !== null);
  const sinGuia = espera || (marcada && !conNumero);
  const bloqueada = esSalida && !h && espera && !puede("EMITIR_GRE");
  const f = useVentana(() => ({ fecha: h ? aLocal(h.fecha) : ahora(), ubicacion: h?.ubicacion ?? "", odometro: h?.odometro?.toString() ?? "", observacion: h?.observacion ?? "", guia_numero: guia.numero ?? "", guia_excepcion: guia.excepcion ?? "" }));
  const { datos } = f;
  const odometro = datos.odometro.replace(/[\s,]/g, "");

  const enviar = () => f.enviar({
    ruta: `/viajes/${v.id}/pasos/${paso.tipo}`, metodo: "PUT",
    faltan: {
      fecha: !datos.fecha && "Elija el día y la hora en que ocurrió.",
      odometro: paso.lleva_odometro && odometro !== "" && !/^\d{1,7}$/.test(odometro) && "Escriba los kilómetros en números enteros, por ejemplo 412,350.",
      guia_numero: esSalida && !sinGuia && !conNumero && !/^[A-Za-z0-9]{4}-\d{1,8}$/.test(datos.guia_numero.trim()) && "Escriba la serie y el número, por ejemplo V001-1234.",
      guia_excepcion: esSalida && sinGuia && !datos.guia_excepcion.trim() && "Escriba por qué sale sin guía.",
    },
    envio: {
      fecha: datos.fecha, ubicacion: datos.ubicacion.trim() || null, observacion: datos.observacion.trim() || null, odometro: paso.lleva_odometro && odometro ? Number(odometro) : null,
      guia_numero: esSalida && !sinGuia ? conNumero ?? datos.guia_numero.trim() : null, guia_excepcion: esSalida && sinGuia ? datos.guia_excepcion.trim() : null,
    },
    alTerminar: () => alTerminar(h ? `Se corrigió: ${paso.nombre.toLowerCase()}.` : esSalida ? `La orden ${v.numero} está en ruta.` : `Se registró: ${paso.nombre.toLowerCase()}.`),
  });

  return (
    <Ventana titulo={h ? `Corregir: ${paso.nombre.toLowerCase()}` : `Registrar ${paso.nombre.toLowerCase()}`} accion={h ? "Guardar cambios" : "Registrar"} enCurso="Guardando…" bloqueada={bloqueada} alEnviar={enviar} alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}>
      <Campo autoFocus type="datetime-local" etiqueta="Cuándo ocurrió" {...f.campo("fecha")} />
      {esSalida && (
        <div className="grid grid-cols-1 gap-3 rounded border border-linea bg-papel p-4">
          {espera && !h && <Aviso tono="alerta" titulo="La guía está en espera de respuesta">{bloqueada ? "La unidad no puede salir hasta que SUNAT la acepte. Quien puede emitir guías puede registrar por qué sale sin ella." : "Todavía no ampara el traslado. Lo recomendable es esperar; si la unidad sale igual, escriba el motivo."}</Aviso>}
          {conNumero ? <p>Sale con la guía <strong className="tabular-nums">{conNumero}</strong>, ya aceptada.{emitida?.prueba && <span className="block text-sm text-alerta-texto">Es de prueba: no tiene validez.</span>}</p> : bloqueada ? null : sinGuia
            ? <AreaDeTexto etiqueta="Por qué sale sin guía" rows={2} maxLength={300} {...f.campo("guia_excepcion")} ayuda="Queda en el historial con su nombre." />
            : <Campo etiqueta="Guía de remisión" placeholder="V001-1234" autoComplete="off" maxLength={13} {...f.campo("guia_numero")} ayuda={v.es_de_tercero ? "La que emitió el transportista contratado." : "Solo si la emitió en otro sistema. Si no, cierre esta ventana y emítala desde la orden."} />}
          {!emitida && (puede("EMITIR_GRE") || sinGuia) && <Casilla checked={sinGuia} disabled={f.enviando} onChange={(e) => setSinGuia(e.target.checked)}>Este traslado sale sin guía</Casilla>}
        </div>
      )}
      {paso.lleva_odometro && <Campo etiqueta="Odómetro (opcional)" inputMode="numeric" placeholder="412,350" autoComplete="off" {...f.campo("odometro")} ayuda="Kilómetros que marca el tablero. Con la salida y la descarga se sabe cuánto recorrió." />}
      <Campo etiqueta="Lugar (opcional)" maxLength={200} autoComplete="off" {...f.campo("ubicacion")} />
      <AreaDeTexto etiqueta="Observación (opcional)" rows={2} maxLength={300} {...f.campo("observacion")} />
      {!h && esSalida && <p className="text-sm text-gris">Desde la salida, la orden ya no se puede editar ni anular.</p>}
      {!h && paso.tipo === "DESCARGADO" && <p className="text-sm text-gris">{v.es_de_tercero ? "Después podrá anotar el comprobante del transportista." : v.vuelve_vacio ? "La unidad y el conductor quedan ocupados hasta que registre el regreso." : "La unidad y el conductor quedan libres desde esa hora."}</p>}
    </Ventana>
  );
}

type Relevo = { id: string; nombre: string; licencia: string | null; motivo: string | null };

export function VentanaDeConductor({ v, alCerrar, alTerminar }: DeVentana & { v: FichaViaje }) {
  const [relevos, setRelevos] = useState<Relevo[]>();
  const [sinLista, setSinLista] = useState<ErrorDeApi>();
  const f = useVentana(() => ({ conductor_id: "", fecha: ahora(), ubicacion: "", motivo: "", responsable: "" }));
  const { datos } = f;

  useEffect(() => {
    let vigente = true;
    pedir<Relevo[]>(`/viajes/${v.id}/relevos`).then((lista) => { if (vigente) setRelevos(lista); }).catch((causa) => { if (vigente) setSinLista(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [v.id]);

  const enviar = () => f.enviar({
    ruta: `/viajes/${v.id}/cambio-de-conductor`,
    faltan: { conductor_id: !datos.conductor_id && "Elija quién sigue el viaje.", fecha: !datos.fecha && "Elija el día y la hora del cambio.", motivo: !datos.motivo.trim() && "Escriba por qué se cambia.", responsable: !datos.responsable && "Elija por causa de quién." },
    envio: { ...datos, ubicacion: datos.ubicacion.trim() || null, motivo: datos.motivo.trim() },
    alTerminar: () => alTerminar(`Ahora conduce ${relevos?.find((r) => r.id === datos.conductor_id)?.nombre}.`),
  });

  return (
    <Ventana titulo="Cambiar conductor" accion="Cambiar conductor" enCurso="Guardando…" alEnviar={enviar} alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}>
      {sinLista && <AvisoDeError error={sinLista} />}
      <p>Ahora conduce <strong>{v.conductor}</strong>. Quedará libre desde la hora del cambio.</p>
      <Selector etiqueta="Quién sigue el viaje" {...f.campo("conductor_id")} disabled={!relevos || f.enviando}>
        <option value="">{relevos ? relevos.length ? "Elija el conductor" : "No hay otro conductor activo" : "Cargando…"}</option>
        {relevos?.map((r) => <option key={r.id} value={r.id} disabled={Boolean(r.motivo)}>{r.motivo ? `${r.nombre}. No disponible: ${r.motivo}` : r.licencia ? `${r.nombre} (${r.licencia})` : r.nombre}</option>)}
      </Selector>
      <Campo type="datetime-local" etiqueta="Cuándo cambió" {...f.campo("fecha")} />
      <Campo etiqueta="Lugar (opcional)" maxLength={200} autoComplete="off" {...f.campo("ubicacion")} ayuda="Desde dónde sigue el viaje. La guía por evento lo pide." />
      <AreaDeTexto etiqueta="Motivo" rows={2} maxLength={300} {...f.campo("motivo")} />
      <Selector etiqueta="Por causa de quién" {...f.campo("responsable")}>
        <option value="">Elija una opción</option>
        {RESPONSABLES.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
      </Selector>
      <p className="text-sm text-gris">Si el viaje lleva guía, NubeCarga prepara los datos de la guía por evento que se emite en SUNAT y le avisa hasta que anote su número.</p>
    </Ventana>
  );
}

export function VentanaDeTermino({ v, alCerrar, alTerminar }: DeVentana & { v: FichaViaje }) {
  const f = useVentana(() => ({ fin: aLocal(v.fin) }));
  return (
    <Ventana titulo="Cambiar hora de término" accion="Guardar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: `/viajes/${v.id}/termino`, metodo: "PUT", envio: f.datos, faltan: { fin: !f.datos.fin && "Elija el día y la hora en que termina." }, alTerminar: () => alTerminar("Se cambió la hora estimada de término.") })}>
      <Campo autoFocus type="datetime-local" etiqueta="Termina (estimado)" {...f.campo("fin")} ayuda={v.es_de_tercero ? undefined : "Hasta entonces la unidad y el conductor siguen ocupados."} />
    </Ventana>
  );
}

export function VentanaDeAnulacion({ v, alCerrar, alTerminar }: DeVentana & { v: FichaViaje }) {
  const f = useVentana(() => ({ motivo: "" }));
  return (
    <Ventana peligro titulo="Anular orden de viaje" accion="Anular orden" enCurso="Anulando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: `/viajes/${v.id}/anulacion`, envio: { motivo: f.datos.motivo.trim() }, faltan: { motivo: !f.datos.motivo.trim() && "Escriba por qué se anula." }, alTerminar: () => alTerminar(`Se anuló la orden ${v.numero}.`) })}>
      <p>La orden {v.numero} de <strong>{v.cliente}</strong> quedará anulada y no se puede deshacer. Conserva su número y sus datos, {v.es_de_tercero ? "pero hay que avisarle al transportista" : "y libera la unidad y al conductor"}.{v.solicitud && ` La solicitud ${v.solicitud} volverá a quedar pendiente.`}</p>
      <AreaDeTexto autoFocus etiqueta="Motivo" rows={2} maxLength={300} {...f.campo("motivo")} />
    </Ventana>
  );
}
