"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { AreaDeTexto, Aviso, Boton, Campo, Casilla, Confirmacion, Dialogo, Selector, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, descargar, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { aCentimos } from "@/lib/dinero";
import { fechaCorta, hoy } from "@/lib/fechas";
import { useAvisoAlSalir } from "@/lib/useAvisoAlSalir";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles, valorDe } from "../conceptos";
import { aCantidad, numero, Resultado, type RecargoPosible, type Simulacion } from "../Resultado";
import { enToneladas, olvidarSimulacion, RUTA, type Datos, type FichaCotizacion, type OpcionesDeCotizacion } from "./tipos";

type Errores = Partial<Record<keyof Datos, string>>;

/** Nombre del dato en la API, cuando no es el mismo del formulario. */
const CAMPOS: Record<string, keyof Datos> = { peso_kg: "peso", precio_centimos: "precio", motivo_bajo_costo: "motivo" };

export type Inicio = { listas: { opciones: OpcionesDeCotizacion; recargos: RecargoPosible[] }; datos: Partial<Datos> };

/** De una cotización guardada a lo que se escribe, para continuarla o duplicarla. */
export function aDatos(c: FichaCotizacion): Partial<Datos> {
  return {
    cliente_id: c.cliente_id, ruta_id: c.ruta_id, sucursal_id: c.sucursal_id ?? "", unidad: c.unidad, tipo_carga: c.tipo_carga, peso: enToneladas(c.peso_kg), cantidad: c.cantidad === null ? "" : String(c.cantidad),
    precio: c.precio_manual === null ? "" : String(c.precio_manual / 100), detalle_carga: c.detalle_carga ?? "", condiciones: c.condiciones ?? "", valida_hasta: c.valida_hasta, motivo: c.motivo_bajo_costo ?? "",
    vacio: c.vuelve_vacio, marcados: c.recargos.map((r) => r.tipo), horas: String(c.recargos.find((r) => r.horas !== null)?.horas ?? 1),
  };
}

/** Lo que ya no se puede elegir, como una ruta inactiva o un recargo sin precio, queda vacío en vez de fallar al guardar. */
function preparar({ listas: { opciones, recargos }, datos }: Inicio): Datos {
  const si = (id: string | undefined, lista: { id: string }[]) => lista.some((x) => x.id === id) ? id! : "";
  return {
    peso: "", cantidad: "", precio: "", detalle_carga: "", motivo: "", vacio: false, horas: "1",
    ...datos,
    cliente_id: si(datos.cliente_id, opciones.clientes),
    ruta_id: si(datos.ruta_id, opciones.rutas),
    sucursal_id: si(datos.sucursal_id, opciones.sucursales) || (opciones.sucursal_obligatoria && opciones.sucursales.length === 1 ? opciones.sucursales[0].id : ""),
    unidad: datos.unidad && opciones.unidades.includes(datos.unidad) ? datos.unidad : "",
    tipo_carga: datos.tipo_carga ?? "GENERAL",
    condiciones: datos.condiciones ?? opciones.condiciones ?? "",
    valida_hasta: datos.valida_hasta && datos.valida_hasta >= hoy() ? datos.valida_hasta : opciones.valida_hasta,
    marcados: (datos.marcados ?? []).filter((tipo) => recargos.some((r) => r.tipo === tipo && r.forma)),
  };
}

export function FormularioDeCotizacion({ inicio, id, alGuardar }: { inicio: Inicio; /** Del borrador que se continúa. */ id?: string; alGuardar?: () => void }) {
  const { esAdministrador } = useSesion();
  const router = useRouter();
  const { opciones, recargos } = inicio.listas;
  const [datos, setDatos] = useState(() => preparar(inicio));
  const [errores, setErrores] = useState<Errores>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [respuesta, setRespuesta] = useState<{ pedido: string; simulacion?: Simulacion; error?: ErrorDeApi }>();
  const [ocupado, setOcupado] = useState<"borrador" | "pdf" | "emitir">();
  const [confirmando, setConfirmando] = useState(false);
  const [sinGuardar, setSinGuardar] = useState(false);
  const [vuelta, setVuelta] = useState(0);
  useAvisoAlSalir(sinGuardar);

  const s = respuesta?.simulacion;
  const modelo = s?.flete.modelo;
  const manual = Boolean(datos.precio.trim());
  const porUnidad = !manual && (modelo === "PALETA" || modelo === "BULTO");
  const porTonelada = !manual && modelo === "TONELADA";
  const peso = datos.peso.trim() ? aCantidad(datos.peso, "TONELADA") : undefined;
  const cantidad = porUnidad && datos.cantidad.trim() ? aCantidad(datos.cantidad, modelo) : undefined;
  const precio = manual ? aCentimos(datos.precio) || null : undefined;
  const porHora = recargos.some((r) => r.forma === "HORA" && datos.marcados.includes(r.tipo));
  const horas = /^[1-9]\d{0,2}$/.test(datos.horas.trim()) ? Number(datos.horas) : null;
  const malEscritos: Errores = {
    peso: peso === null || (peso ?? 0) > 100_000 ? "Escriba las toneladas, por ejemplo 28 o 28.5. El máximo es 100." : undefined,
    cantidad: cantidad === null || (cantidad ?? 0) > 100_000 ? "Escriba un número entero, hasta 100,000." : undefined,
    precio: precio === null || (precio ?? 0) > 100_000_000 ? "Escriba el precio en soles, por ejemplo 4,800." : undefined,
    horas: porHora && horas === null ? "Entre 1 y 999, en números enteros." : undefined,
  };
  const calculable = datos.ruta_id && datos.unidad && !Object.values(malEscritos).some(Boolean);
  const paraLaCuenta = {
    ruta_id: datos.ruta_id, cliente_id: datos.cliente_id || null, unidad: datos.unidad, tipo_carga: datos.tipo_carga, peso_kg: peso ?? null, cantidad: cantidad ?? null, precio_centimos: precio ?? null, vuelve_vacio: datos.vacio,
    recargos: datos.marcados.map((tipo) => ({ tipo, horas: recargos.find((r) => r.tipo === tipo)?.forma === "HORA" ? horas : null })),
  };
  const pedido = calculable ? JSON.stringify(paraLaCuenta) : "";
  const alDia = Boolean(pedido) && respuesta?.pedido === pedido;

  // La cuenta la hace el servidor, con las mismas reglas con que guarda.
  useEffect(() => {
    if (!pedido) return;
    let vigente = true;
    const espera = setTimeout(() => {
      pedir<Simulacion>("/cotizaciones/revision", { metodo: "POST", datos: JSON.parse(pedido) })
        .then((simulacion) => { if (vigente) setRespuesta({ pedido, simulacion }); })
        .catch((causa) => { if (vigente) setRespuesta({ pedido, error: comoErrorDeApi(causa) }); });
    }, 250);
    return () => { vigente = false; clearTimeout(espera); };
  }, [pedido, vuelta]);

  const cambiar = (cambio: Partial<Datos>) => {
    setDatos((antes) => ({ ...antes, ...cambio }));
    setErrores((antes) => ({ ...antes, ...Object.fromEntries(Object.keys(cambio).map((c) => [c, undefined])) }));
    setSinGuardar(true);
  };
  const campo = (clave: Exclude<keyof Datos, "vacio" | "marcados">) => ({ value: datos[clave], error: errores[clave] ?? malEscritos[clave], disabled: Boolean(ocupado), onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });
  /** Al cambiar de carga se quita el recargo de la anterior y se marca el de la nueva, si tiene precio. */
  function elegirCarga(tipo_carga: string) {
    const de = (carga: string) => recargos.filter((r) => r.tipo_carga === carga && r.forma).map((r) => r.tipo);
    cambiar({ tipo_carga, marcados: [...new Set([...datos.marcados.filter((t) => !de(datos.tipo_carga).includes(t)), ...de(tipo_carga)])] });
  }

  const envio = () => ({
    ...paraLaCuenta, sucursal_id: datos.sucursal_id || null, detalle_carga: datos.detalle_carga.trim() || null, condiciones: datos.condiciones.trim() || null, valida_hasta: datos.valida_hasta, motivo_bajo_costo: datos.motivo.trim() || null,
  });

  /** Lo que falta se marca junto a su campo. */
  function completo(paraEmitir = false): boolean {
    const nuevos: Errores = {
      ...malEscritos,
      cliente_id: datos.cliente_id ? undefined : "Elija el cliente.",
      ruta_id: datos.ruta_id ? undefined : "Elija la ruta.",
      unidad: datos.unidad ? undefined : "Elija el tipo de unidad.",
      sucursal_id: opciones.sucursal_obligatoria && !datos.sucursal_id ? "Elija la sucursal que cotiza." : undefined,
      valida_hasta: !datos.valida_hasta ? "Elija hasta cuándo vale." : datos.valida_hasta < hoy() ? "Debe valer por lo menos hasta hoy." : undefined,
      ...(porTonelada && !datos.peso.trim() && { peso: "Esta tarifa es por tonelada: escriba el peso." }),
      ...(porUnidad && !datos.cantidad.trim() && { cantidad: "Escriba la cantidad para calcular el flete." }),
      ...(s && !s.flete.origen && !manual && { precio: "No hay tarifa para esta ruta y unidad: escriba el precio." }),
      ...(paraEmitir && s?.alcanza === false && !datos.motivo.trim() && { motivo: "Escriba por qué se ofrece por debajo del costo." }),
    };
    setErrores(nuevos);
    setFalla(undefined);
    return !Object.values(nuevos).some(Boolean);
  }

  function mostrar(causa: unknown) {
    const nueva = comoErrorDeApi(causa);
    const clave = nueva.campo && (CAMPOS[nueva.campo] ?? nueva.campo);
    if (clave && clave in datos) setErrores({ [clave]: nueva.message });
    else setFalla(nueva);
    // Si cambió la tarifa, la cuenta en pantalla ya no sirve.
    if (nueva.codigo === "PRECIO_CAMBIO") setVuelta((v) => v + 1);
    setConfirmando(false);
  }

  async function guardar(emitir: boolean) {
    setOcupado(emitir ? "emitir" : "borrador");
    try {
      const nueva = await pedir<{ id: string; numero: string | null }>(id ? `/cotizaciones/${id}` : "/cotizaciones", { metodo: id ? "PUT" : "POST", datos: { ...envio(), emitir, total_centimos: s?.cuenta?.total ?? null } });
      setSinGuardar(false);
      olvidarSimulacion();
      avisar(emitir ? `Se emitió la cotización ${nueva.numero}. Ya puede enviarla al cliente.` : "Se guardó el borrador.");
      if (!id) router.replace(`${RUTA}/${nueva.id}`);
      else if (emitir) alGuardar?.();
      else setOcupado(undefined);
    } catch (causa) {
      mostrar(causa);
      setOcupado(undefined);
    }
  }

  async function verPdf() {
    setOcupado("pdf");
    try {
      await descargar("/cotizaciones/vista-previa", { metodo: "POST", datos: envio() });
    } catch (causa) {
      mostrar(causa);
    } finally {
      setOcupado(undefined);
    }
  }

  const esperando = calculable && !alDia;
  return (
    <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
      <Tarjeta>
        <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Datos de la cotización</h3>
        <div className="grid grid-cols-1 gap-5 p-4">
          <Selector etiqueta="Cliente" {...campo("cliente_id")} ayuda={opciones.clientes.length ? undefined : "Todavía no hay clientes activos. Regístrelos en «Clientes»."}>
            <option value="" disabled>Elija el cliente</option>
            {opciones.clientes.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Ruta" {...campo("ruta_id")} ayuda={opciones.rutas.length ? undefined : "Todavía no hay rutas activas. Regístrelas en la pestaña «Rutas»."}>
            <option value="" disabled>Elija la ruta</option>
            {opciones.rutas.map((r) => <option key={r.id} value={r.id}>{`${r.nombre} (${numero(r.km_reales)} km)`}</option>)}
          </Selector>
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Selector etiqueta="Tipo de unidad" {...campo("unidad")}>
              <option value="" disabled>Elija la unidad</option>
              {opciones.unidades.map((u) => <option key={u} value={u}>{u}</option>)}
            </Selector>
            <Selector etiqueta="Tipo de carga" value={datos.tipo_carga} disabled={Boolean(ocupado)} onChange={(e) => elegirCarga(e.target.value)}>
              {opciones.cargas.map((c) => <option key={c.codigo} value={c.codigo}>{c.nombre}</option>)}
            </Selector>
            <Campo etiqueta={porTonelada ? "Peso en toneladas" : "Peso en toneladas (opcional)"} inputMode="decimal" maxLength={8} autoComplete="off" placeholder="28.5" {...campo("peso")} />
            {porUnidad && <Campo etiqueta={modelo === "PALETA" ? "Paletas que van" : "Bultos que van"} inputMode="numeric" maxLength={7} autoComplete="off" {...campo("cantidad")} />}
            <Campo etiqueta="Válida hasta" type="date" min={hoy()} {...campo("valida_hasta")} />
          </div>
          <Campo etiqueta="Detalle de la carga (opcional)" maxLength={300} autoComplete="off" {...campo("detalle_carga")} />
          {opciones.sucursales.length > (opciones.sucursal_obligatoria ? 1 : 0) && (
            <Selector etiqueta="Sucursal" {...campo("sucursal_id")} ayuda="Quien está limitado a sucursales solo ve las cotizaciones de las suyas.">
              {opciones.sucursal_obligatoria ? <option value="" disabled>Elija la sucursal</option> : <option value="">Toda la empresa</option>}
              {opciones.sucursales.map((x) => <option key={x.id} value={x.id}>{x.nombre}</option>)}
            </Selector>
          )}
          <fieldset className="border-t border-linea pt-4">
            <legend className="float-left mb-1 text-sm font-semibold">Recargos</legend>
            <div className="clear-both">
              {recargos.map((r) => {
                const marcado = datos.marcados.includes(r.tipo);
                return (
                  <div key={r.tipo} className="flex flex-wrap items-center gap-x-4">
                    <Casilla checked={marcado} disabled={!r.forma || Boolean(ocupado)} onChange={() => cambiar({ marcados: marcado ? datos.marcados.filter((t) => t !== r.tipo) : [...datos.marcados, r.tipo] })}>
                      {r.nombre} <span className="text-sm text-gris">{r.forma && r.valor !== null ? valorDe({ forma: r.forma, valor: r.valor }) : "sin precio registrado"}</span>
                    </Casilla>
                    {marcado && r.forma === "HORA" && <Campo compacto etiqueta="Horas" inputMode="numeric" maxLength={3} className="w-32" autoComplete="off" {...campo("horas")} />}
                  </div>
                );
              })}
            </div>
          </fieldset>
          <Casilla checked={datos.vacio} disabled={Boolean(ocupado)} onChange={(e) => cambiar({ vacio: e.target.checked })}>Vuelve vacío: el costo cuenta también los km de regreso</Casilla>
          <Campo etiqueta="Precio del flete (opcional)" inputMode="decimal" maxLength={13} autoComplete="off" placeholder="S/ 0.00" {...campo("precio")} ayuda="Por todo el flete, sin IGV. Vacío: usa la tarifa." />
          <AreaDeTexto etiqueta="Condiciones" rows={5} maxLength={2000} {...campo("condiciones")} ayuda="Salen en el PDF, por ejemplo el plazo de pago o las horas de espera incluidas." />
          {esAdministrador && opciones.faltan_datos && <Aviso titulo="El PDF saldrá sin su logo o sin su dirección">Complételos antes de emitir en la lista de cotizaciones, con el botón «Datos del documento».</Aviso>}
        </div>
      </Tarjeta>

      <Tarjeta className="lg:sticky lg:top-20">
        <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Cuánto se cobra</h3>
        <div className="grid gap-4 p-4" aria-live="polite" aria-busy={Boolean(esperando)}>
          {!datos.ruta_id || !datos.unidad ? <p className="text-gris">Elija la ruta y el tipo de unidad para ver cuánto cobrar.</p>
            : !calculable ? <p className="text-gris">Corrija los datos marcados para volver a calcular.</p>
              : respuesta?.error ? <AvisoDeError error={respuesta.error} />
                : !s ? <p className="text-gris">Calculando…</p>
                  : <Resultado s={s} unidad={datos.unidad} vacio={datos.vacio} campoDelPrecio="Precio del flete" />}
          {s?.alcanza !== null && s?.alcanza !== undefined && <p className="text-sm text-gris">La comparación con el costo solo la ve su empresa: no sale en el PDF ni en el correo.</p>}
          {s?.alcanza === false && <AreaDeTexto etiqueta="Por qué se ofrece así" rows={2} maxLength={300} {...campo("motivo")} ayuda="Hace falta para emitir y queda en «Auditoría»." />}
        </div>
        <div className="grid gap-3 border-t border-linea p-4">
          {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
          {Object.values(errores).some(Boolean) && <p role="alert" className="text-sm text-critico">Revise los datos marcados en rojo.</p>}
          <div className="flex flex-wrap gap-3">
            <Boton tono="linea" disabled={Boolean(ocupado || esperando)} cargando={ocupado === "borrador" && "Guardando…"} onClick={() => { if (completo()) guardar(false); }}>Guardar borrador</Boton>
            <Boton tono="linea" disabled={Boolean(ocupado || esperando)} cargando={ocupado === "pdf" && "Preparando…"} onClick={() => { if (completo()) verPdf(); }}>Ver PDF</Boton>
            <Boton disabled={Boolean(ocupado || esperando)} onClick={() => { if (completo(true)) setConfirmando(true); }}>Emitir cotización</Boton>
          </div>
        </div>
      </Tarjeta>

      {confirmando && s?.cuenta && (
        <Dialogo titulo="Emitir cotización" alCerrar={() => setConfirmando(false)} bloqueado={Boolean(ocupado)}>
          <Confirmacion accion="Emitir" enCurso="Emitiendo…" procesando={ocupado === "emitir"} alCancelar={() => setConfirmando(false)} alConfirmar={() => guardar(true)}>
            <p>Para <strong>{opciones.clientes.find((c) => c.id === datos.cliente_id)?.razon_social}</strong>, por <strong>{soles(s.cuenta.total)}</strong> con IGV. Vale hasta el {fechaCorta(datos.valida_hasta)}.</p>
            <p>Recibirá su número y ya no se podrá cambiar. Si después hay que corregirla, se duplica. Todavía no se envía al cliente.</p>
          </Confirmacion>
        </Dialogo>
      )}
    </div>
  );
}
