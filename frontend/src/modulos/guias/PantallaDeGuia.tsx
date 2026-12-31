"use client";

import { FileText } from "lucide-react";
import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { AreaDeTexto, Aviso, Boton, EncabezadoDeFicha, Etiqueta, Selector, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { useVentana, Ventana } from "../viajes/seguimiento/Ventana";
import { kilos, RUTA } from "../viajes/tipos";
import { ARCHIVOS, descargarArchivo, reintentar } from "./acciones";
import { ESTADOS_DE_GUIA, type Contenido as Datos, type Guia, type GuiaDeLaOrden } from "./tipos";

/** Cada cuánto se mira si ya hay respuesta, mientras la guía está en espera. */
const CADA = 10_000;

/** La guía de una orden: se revisa lo que ya está escrito, se emite y se ve el resultado aquí mismo. */
export function PantallaDeGuia({ id }: { id: string }) {
  if (useSesion().puede("EMITIR_GRE")) return <Contenido id={id} />;
  return <Aviso tono="alerta" titulo="No tiene permiso para emitir guías">Pídalo al administrador de su empresa.</Aviso>;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const ficha = `${RUTA}/${encodeURIComponent(id)}`;
  const [g, setG] = useState<GuiaDeLaOrden>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [alEmitir, setAlEmitir] = useState<ErrorDeApi>();
  const [emitiendo, setEmitiendo] = useState(false);
  const [anulando, setAnulando] = useState(false);
  const [ocupado, setOcupado] = useState<string>();
  const [respuesta, setRespuesta] = useState("ACEPTA");
  // La misma clave si se repite el envío: así una conexión cortada no emite dos veces.
  const [clave, setClave] = useState(() => crypto.randomUUID());
  const [vuelta, setVuelta] = useState(0);
  const vigente = g?.guias.find((x) => x.estado === "PENDIENTE_ENVIO" || x.estado === "ACEPTADA");
  const enEspera = vigente?.estado === "PENDIENTE_ENVIO";

  useEffect(() => {
    let sirve = true;
    pedir<GuiaDeLaOrden>(`/viajes/${encodeURIComponent(id)}/guia`)
      .then((nueva) => { if (sirve) { setG(nueva); setFalla(undefined); } })
      .catch((causa) => { if (sirve) setFalla(comoErrorDeApi(causa)); });
    return () => { sirve = false; };
  }, [id, vuelta]);

  useEffect(() => {
    if (!enEspera) return;
    const reloj = setInterval(() => setVuelta((n) => n + 1), CADA);
    return () => clearInterval(reloj);
  }, [enEspera]);

  async function emitir() {
    setEmitiendo(true);
    setAlEmitir(undefined);
    try {
      const nueva = await pedir<Guia>(`/viajes/${encodeURIComponent(id)}/guia`, { metodo: "POST", clave, datos: { huella: g?.huella, ...(g?.de_prueba && { respuesta_de_prueba: respuesta }) } });
      setClave(crypto.randomUUID());
      if (nueva.estado === "ACEPTADA") avisar(`La guía ${nueva.numero} fue aceptada${nueva.prueba ? " en la prueba" : ""}.`);
    } catch (causa) {
      setAlEmitir(comoErrorDeApi(causa));
    }
    setVuelta((n) => n + 1);
    setEmitiendo(false);
  }

  async function hacer(cual: string, accion: () => Promise<void>) {
    setOcupado(cual);
    setAlEmitir(undefined);
    try {
      await accion();
    } catch (causa) {
      setAlEmitir(comoErrorDeApi(causa));
    }
    setOcupado(undefined);
    setVuelta((n) => n + 1);
  }

  const ultima = vigente ?? (g?.guias[0]?.estado === "RECHAZADA" ? g.guias[0] : undefined);
  const lista = Boolean(g?.huella) && !g?.impedimento;
  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={ficha} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a la orden</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((n) => n + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!g && !falla && <p role="status" className="text-gris">Cargando la guía…</p>}
      {g && (
        <>
          <EncabezadoDeFicha
            icono={FileText}
            nombre={vigente?.numero ? `Guía ${vigente.numero}` : "Guía de remisión del transportista"}
            detalle={g.orden === null ? "Orden en borrador" : `Orden ${g.orden}`}
            estado={<>
              {ultima && <Etiqueta tono={ESTADOS_DE_GUIA[ultima.estado].tono}>{ESTADOS_DE_GUIA[ultima.estado].nombre}</Etiqueta>}
              {g.contenido && <Etiqueta tono="info">Sale {fechaCompleta(g.contenido.inicio)}</Etiqueta>}
            </>}
            acciones={vigente && <>
              {g.se_anula && puede("ANULAR_GRE") && <Boton tono="linea" tamano="chico" onClick={() => setAnulando(true)}>Anular guía</Boton>}
              {enEspera && <Boton tamano="chico" disabled={Boolean(ocupado)} cargando={ocupado === "reintento" && "Enviando…"} onClick={() => hacer("reintento", () => reintentar(vigente.id))}>Reintentar ahora</Boton>}
              {ARCHIVOS.map(([archivo, nombre]) => (
                <Boton key={archivo} tono="linea" tamano="chico" disabled={enEspera || Boolean(ocupado)} title={enEspera ? "Solo se descarga e imprime una guía aceptada." : undefined} cargando={ocupado === archivo && "Descargando…"} onClick={() => hacer(archivo, () => descargarArchivo(vigente.id, archivo))}>{nombre}</Boton>
              ))}
            </>}
          />
          {(g.de_prueba || ultima?.prueba) && <Aviso tono="alerta" titulo="PRUEBA, sin validez">Nada de lo que se emite aquí llega a SUNAT ni ampara un traslado. Es para ver cómo funciona hasta conectar el servicio de emisión.</Aviso>}
          <div aria-live="polite" className="grid gap-5 empty:hidden">
            {alEmitir && <AvisoDeError error={alEmitir} />}
            {ultima && <Resultado g={ultima} />}
            {!vigente && g.impedimento && <Aviso tono="alerta" titulo="Ahora no se puede emitir">{g.impedimento}</Aviso>}
            {g.faltan.length > 0 && (
              <Aviso tono="critico" titulo={g.faltan.length === 1 ? "Falta un dato para emitir" : `Faltan ${g.faltan.length} datos para emitir`}>
                <ul className="list-disc pl-5">{g.faltan.map((f) => <li key={f}>{f}</li>)}</ul>
                <Link href={ficha} className="mt-1 inline-block font-semibold underline">Completar en la orden</Link>
              </Aviso>
            )}
            {lista && g.faltan.length === 0 && g.avisos.length > 0 && <Aviso tono="alerta" titulo="Se puede emitir, pero revise esto">{g.avisos.join(" ")}</Aviso>}
          </div>
          {g.contenido && <Revision c={g.contenido} revisa={lista} />}
          {lista && (
            <Tarjeta className="grid gap-4 p-4">
              {g.de_prueba && (
                <Selector etiqueta="Qué debe contestar la prueba" className="max-w-md" value={respuesta} disabled={emitiendo} onChange={(e) => setRespuesta(e.target.value)}>
                  <option value="ACEPTA">SUNAT acepta la guía</option>
                  <option value="RECHAZA">SUNAT rechaza la guía</option>
                  <option value="NO_RESPONDE">El servicio no responde al principio</option>
                </Selector>
              )}
              <p className="text-sm text-gris">Después de emitirla, la orden no se puede cambiar mientras la guía esté en espera o aceptada.</p>
              <Boton className="w-fit" disabled={g.faltan.length > 0} cargando={emitiendo && "Enviando…"} onClick={emitir}>{g.de_prueba ? "Emitir guía de prueba" : "Emitir y enviar a SUNAT"}</Boton>
              {g.faltan.length > 0 && <p className="text-sm text-gris">Complete primero lo que falta.</p>}
            </Tarjeta>
          )}
          {g.guias.length > 0 && <Anteriores guias={g.guias} />}
          {anulando && vigente && <VentanaDeAnularGuia g={vigente} alCerrar={() => setAnulando(false)} alTerminar={() => { setAnulando(false); avisar("Se anuló la guía."); setVuelta((n) => n + 1); }} />}
        </>
      )}
    </div>
  );
}

function Resultado({ g }: { g: Guia }) {
  if (g.estado === "RECHAZADA") {
    return (
      <Aviso tono="critico" titulo={`${g.prueba ? "La prueba" : "SUNAT"} rechazó la guía ${g.numero ?? ""}`}>
        {g.rechazo && <p>Código {g.rechazo.codigo}: {g.rechazo.mensaje}</p>}
        <p>Ese número ya no se usa. Corrija la orden si hace falta y emita otra.</p>
      </Aviso>
    );
  }
  if (g.estado === "ACEPTADA") {
    return <Aviso tono="ok" titulo={`Guía ${g.numero} aceptada`}>Al registrar la salida, la orden toma este número.{g.respondida && <span className="block">Respuesta: {fechaCompleta(g.respondida)}</span>}</Aviso>;
  }
  return (
    <Aviso tono="alerta" titulo="El servicio todavía no responde: la guía quedó en espera">
      <p>No hace falta emitirla otra vez. NubeCarga lo vuelve a intentar solo y esta página se actualiza cuando haya respuesta.</p>
      <p>En espera no ampara el traslado y no se puede imprimir. {g.intentos === 1 ? "Lleva 1 intento" : `Lleva ${g.intentos} intentos`}{g.ultimo_intento && `; el último, ${fechaCompleta(g.ultimo_intento)}`}</p>
    </Aviso>
  );
}

const falta = <span className="text-critico">Falta</span>;

function Revision({ c, revisa }: { c: Datos; revisa: boolean }) {
  const parte = (p: Datos["destinatario"]) => p ? <>{p.nombre}<span className="block font-normal text-gris tabular-nums">{p.tipo_documento} {p.numero_documento}</span></> : falta;
  const lugar = (l: Datos["partida"]) => <>{l.direccion ?? falta}<span className="block font-normal text-gris">{l.distrito}, ubigeo {l.ubigeo}</span></>;
  const v = c.vehiculo;
  return (
    <TarjetaDeDatos grupos={[
      { titulo: "Quién envía y quién recibe", filas: [["Transportista", parte({ tipo_documento: "RUC", numero_documento: c.transportista.ruc, nombre: c.transportista.nombre })], ["Remitente", parte(c.remitente)], ["Destinatario", parte(c.destinatario)]] },
      { titulo: "Traslado", filas: [["Punto de partida", lugar(c.partida)], ["Punto de llegada", lugar(c.llegada)], ["Inicio del traslado", fechaCompleta(c.inicio)]] },
      { titulo: "Unidad y conductor", filas: [
        ["Vehículo", <>{[v.placa, v.carreta].filter(Boolean).join(" + ")}{v.configuracion && <span className="block font-normal text-gris">{v.configuracion}</span>}</>],
        ["Conductor", <>{c.conductor.nombre}<span className="block font-normal text-gris tabular-nums">{c.conductor.tipo_documento} {c.conductor.numero_documento}</span></>],
        ["Licencia", c.conductor.licencia ? <>{c.conductor.licencia}{c.conductor.categoria && ` (${c.conductor.categoria})`}</> : falta],
      ] },
      { titulo: "Carga", filas: [["Qué se lleva", c.carga.descripcion ?? falta], ["Peso", kilos(c.carga.peso_kg)], ["Bultos", c.carga.bultos?.toLocaleString("es-PE") ?? "Sin indicar"]], nota: revisa ? "Todo viene de la orden ya programada: aquí se revisa, no se escribe." : undefined },
    ]} />
  );
}

function Anteriores({ guias }: { guias: Guia[] }) {
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Guías de esta orden</h3>
      <ul className="divide-y divide-linea px-4">
        {guias.map((g) => (
          <li key={g.id} className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3">
            <div className="min-w-0 flex-1 basis-60">
              <p className="font-semibold tabular-nums">{g.numero ?? "Sin número"}</p>
              <p className="text-sm wrap-anywhere text-gris">
                Enviada por {g.autor}, {fechaCompleta(g.emitida)}
                {g.rechazo && <span className="block">Código {g.rechazo.codigo}: {g.rechazo.mensaje}</span>}
                {g.anulacion && <span className="block">Anulada por {g.anulacion.autor}, {fechaCompleta(g.anulacion.fecha)}. Motivo: {g.anulacion.motivo}</span>}
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              {g.prueba && <Etiqueta>Prueba</Etiqueta>}
              <Etiqueta tono={ESTADOS_DE_GUIA[g.estado].tono}>{ESTADOS_DE_GUIA[g.estado].nombre}</Etiqueta>
            </div>
          </li>
        ))}
      </ul>
    </Tarjeta>
  );
}

function VentanaDeAnularGuia({ g, alCerrar, alTerminar }: { g: Guia; alCerrar: () => void; alTerminar: () => void }) {
  const f = useVentana(() => ({ motivo: "" }));
  return (
    <Ventana peligro titulo="Anular guía" accion="Anular guía" enCurso="Anulando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: `/guias/${g.id}/anulacion`, envio: { motivo: f.datos.motivo.trim() }, faltan: { motivo: !f.datos.motivo.trim() && "Escriba por qué se anula." }, alTerminar })}>
      <p>La guía {g.numero ?? "en espera"} quedará anulada y no se puede deshacer. La orden se podrá cambiar y necesitará otra guía para salir.</p>
      <AreaDeTexto autoFocus etiqueta="Motivo" rows={2} maxLength={300} {...f.campo("motivo")} />
    </Ventana>
  );
}
