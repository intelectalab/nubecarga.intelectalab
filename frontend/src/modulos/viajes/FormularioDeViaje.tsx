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
import { CamposDelTraslado, CamposDeLaGuia, envioDeLaGuia, guiaInicial, malDeLaGuia, type DatosDeLaGuia } from "./CamposDeLaGuia";
import { aLocal, kilos, MOTIVO, type FichaSolicitud, type FichaViaje, type Opciones, type Propuesta, type Revision, type Unidad } from "./tipos";

type Datos = DatosDeCarga & DatosDeLaGuia & { /** «EMPRESA» si es carga propia. */ dueno: string; salida: string; fin: string; vehiculo_id: string; remolque_id: string; conductor_id: string; modalidad: string; tercero_id: string; unidad_tercero: string; costo: string; vacio: boolean; precio: string; marcados: string[]; horas: string };
type Errores = Partial<Record<keyof Datos, string>>;

/** Nombre del dato en la API, cuando no es el mismo del formulario. */
const CAMPOS: Record<string, keyof Datos> = { ...CAMPOS_DE_CARGA, fecha_programada: "salida", fecha_fin_estimada: "fin", precio_centimos: "precio", carga_propia: "dueno", costo_tercero_centimos: "costo" };

type Props = {
  opciones: Opciones;
  /** La orden que se continúa o se corrige. */
  guardado?: FichaViaje;
  /** De la que nace una orden nueva. */
  solicitud?: FichaSolicitud;
  propuesta?: Propuesta;
  alGuardar: (v: { id: string; numero: number | null }, programo: boolean) => void;
  alCancelar?: () => void;
};

const TERCERO = "TERCERIZADO";

function preparar(opciones: Opciones, v?: FichaViaje, s?: FichaSolicitud, p?: Propuesta): Datos {
  const si = (id: string | null | undefined, lista: { id: string }[]) => lista.some((x) => x.id === id) ? id! : "";
  const conPrecio = (tipo: string) => opciones.recargos.some((r) => r.tipo === tipo && r.forma);
  const carga = cargaInicial(opciones, v ?? s);
  const [salida, fin] = [aLocal(v?.salida ?? null), aLocal(v?.fin ?? null)];
  // Al soltarla en otro día conserva su hora y lo que dura. Sin hora, se propone las 8 de la mañana.
  const nueva = p && `${p.dia}T${salida.slice(11) || "08:00"}`;
  const finNuevo = nueva && salida && fin ? aLocal(new Date(Date.parse(`${nueva}Z`) + Date.parse(`${fin}Z`) - Date.parse(`${salida}Z`) + 5 * 3_600_000).toISOString()) : fin;
  return {
    ...carga, ...guiaInicial(v), dueno: v?.carga_propia ? "EMPRESA" : "CLIENTE", salida: nueva ?? salida, fin: nueva ? finNuevo : fin,
    vehiculo_id: si(p?.unidad ?? v?.vehiculo_id, opciones.vehiculos), remolque_id: si(v?.remolque_id, opciones.remolques), conductor_id: si(v?.conductor_id, opciones.conductores),
    modalidad: v?.es_de_tercero && !p ? TERCERO : "PROPIO", tercero_id: si(v?.tercero_id, opciones.terceros), unidad_tercero: v?.es_de_tercero ? v.configuracion ?? "" : "", costo: v?.costo_tercero ? String(v.costo_tercero / 100) : "",
    vacio: v?.vuelve_vacio ?? false, precio: v?.precio_manual ? String(v.precio_manual / 100) : "",
    // Una orden nueva empieza con el recargo de su tipo de carga ya marcado.
    marcados: (v ? v.recargos.map((r) => r.tipo) : opciones.recargos.filter((r) => r.tipo_carga === carga.tipo_carga).map((r) => r.tipo)).filter(conPrecio),
    horas: String(v?.recargos.find((r) => r.horas !== null)?.horas ?? 1),
  };
}

/** Al elegir un local se propone su dirección, sin pisar una escrita a mano. Elegir la ruta borra las direcciones: se vuelven a proponer. */
function direccionesDeLosLocales(antes: Datos, cambio: Partial<Datos>, opciones: Opciones): Partial<Datos> {
  const d = { ...antes, ...cambio };
  if (d.motivo_traslado !== MOTIVO.entreLocales) return {};
  const de = (id: string) => opciones.locales.find((l) => l.id === id)?.direccion ?? "";
  const propuesta = (local: "origen_sucursal_id" | "destino_sucursal_id", campo: "origen_direccion" | "destino_direccion") =>
    (cambio[local] !== undefined || cambio.ruta_id !== undefined) && de(d[local]) && (!d[campo].trim() || d[campo] === de(antes[local])) ? { [campo]: de(d[local]) } : {};
  return { ...propuesta("origen_sucursal_id", "origen_direccion"), ...propuesta("destino_sucursal_id", "destino_direccion") };
}

export function FormularioDeViaje({ opciones: todas, guardado, solicitud, propuesta, alGuardar, alCancelar }: Props) {
  const opciones = conLoGuardado(todas, guardado ?? solicitud);
  const [datos, setDatos] = useState(() => preparar(opciones, guardado, solicitud, propuesta));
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
  const costo = datos.costo.trim() ? aCentimos(datos.costo) || null : undefined;
  const deTercero = datos.modalidad === TERCERO;
  const esPropia = datos.dueno === "EMPRESA";
  const porHora = opciones.recargos.some((x) => x.forma === "HORA" && datos.marcados.includes(x.tipo));
  const horas = /^[1-9]\d{0,2}$/.test(datos.horas.trim()) ? Number(datos.horas) : null;
  const mal: Errores = {
    ...malEscritos(datos, opciones),
    precio: precio === null || (precio ?? 0) > 100_000_000 ? "Escriba el precio en soles, por ejemplo 4,800." : undefined,
    costo: deTercero && (costo === null || (costo ?? 0) > 100_000_000) ? "Escriba cuánto se le paga en soles, por ejemplo 4,100." : undefined,
    horas: porHora && horas === null ? "Entre 1 y 999, en números enteros." : undefined,
  };
  const malGuia = malDeLaGuia(datos, datos.medida);
  const envio = {
    ...envioDeCarga(datos, opciones), salida: datos.salida || null, fin: datos.fin || null, modalidad_servicio: datos.modalidad,
    ...(deTercero ? { tercero_id: datos.tercero_id || null, unidad_tercero: datos.unidad_tercero || null, costo_tercero_centimos: costo ?? null } : { vehiculo_id: datos.vehiculo_id || null, remolque_id: datos.remolque_id || null, conductor_id: datos.conductor_id || null, vuelve_vacio: datos.vacio }),
    // La carga propia no tiene cliente ni se cobra.
    ...(esPropia && { carga_propia: true, cliente_id: null, motivo_traslado: datos.motivo_traslado || null }),
    precio_centimos: cotizacion || esPropia ? null : precio ?? null,
    recargos: cotizacion || esPropia ? [] : datos.marcados.map((tipo) => ({ tipo, horas: opciones.recargos.find((x) => x.tipo === tipo)?.forma === "HORA" ? horas : null })),
    solicitud_id: solicitud?.id ?? null,
  };
  const revisable = (esPropia || datos.cliente_id) && datos.ruta_id && datos.origen_ubigeo.length === 6 && datos.destino_ubigeo.length === 6 && !Object.values(mal).some(Boolean);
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
    // La empresa no es parte de la carga de un cliente, ni al revés; y solo lleva lo suyo con su flota.
    if (cambio.dueno) cambio = { ...cambio, remitente: "CLIENTE", destinatario: datos.destinatario === "OTRO" ? "OTRO" : "", motivo_traslado: "", ...(cambio.dueno === "EMPRESA" && { modalidad: "PROPIO", precio: "" }) };
    if (cambio.motivo_traslado) {
      const recibe = opciones.motivos.find((m) => m.codigo === cambio.motivo_traslado)?.destinatario;
      cambio = { ...cambio, destinatario: recibe === "EMPRESA" ? "EMPRESA" : recibe === "OTRO" && datos.destinatario === "EMPRESA" ? "" : datos.destinatario };
    }
    cambio = { ...cambio, ...direccionesDeLosLocales(datos, cambio, opciones) };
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
      ...mal, ...malGuia, ...faltaDeCarga(datos, opciones, esPropia),
      ...(paraProgramar && {
        ...(esPropia && !datos.motivo_traslado && { motivo_traslado: "Elija por qué se traslada la carga." }),
        ...(!datos.origen_direccion.trim() && { origen_direccion: "Escriba dónde se recoge." }),
        ...(!datos.destino_direccion.trim() && { destino_direccion: "Escriba dónde se entrega." }),
        ...(esDePeso(opciones, datos.medida) ? !datos.cantidad.trim() && { cantidad: "Escriba el peso de la carga." } : !datos.peso.trim() && { peso: "Escriba el peso de la carga." }),
        ...(!datos.salida && { salida: "Elija cuándo sale." }),
        ...(!datos.fin && { fin: "Elija cuándo termina." }),
        ...(deTercero ? {
          ...(!datos.tercero_id && { tercero_id: "Elija al transportista." }),
          ...(!datos.unidad_tercero && { unidad_tercero: "Elija con qué tipo de unidad irá." }),
          ...(!datos.costo.trim() && { costo: "Escriba cuánto se le paga al transportista." }),
        } : { ...(!datos.vehiculo_id && { vehiculo_id: "Elija la unidad." }), ...(!datos.conductor_id && { conductor_id: "Elija el conductor." }) }),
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
      const v = await pedir<{ id: string; numero: number | null }>(guardado ? `/viajes/${guardado.id}` : "/viajes", { metodo: guardado ? "PUT" : "POST", datos: { ...envio, ...envioDeLaGuia(datos, datos.medida), ...(esPropia && { remitente: null }), programar, subtotal_centimos: r?.precio.subtotal ?? null } });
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
          <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">{esPropia ? "Carga propia" : "Cliente y carga"}</h3>
          <div className="grid grid-cols-1 gap-5 p-4">
            {!nombreDeSolicitud && (
              <Selector etiqueta="De quién es la carga" {...campo("dueno")} ayuda={esPropia ? "Su empresa traslada lo suyo: sin cliente ni flete, y con guía del remitente." : undefined}>
                <option value="CLIENTE">De un cliente</option>
                <option value="EMPRESA">De su empresa (carga propia)</option>
              </Selector>
            )}
            <CamposDeCarga exigente enVezDelCliente={esPropia ? <CamposDelTraslado opciones={opciones} datos={datos} errores={{ ...(malGuia.destino_sucursal_id && { destino_sucursal_id: malGuia.destino_sucursal_id }), ...errores }} ocupado={Boolean(ocupado)} cambiar={cambiar} /> : undefined} datos={datos} errores={{ ...mal, ...Object.fromEntries(Object.entries(errores).filter(([, e]) => e)) }} opciones={opciones} ocupado={Boolean(ocupado)} fijadoPor={nombreDeSolicitud && `la solicitud ${nombreDeSolicitud}`} cambiar={cambiar} />
          </div>
        </Tarjeta>
        <Tarjeta>
          <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">{deTercero ? "Fechas y transportista" : "Fechas, unidad y conductor"}</h3>
          <div className="grid grid-cols-1 items-start gap-5 p-4 sm:grid-cols-2">
            <Campo etiqueta="Sale" type="datetime-local" min={`${hoy()}T00:00`} {...campo("salida")} />
            <Campo etiqueta="Termina (estimado)" type="datetime-local" min={datos.salida || `${hoy()}T00:00`} {...campo("fin")} ayuda={deTercero ? undefined : "Hasta entonces la unidad y el conductor quedan ocupados."} />
            {!esPropia && <Selector etiqueta="Quién hace el viaje" className="sm:col-span-2" {...campo("modalidad")}>
              <option value="PROPIO">Flota propia</option>
              <option value={TERCERO}>Un transportista contratado</option>
            </Selector>}
            {deTercero ? <>
              <Selector etiqueta="Transportista" className="sm:col-span-2" {...campo("tercero_id")} ayuda={opciones.terceros.length ? undefined : "Todavía no hay transportistas activos. Regístrelos en la pestaña «Transportistas»."}>
                <option value="">Sin elegir</option>
                {opciones.terceros.map((t) => <option key={t.id} value={t.id}>{t.razon_social}</option>)}
              </Selector>
              <Selector etiqueta="Tipo de unidad" {...campo("unidad_tercero")} ayuda="Con ella se busca la tarifa y la carga de la norma.">
                <option value="">Sin elegir</option>
                {opciones.unidades_tercero.map((u) => <option key={u} value={u}>{u}</option>)}
              </Selector>
              <Campo etiqueta="Se le paga" inputMode="decimal" maxLength={13} autoComplete="off" placeholder="S/ 0.00" {...campo("costo")} ayuda="Por todo el viaje, sin IGV." />
            </> : <>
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
            </>}
          </div>
        </Tarjeta>
        <CamposDeLaGuia esPropia={esPropia} datos={datos} medida={datos.medida} cantidad={datos.cantidad} errores={{ ...(malGuia.bultos && { bultos: malGuia.bultos }), ...errores }} ocupado={Boolean(ocupado)} cambiar={cambiar} />
        {!cotizacion && !esPropia && (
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
          {(!datos.cliente_id && !esPropia) || !datos.ruta_id ? <p className="text-gris">{esPropia ? "Elija la ruta para revisar el viaje." : "Elija el cliente y la ruta para revisar el viaje y calcular el flete."}</p>
            : !revisable ? <p className="text-gris">Corrija los datos marcados para volver a revisar.</p>
              : respuesta?.error ? <AvisoDeError error={respuesta.error} />
                : !r ? <p className="text-gris">Revisando…</p>
                  : <Revisado r={r} esPropia={esPropia} vacio={datos.vacio} peso={esDePeso(opciones, datos.medida) ? datos.cantidad : datos.peso} />}
        </div>
        <div className="grid gap-3 border-t border-linea p-4">
          {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
          {Object.values(errores).some(Boolean) && <p role="alert" className="text-sm text-critico">Revise los datos marcados en rojo.</p>}
          <div className="flex flex-wrap gap-3">
            {alCancelar && <Boton tono="linea" disabled={Boolean(ocupado)} onClick={alCancelar}>Cancelar</Boton>}
            {!programado && <Boton tono="linea" disabled={bloqueado} cargando={ocupado === "borrador" && "Guardando…"} onClick={() => guardar(false)}>Guardar borrador</Boton>}
            <Boton disabled={bloqueado} cargando={ocupado === "programar" && (programado ? "Guardando…" : "Programando…")} onClick={() => guardar(true)}>{programado ? "Guardar cambios" : "Programar viaje"}</Boton>
          </div>
          {!programado && <p className="text-sm text-gris">{deTercero ? "Al programar recibe su número. No ocupa ninguna unidad ni conductor de la empresa." : "Al programar recibe su número y la unidad y el conductor quedan ocupados. Un borrador no ocupa a nadie."}</p>}
        </div>
      </Tarjeta>
    </div>
  );
}

function Revisado({ r, esPropia, vacio, peso }: { r: Revision; esPropia: boolean; vacio: boolean; peso: string }) {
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
          {r.carga_util_kg !== null && <Renglon nombre="Carga útil de la unidad" detalle={peso.trim() ? undefined : "Escriba el peso para compararlo"} valor={kilos(r.carga_util_kg)} />}
          <Renglon nombre="Carga útil según la norma" valor={r.carga_util_norma_kg === null ? "No figura" : kilos(r.carga_util_norma_kg)} />
        </dl>
      )}
      <h4 className="border-t border-linea pt-3 font-bold text-azul">Cuánto se cobra</h4>
      {esPropia ? <p className="text-gris">Nada: es carga de su empresa.</p>
        : precio.falta ? <p className="text-gris">{precio.falta.mensaje}</p>
        : precio.simulacion ? <Resultado s={precio.simulacion} unidad={r.configuracion ?? "esta unidad"} vacio={vacio} campoDelPrecio="Precio del flete" />
          : (
            <dl>
              <Renglon nombre="Flete" detalle={precio.cotizacion ? `Precio acordado en ${precio.cotizacion}` : precio.origen === "MANUAL" ? "Precio escrito a mano: fuera de tarifario" : "Según el Tarifario"} valor={soles(precio.flete ?? 0)} />
              {precio.recargos.map((x) => <Renglon key={x.tipo} nombre={x.nombre} valor={soles(x.monto)} />)}
              <Renglon grande nombre="Subtotal sin IGV" valor={soles(precio.subtotal ?? 0)} />
              {precio.margen_tercero && <Renglon grande nombre="Margen" detalle={`${precio.margen_tercero.porcentaje} % del subtotal, después de pagarle al transportista`} valor={soles(precio.margen_tercero.monto)} />}
            </dl>
          )}
    </>
  );
}
