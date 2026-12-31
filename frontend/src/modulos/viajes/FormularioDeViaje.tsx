"use client";

import { useEffect, useState } from "react";
import { Aviso, Boton, Campo, Casilla, Selector, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos } from "@/lib/dinero";
import { hoy } from "@/lib/fechas";
import { useAvisoAlSalir } from "@/lib/useAvisoAlSalir";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles, valorDe } from "../tarifario/conceptos";
import { Renglon, Resultado } from "../tarifario/Resultado";
import { CAMPOS_DE_CARGA, cargaInicial, conLoGuardado, envioDeCarga, esDePeso, faltaDeCarga, malEscritos, type DatosDeCarga } from "./carga";
import { CamposDeCarga } from "./CamposDeCarga";
import { aLocal, kilos, type FichaSolicitud, type FichaViaje, type Opciones, type Revision, type Unidad } from "./tipos";

type Datos = DatosDeCarga & { salida: string; fin: string; vehiculo_id: string; remolque_id: string; conductor_id: string; vacio: boolean; precio: string; marcados: string[]; horas: string };
type Errores = Partial<Record<keyof Datos, string>>;

/** Nombre del dato en la API, cuando no es el mismo del formulario. */
const CAMPOS: Record<string, keyof Datos> = { ...CAMPOS_DE_CARGA, fecha_programada: "salida", fecha_fin_estimada: "fin", precio_centimos: "precio" };

type Props = {
  opciones: Opciones;
  /** La orden que se continúa o se corrige. */
  guardado?: FichaViaje;
  /** De la que nace una orden nueva. */
  solicitud?: FichaSolicitud;
  alGuardar: (v: { id: string; numero: number | null }, programo: boolean) => void;
  alCancelar?: () => void;
};

function preparar(opciones: Opciones, v?: FichaViaje, s?: FichaSolicitud): Datos {
  const si = (id: string | null | undefined, lista: { id: string }[]) => lista.some((x) => x.id === id) ? id! : "";
  const conPrecio = (tipo: string) => opciones.recargos.some((r) => r.tipo === tipo && r.forma);
  const carga = cargaInicial(opciones, v ?? s);
  return {
    ...carga, salida: aLocal(v?.salida ?? null), fin: aLocal(v?.fin ?? null),
    vehiculo_id: si(v?.vehiculo_id, opciones.vehiculos), remolque_id: si(v?.remolque_id, opciones.remolques), conductor_id: si(v?.conductor_id, opciones.conductores),
    vacio: v?.vuelve_vacio ?? false, precio: v?.precio_manual ? String(v.precio_manual / 100) : "",
    // Una orden nueva empieza con el recargo de su tipo de carga ya marcado.
    marcados: (v ? v.recargos.map((r) => r.tipo) : opciones.recargos.filter((r) => r.tipo_carga === carga.tipo_carga).map((r) => r.tipo)).filter(conPrecio),
    horas: String(v?.recargos.find((r) => r.horas !== null)?.horas ?? 1),
  };
}

export function FormularioDeViaje({ opciones: todas, guardado, solicitud, alGuardar, alCancelar }: Props) {
  const opciones = conLoGuardado(todas, guardado ?? solicitud);
  const [datos, setDatos] = useState(() => preparar(opciones, guardado, solicitud));
  const [errores, setErrores] = useState<Errores>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [respuesta, setRespuesta] = useState<{ pedido: string; revision?: Revision; error?: ErrorDeApi }>();
  const [ocupado, setOcupado] = useState<"borrador" | "programar">();
  const [sinGuardar, setSinGuardar] = useState(false);
  const [vuelta, setVuelta] = useState(0);
  useAvisoAlSalir(sinGuardar);

  const programado = Boolean(guardado?.numero);
  const cotizacion = guardado?.cotizacion ?? solicitud?.cotizacion;
  const nombreDeSolicitud = guardado?.solicitud ?? solicitud?.numero;
  const r = respuesta?.revision;
  const vehiculo = opciones.vehiculos.find((u) => u.id === datos.vehiculo_id);
  const precio = datos.precio.trim() ? aCentimos(datos.precio) || null : undefined;
  const porHora = opciones.recargos.some((x) => x.forma === "HORA" && datos.marcados.includes(x.tipo));
  const horas = /^[1-9]\d{0,2}$/.test(datos.horas.trim()) ? Number(datos.horas) : null;
  const mal: Errores = {
    ...malEscritos(datos, opciones),
    precio: precio === null || (precio ?? 0) > 100_000_000 ? "Escriba el precio en soles, por ejemplo 4,800." : undefined,
    horas: porHora && horas === null ? "Entre 1 y 999, en números enteros." : undefined,
  };
  const envio = {
    ...envioDeCarga(datos, opciones), salida: datos.salida || null, fin: datos.fin || null, vehiculo_id: datos.vehiculo_id || null, remolque_id: datos.remolque_id || null, conductor_id: datos.conductor_id || null,
    vuelve_vacio: datos.vacio, precio_centimos: cotizacion ? null : precio ?? null,
    recargos: cotizacion ? [] : datos.marcados.map((tipo) => ({ tipo, horas: opciones.recargos.find((x) => x.tipo === tipo)?.forma === "HORA" ? horas : null })),
    solicitud_id: solicitud?.id ?? null,
  };
  const revisable = datos.cliente_id && datos.ruta_id && datos.origen_ubigeo.length === 6 && datos.destino_ubigeo.length === 6 && !Object.values(mal).some(Boolean);
  const pedido = revisable ? JSON.stringify({ ...envio, viaje_id: guardado?.id ?? null }) : "";
  const alDia = Boolean(pedido) && respuesta?.pedido === pedido;

  // Qué impide salir y cuánto se cobra lo dice el servidor, con las mismas reglas con que guarda.
  useEffect(() => {
    if (!pedido) return;
    let vigente = true;
    const espera = setTimeout(() => {
      pedir<Revision>("/viajes/revision", { metodo: "POST", datos: JSON.parse(pedido) })
        .then((revision) => { if (vigente) setRespuesta({ pedido, revision }); })
        .catch((causa) => { if (vigente) setRespuesta({ pedido, error: comoErrorDeApi(causa) }); });
    }, 300);
    return () => { vigente = false; clearTimeout(espera); };
  }, [pedido, vuelta]);

  const cambiar = (cambio: Partial<Datos>) => {
    // Al cambiar de carga se quita el recargo de la anterior y se marca el de la nueva, si tiene precio.
    if (cambio.tipo_carga) {
      const de = (carga: string) => opciones.recargos.filter((x) => x.tipo_carga === carga && x.forma).map((x) => x.tipo);
      cambio = { ...cambio, marcados: [...new Set([...datos.marcados.filter((t) => !de(datos.tipo_carga).includes(t)), ...de(cambio.tipo_carga)])] };
    }
    setDatos((antes) => ({ ...antes, ...cambio }));
    setErrores((antes) => ({ ...antes, ...Object.fromEntries(Object.keys(cambio).map((c) => [c, undefined])) }));
    setSinGuardar(true);
  };
  const campo = (clave: Exclude<keyof Datos, "vacio" | "marcados">) => ({ value: datos[clave], error: errores[clave] ?? mal[clave], disabled: Boolean(ocupado), onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });
  /** Lo ocupado o no habilitado se ve en la lista con su motivo, y no se puede elegir. */
  const opcion = (de: "vehiculo_id" | "remolque_id" | "conductor_id", id: string, nombre: string) => {
    const motivo = r?.no_disponibles[de][id];
    return <option key={id} value={id} disabled={Boolean(motivo)}>{motivo ? `${nombre}. No disponible: ${motivo}` : nombre}</option>;
  };
  const nombreDeUnidad = (u: Unidad) => `${u.placa} (${u.configuracion}${u.carga_util_kg && u.tipo !== "TRACTO" ? `, ${kilos(u.carga_util_kg)}` : ""})`;

  function completo(paraProgramar: boolean): boolean {
    const nuevos: Errores = {
      ...mal, ...faltaDeCarga(datos, opciones),
      ...(paraProgramar && {
        ...(!datos.origen_direccion.trim() && { origen_direccion: "Escriba dónde se recoge." }),
        ...(!datos.destino_direccion.trim() && { destino_direccion: "Escriba dónde se entrega." }),
        ...(esDePeso(opciones, datos.medida) ? !datos.cantidad.trim() && { cantidad: "Escriba el peso de la carga." } : !datos.peso.trim() && { peso: "Escriba el peso de la carga." }),
        ...(!datos.salida && { salida: "Elija cuándo sale." }),
        ...(!datos.fin && { fin: "Elija cuándo termina." }),
        ...(!datos.vehiculo_id && { vehiculo_id: "Elija la unidad." }),
        ...(!datos.conductor_id && { conductor_id: "Elija el conductor." }),
        ...(r?.precio.falta && { [CAMPOS[r.precio.falta.campo] ?? r.precio.falta.campo]: r.precio.falta.mensaje }),
        ...Object.fromEntries((r?.impedimentos ?? []).map((i) => [CAMPOS[i.campo] ?? i.campo, i.mensaje])),
      }),
    };
    if (nuevos.cantidad === undefined && mal.cantidad) nuevos.cantidad = mal.cantidad;
    setErrores(nuevos);
    setFalla(undefined);
    return !Object.values(nuevos).some(Boolean);
  }

  async function guardar(programar: boolean) {
    if (!completo(programar)) return;
    setOcupado(programar ? "programar" : "borrador");
    try {
      const v = await pedir<{ id: string; numero: number | null }>(guardado ? `/viajes/${guardado.id}` : "/viajes", { metodo: guardado ? "PUT" : "POST", datos: { ...envio, programar, subtotal_centimos: r?.precio.subtotal ?? null } });
      setSinGuardar(false);
      setOcupado(undefined);
      alGuardar(v, programar);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      const clave = nueva.campo && (CAMPOS[nueva.campo] ?? nueva.campo);
      if (clave && clave in datos) setErrores({ [clave]: nueva.message });
      else setFalla(nueva);
      // Alguien cambió la tarifa u ocupó la unidad: lo que está en pantalla ya no sirve.
      setVuelta((v) => v + 1);
      setOcupado(undefined);
    }
  }

  const esperando = Boolean(revisable) && !alDia;
  const bloqueado = Boolean(ocupado) || esperando;
  return (
    <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
      <div className="grid grid-cols-1 gap-5">
        <Tarjeta>
          <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Cliente y carga</h3>
          <div className="grid grid-cols-1 gap-5 p-4">
            <CamposDeCarga exigente datos={datos} errores={{ ...mal, ...Object.fromEntries(Object.entries(errores).filter(([, e]) => e)) }} opciones={opciones} ocupado={Boolean(ocupado)} fijadoPor={nombreDeSolicitud && `la solicitud ${nombreDeSolicitud}`} cambiar={cambiar} />
          </div>
        </Tarjeta>
        <Tarjeta>
          <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Fechas, unidad y conductor</h3>
          <div className="grid grid-cols-1 items-start gap-5 p-4 sm:grid-cols-2">
            <Campo etiqueta="Sale" type="datetime-local" min={`${hoy()}T00:00`} {...campo("salida")} />
            <Campo etiqueta="Termina (estimado)" type="datetime-local" min={datos.salida || `${hoy()}T00:00`} {...campo("fin")} ayuda="Hasta entonces la unidad y el conductor quedan ocupados." />
            <Selector etiqueta="Tracto o camión" {...campo("vehiculo_id")} ayuda={opciones.vehiculos.length ? undefined : "Todavía no hay unidades activas. Regístrelas en «Unidades y remolques»."}>
              <option value="">Sin asignar</option>
              {opciones.vehiculos.map((u) => opcion("vehiculo_id", u.id, nombreDeUnidad(u)))}
            </Selector>
            <Selector etiqueta={vehiculo?.tipo === "CAMION" ? "Remolque (opcional)" : "Carreta"} {...campo("remolque_id")}>
              <option value="">{vehiculo?.tipo === "CAMION" ? "Sin remolque" : "Sin asignar"}</option>
              {opciones.remolques.map((u) => opcion("remolque_id", u.id, nombreDeUnidad(u)))}
            </Selector>
            <Selector etiqueta="Conductor" className="sm:col-span-2" {...campo("conductor_id")} ayuda={opciones.conductores.length ? "Su licencia y su SCTR deben estar vigentes hasta que termine el viaje." : "Todavía no hay conductores activos. Regístrelos en «Conductores»."}>
              <option value="">Sin asignar</option>
              {opciones.conductores.map((c) => opcion("conductor_id", c.id, `${c.nombre} (${c.licencia ?? "sin licencia"})`))}
            </Selector>
            <div className="sm:col-span-2">
              <Casilla checked={datos.vacio} disabled={Boolean(ocupado)} onChange={(e) => cambiar({ vacio: e.target.checked })}>Vuelve vacío: el regreso es parte de este viaje. Si trae carga, haga otra orden</Casilla>
            </div>
          </div>
        </Tarjeta>
        {!cotizacion && (
          <Tarjeta>
            <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Precio y recargos</h3>
            <div className="grid grid-cols-1 gap-5 p-4">
              <Campo etiqueta="Precio del flete (opcional)" inputMode="decimal" maxLength={13} autoComplete="off" placeholder="S/ 0.00" {...campo("precio")} ayuda="Por todo el flete, sin IGV. Vacío: usa la tarifa." />
              <fieldset>
                <legend className="float-left mb-1 text-sm font-semibold">Recargos</legend>
                <div className="clear-both">
                  {opciones.recargos.map((x) => {
                    const marcado = datos.marcados.includes(x.tipo);
                    return (
                      <div key={x.tipo} className="flex flex-wrap items-center gap-x-4">
                        <Casilla checked={marcado} disabled={!x.forma || Boolean(ocupado)} onChange={() => cambiar({ marcados: marcado ? datos.marcados.filter((t) => t !== x.tipo) : [...datos.marcados, x.tipo] })}>
                          {x.nombre} <span className="text-sm text-gris">{x.forma && x.valor !== null ? valorDe({ forma: x.forma, valor: x.valor }) : "sin precio registrado"}</span>
                        </Casilla>
                        {marcado && x.forma === "HORA" && <Campo compacto etiqueta="Horas" inputMode="numeric" maxLength={3} className="w-32" autoComplete="off" {...campo("horas")} />}
                      </div>
                    );
                  })}
                </div>
              </fieldset>
            </div>
          </Tarjeta>
        )}
      </div>

      <Tarjeta className="lg:sticky lg:top-20">
        <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Revisión antes de programar</h3>
        <div className="grid gap-4 p-4" aria-live="polite" aria-busy={esperando}>
          {!datos.cliente_id || !datos.ruta_id ? <p className="text-gris">Elija el cliente y la ruta para revisar el viaje y calcular el flete.</p>
            : !revisable ? <p className="text-gris">Corrija los datos marcados para volver a revisar.</p>
              : respuesta?.error ? <AvisoDeError error={respuesta.error} />
                : !r ? <p className="text-gris">Revisando…</p>
                  : <Revisado r={r} vacio={datos.vacio} peso={esDePeso(opciones, datos.medida) ? datos.cantidad : datos.peso} />}
        </div>
        <div className="grid gap-3 border-t border-linea p-4">
          {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
          {Object.values(errores).some(Boolean) && <p role="alert" className="text-sm text-critico">Revise los datos marcados en rojo.</p>}
          <div className="flex flex-wrap gap-3">
            {alCancelar && <Boton tono="linea" disabled={Boolean(ocupado)} onClick={alCancelar}>Cancelar</Boton>}
            {!programado && <Boton tono="linea" disabled={bloqueado} cargando={ocupado === "borrador" && "Guardando…"} onClick={() => guardar(false)}>Guardar borrador</Boton>}
            <Boton disabled={bloqueado} cargando={ocupado === "programar" && (programado ? "Guardando…" : "Programando…")} onClick={() => guardar(true)}>{programado ? "Guardar cambios" : "Programar viaje"}</Boton>
          </div>
          {!programado && <p className="text-sm text-gris">Al programar recibe su número y la unidad y el conductor quedan ocupados. Un borrador no ocupa a nadie.</p>}
        </div>
      </Tarjeta>
    </div>
  );
}

function Revisado({ r, vacio, peso }: { r: Revision; vacio: boolean; peso: string }) {
  const { precio } = r;
  return (
    <>
      {r.impedimentos.length > 0 && (
        <Aviso tono="critico" titulo="Así no se puede programar">
          <ul className="grid list-disc gap-1 pl-4">{r.impedimentos.map((i) => <li key={i.mensaje}>{i.mensaje}</li>)}</ul>
        </Aviso>
      )}
      {r.avisos.length > 0 && (
        <Aviso tono="alerta" titulo={r.avisos.length === 1 ? "Se puede programar, pero revise esto" : `Se puede programar, pero revise estos ${r.avisos.length} puntos`}>
          <ul className="grid list-disc gap-1 pl-4">{r.avisos.map((a) => <li key={a}>{a}</li>)}</ul>
        </Aviso>
      )}
      {r.configuracion && (
        <dl>
          <Renglon nombre="Configuración" valor={r.configuracion} />
          <Renglon nombre="Carga útil de la unidad" detalle={peso.trim() ? undefined : "Escriba el peso para compararlo"} valor={kilos(r.carga_util_kg)} />
          <Renglon nombre="Carga útil según la norma" valor={r.carga_util_norma_kg === null ? "No figura" : kilos(r.carga_util_norma_kg)} />
        </dl>
      )}
      <h4 className="border-t border-linea pt-3 font-bold text-azul">Cuánto se cobra</h4>
      {precio.falta ? <p className="text-gris">{precio.falta.mensaje}</p>
        : precio.simulacion ? <Resultado s={precio.simulacion} unidad={r.configuracion ?? "esta unidad"} vacio={vacio} campoDelPrecio="Precio del flete" />
          : (
            <dl>
              <Renglon nombre="Flete" detalle={`Precio acordado en ${precio.cotizacion}`} valor={soles(precio.flete ?? 0)} />
              {precio.recargos.map((x) => <Renglon key={x.tipo} nombre={x.nombre} valor={soles(x.monto)} />)}
              <Renglon grande nombre="Subtotal sin IGV" valor={soles(precio.subtotal ?? 0)} />
            </dl>
          )}
    </>
  );
}
