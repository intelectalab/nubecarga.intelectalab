"use client";

import { useEffect, useState } from "react";
import { AreaDeTexto, Aviso, Boton, Campo, Etiqueta, Selector, SelectorDeDistrito, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { ahora } from "../viajes/seguimiento/VentanasDelViaje";
import { useVentana, Ventana, type DeVentana } from "../viajes/seguimiento/Ventana";
import { aLocal } from "../viajes/tipos";
import { ESTADOS_DE_GUIA, type Evento } from "./tipos";

/** Lo que pide SUNAT para cada guía por evento, listo para copiar. */
function datosDe({ nombre, contenido: c }: Evento): [string, string][] {
  const u = c.vehiculo;
  return [
    ["Guía que se complementa", c.guia], ["Qué cambió", nombre], ["Cuándo pasó", fechaCompleta(c.cuando)], ["Se reinicia en", c.reinicio ?? "No se anotó"],
    ...(c.conductor ? [["Conductor", c.conductor.nombre], [c.conductor.tipo_documento, c.conductor.numero_documento], ["Licencia", c.conductor.licencia ?? "Falta registrarla"]] as [string, string][] : []),
    ...(u ? [["Unidad", u.placa], ...(u.habilitacion === undefined ? [] : [["Habilitación MTC de la unidad", u.habilitacion ?? "No registrada"]])] as [string, string][] : []),
    ...(u?.carreta ? [["Carreta", u.carreta], ...(u.habilitacion_carreta === undefined ? [] : [["Habilitación MTC de la carreta", u.habilitacion_carreta ?? "No registrada"]])] as [string, string][] : []),
    ...(c.llegada ? [["Nueva llegada", c.llegada.direccion ?? ""], ["Distrito", `${c.llegada.distrito}, ubigeo ${c.llegada.ubigeo}`]] as [string, string][] : []),
  ];
}

/** Lo que cambió en camino. La guía por evento solo se emite en SUNAT: aquí están sus datos y se anota su número. */
export function EventosDeGuia({ viaje, eventos, admite, alCambiar }: { viaje: string; eventos: Evento[]; admite: boolean; alCambiar: () => void }) {
  const [ventana, setVentana] = useState<{ cual: "nuevo" } | { cual: "numero" | "no"; e: Evento }>();
  const deVentana: DeVentana = { alCerrar: () => setVentana(undefined), alTerminar: (mensaje) => { setVentana(undefined); avisar(mensaje); alCambiar(); } };
  return (
    <Tarjeta>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-linea px-4 py-3">
        <h3 className="font-bold text-azul">Guías por evento</h3>
        {admite && <Boton tono="linea" tamano="chico" onClick={() => setVentana({ cual: "nuevo" })}>Registrar un cambio</Boton>}
      </div>
      {eventos.length === 0 && <p className="p-4 text-gris">Si en camino cambia la unidad o el punto de llegada por una causa ajena a la empresa, regístrelo aquí. El cambio de conductor se registra en la orden.</p>}
      <ul className="divide-y divide-linea px-4">
        {eventos.map((e) => (
          <li key={e.id} className="grid gap-3 py-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
              <p className="font-semibold">{e.numero && <span className="tabular-nums">{e.numero}, </span>}{e.numero ? e.nombre.toLowerCase() : e.nombre}</p>
              <span className="flex flex-wrap gap-2">
                {e.prueba && <Etiqueta>Prueba</Etiqueta>}
                <Etiqueta tono={ESTADOS_DE_GUIA[e.estado].tono}>{e.no_corresponde ? "No corresponde" : ESTADOS_DE_GUIA[e.estado].nombre}</Etiqueta>
              </span>
            </div>
            {e.estado === "BORRADOR" ? <PorEmitir e={e} alAbrir={(cual) => setVentana({ cual, e })} /> : (
              <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-gris">
                <p className="wrap-anywhere">
                  Complementa la guía {e.contenido.guia}. Pasó el {fechaCompleta(e.contenido.cuando)}
                  {e.emitida && <span className="block">Emitida el {fechaCompleta(e.emitida)}, anotada por {e.autor}.</span>}
                  {e.no_corresponde && <span className="block">Motivo: {e.no_corresponde}</span>}
                </p>
                {e.numero && <Boton tono="linea" tamano="chico" aria-label={`Corregir el número ${e.numero}`} onClick={() => setVentana({ cual: "numero", e })}>Corregir número</Boton>}
              </div>
            )}
          </li>
        ))}
      </ul>
      {ventana?.cual === "nuevo" && <VentanaDeCambio viaje={viaje} {...deVentana} />}
      {ventana?.cual === "numero" && <VentanaDeNumero e={ventana.e} {...deVentana} />}
      {ventana?.cual === "no" && <VentanaDeNoCorresponde e={ventana.e} {...deVentana} />}
    </Tarjeta>
  );
}

function PorEmitir({ e, alAbrir }: { e: Evento; alAbrir: (cual: "numero" | "no") => void }) {
  const [copiado, setCopiado] = useState<boolean>();
  const datos = datosDe(e);
  return (
    <>
      <p className="text-sm">{e.prueba ? "La guía del viaje es de prueba: no hay nada que emitir. Anote un número cualquiera para ver cómo queda." : "Emítala en SUNAT con su Clave SOL antes de seguir el traslado, con estos datos. Después anote aquí su número."}</p>
      <dl className="grid grid-cols-[repeat(auto-fill,minmax(min(13rem,100%),1fr))] gap-x-6 gap-y-3">
        {datos.map(([nombre, valor]) => <div key={nombre} className="min-w-0"><dt className="text-sm text-gris">{nombre}</dt><dd className="font-medium wrap-break-word">{valor}</dd></div>)}
      </dl>
      <div className="flex flex-wrap gap-2">
        <Boton tamano="chico" onClick={() => alAbrir("numero")}>Anotar número</Boton>
        <Boton tono="linea" tamano="chico" onClick={() => navigator.clipboard.writeText(datos.map(([nombre, valor]) => `${nombre}: ${valor}`).join("\n")).then(() => setCopiado(true), () => setCopiado(false))}>{copiado ? "Copiados" : "Copiar datos"}</Boton>
        <Boton tono="linea" tamano="chico" onClick={() => alAbrir("no")}>No corresponde</Boton>
      </div>
      {copiado === false && <p role="alert" className="text-sm text-critico">El navegador no permitió copiar. Seleccione los datos y cópielos a mano.</p>}
    </>
  );
}

type Unidades = Record<"vehiculos" | "remolques", { id: string; placa: string }[]>;

function VentanaDeCambio({ viaje, alCerrar, alTerminar }: DeVentana & { viaje: string }) {
  const [unidades, setUnidades] = useState<Unidades>();
  const [sinLista, setSinLista] = useState<ErrorDeApi>();
  const f = useVentana(() => ({ evento: "", fecha: ahora(), lugar: "", vehiculo_id: "", remolque_id: "", ubigeo: "", direccion: "" }));
  const { datos } = f;
  const [unidad, llegada] = [datos.evento === "CAMBIO_UNIDAD", datos.evento === "CAMBIO_LLEGADA"];

  useEffect(() => {
    let vigente = true;
    pedir<Unidades>("/guias/unidades").then((lista) => { if (vigente) setUnidades(lista); }).catch((causa) => { if (vigente) setSinLista(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const enviar = () => f.enviar({
    ruta: `/viajes/${viaje}/guias-por-evento`,
    faltan: {
      evento: !datos.evento && "Elija qué cambió.", fecha: !datos.fecha && "Elija el día y la hora en que pasó.", lugar: !datos.lugar.trim() && "Escriba desde dónde sigue el traslado.",
      vehiculo_id: unidad && !datos.vehiculo_id && "Elija a qué unidad se pasó la carga.", ubigeo: llegada && datos.ubigeo.length !== 6 && "Elija el distrito de llegada.", direccion: llegada && !datos.direccion.trim() && "Escriba la nueva dirección.",
    },
    envio: {
      evento: datos.evento, fecha: datos.fecha, lugar: datos.lugar.trim(), vehiculo_id: unidad ? datos.vehiculo_id : null, remolque_id: unidad ? datos.remolque_id || null : null,
      ubigeo: llegada ? datos.ubigeo : null, direccion: llegada ? datos.direccion.trim() : null,
    },
    alTerminar: () => alTerminar("Se registró el cambio. Falta anotar el número de su guía."),
  });

  return (
    <Ventana titulo="Registrar un cambio en camino" accion="Registrar" enCurso="Guardando…" alEnviar={enviar} alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}>
      {sinLista && <AvisoDeError error={sinLista} />}
      <Selector etiqueta="Qué cambió" {...f.campo("evento")}>
        <option value="">Elija una opción</option>
        <option value="CAMBIO_UNIDAD">La carga pasó a otra unidad</option>
        <option value="CAMBIO_LLEGADA">No se pudo entregar y va a otro punto</option>
      </Selector>
      {unidad && <>
        <Selector etiqueta="Nueva unidad" {...f.campo("vehiculo_id")} disabled={!unidades || f.enviando}>
          <option value="">{unidades ? "Elija la unidad" : "Cargando…"}</option>
          {unidades?.vehiculos.map((x) => <option key={x.id} value={x.id}>{x.placa}</option>)}
        </Selector>
        <Selector etiqueta="Carreta" {...f.campo("remolque_id")} disabled={!unidades || f.enviando}>
          <option value="">Sin carreta</option>
          {unidades?.remolques.map((x) => <option key={x.id} value={x.id}>{x.placa}</option>)}
        </Selector>
        <Aviso tono="alerta" titulo="La orden no cambia de unidad">Este registro es solo para la guía. En la orden y en la programación seguirá la unidad con la que salió.</Aviso>
      </>}
      {llegada && <>
        <SelectorDeDistrito valor={datos.ubigeo} alCambiar={(ubigeo) => f.cambiar({ ubigeo })} error={f.errores.ubigeo} />
        <Campo etiqueta="Nueva dirección de llegada" maxLength={250} autoComplete="off" {...f.campo("direccion")} ayuda="Con el mismo destinatario. Si cambia quién recibe, hay que dar de baja la guía." />
      </>}
      <Campo type="datetime-local" etiqueta="Cuándo pasó" {...f.campo("fecha")} />
      <Campo etiqueta="Desde dónde sigue el traslado" maxLength={200} autoComplete="off" {...f.campo("lugar")} />
    </Ventana>
  );
}

function VentanaDeNumero({ e, alCerrar, alTerminar }: DeVentana & { e: Evento }) {
  const f = useVentana(() => ({ numero: e.numero ?? "", fecha: e.emitida ? aLocal(e.emitida) : ahora() }));
  const { datos } = f;
  return (
    <Ventana titulo={e.numero ? "Corregir número" : "Anotar guía por evento"} accion="Guardar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({
        ruta: `/guias/${e.id}/numero`, metodo: "PUT", envio: { numero: datos.numero.trim(), fecha: datos.fecha },
        faltan: { numero: !/^[A-Za-z0-9]{4}-\d{1,8}$/.test(datos.numero.trim()) && "Escriba la serie y el número, por ejemplo EV01-133.", fecha: !datos.fecha && "Elija el día y la hora en que la emitió." },
        alTerminar: () => alTerminar(`Se anotó la guía ${datos.numero.trim().toUpperCase()}.`),
      })}>
      <p>{e.nombre}, {fechaCompleta(e.contenido.cuando)}</p>
      <Campo autoFocus etiqueta="Número que dio SUNAT" placeholder="EV01-133" maxLength={13} autoComplete="off" {...f.campo("numero")} ayuda="Una guía por evento no se puede dar de baja: revise bien el número." />
      <Campo type="datetime-local" etiqueta="Cuándo se emitió" {...f.campo("fecha")} />
    </Ventana>
  );
}

function VentanaDeNoCorresponde({ e, alCerrar, alTerminar }: DeVentana & { e: Evento }) {
  const f = useVentana(() => ({ motivo: "" }));
  return (
    <Ventana titulo="No corresponde guía por evento" accion="Confirmar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: `/guias/${e.id}/no-corresponde`, envio: { motivo: f.datos.motivo.trim() }, faltan: { motivo: !f.datos.motivo.trim() && "Escriba por qué no corresponde." }, alTerminar: () => alTerminar("Se registró que no corresponde.") })}>
      <p>Se quita la alerta de este cambio y no se puede deshacer. SUNAT prevé esta guía cuando la causa no se le puede atribuir a quien traslada la carga; si duda, consulte a su contador.</p>
      <AreaDeTexto autoFocus etiqueta="Motivo" rows={2} maxLength={300} {...f.campo("motivo")} ayuda="Queda en el historial con su nombre." />
    </Ventana>
  );
}
