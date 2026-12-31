"use client";

import { Campo, Selector, Tarjeta } from "@/components/ui";
import { MOTIVO, type FichaViaje, type Opciones } from "./tipos";

/** Quién envía, quién recibe y en cuántos bultos: lo que la guía pide además de la orden. */
export type DatosDeLaGuia = Record<"remitente" | "remitente_tipo_documento" | "remitente_numero_documento" | "remitente_nombre" | "destinatario" | "destinatario_tipo_documento" | "destinatario_numero_documento" | "destinatario_nombre" | "bultos" | "motivo_traslado" | "motivo_detalle" | "proveedor_tipo_documento" | "proveedor_numero_documento" | "proveedor_nombre" | "origen_sucursal_id" | "destino_sucursal_id", string>;
type Errores = Partial<Record<keyof DatosDeLaGuia, string>>;

export const guiaInicial = (v?: FichaViaje): DatosDeLaGuia => ({
  remitente: v?.remitente ?? "CLIENTE", remitente_tipo_documento: v?.remitente_tipo_documento ?? "RUC", remitente_numero_documento: v?.remitente_numero_documento ?? "", remitente_nombre: v?.remitente_nombre ?? "",
  destinatario: v?.destinatario ?? "", destinatario_tipo_documento: v?.destinatario_tipo_documento ?? "RUC", destinatario_numero_documento: v?.destinatario_numero_documento ?? "", destinatario_nombre: v?.destinatario_nombre ?? "",
  motivo_traslado: v?.motivo_traslado ?? "", motivo_detalle: v?.motivo_detalle ?? "", origen_sucursal_id: v?.origen_sucursal_id ?? "", destino_sucursal_id: v?.destino_sucursal_id ?? "",
  proveedor_tipo_documento: v?.proveedor_tipo_documento ?? "RUC", proveedor_numero_documento: v?.proveedor_numero_documento ?? "", proveedor_nombre: v?.proveedor_nombre ?? "",
  bultos: v?.bultos ? String(v.bultos) : "",
});

/** Si la carga se declaró en paletas o bultos, ya se sabe cuántos son. */
const yaSeCuentan = (medida: string) => medida === "PALLET" || medida === "BULTO";
const entero = (texto: string) => texto.replace(/[\s,]/g, "");

/** Lo escrito a medias o mal. Dejarlo vacío se permite: solo hace falta al emitir la guía. */
export function malDeLaGuia(d: DatosDeLaGuia, medida: string): Errores {
  const e: Errores = {};
  const conProveedor = d.motivo_traslado === MOTIVO.compra && Boolean(d.proveedor_numero_documento.trim() || d.proveedor_nombre.trim());
  for (const que of ["remitente", "destinatario", "proveedor"] as const) {
    if (que === "proveedor" ? !conProveedor : d[que] !== "OTRO") continue;
    const largo = d[`${que}_tipo_documento`] === "RUC" ? 11 : 8;
    if (!new RegExp(`^\\d{${largo}}$`).test(d[`${que}_numero_documento`].trim())) e[`${que}_numero_documento`] = `Escriba los ${largo} números.`;
    if (!d[`${que}_nombre`].trim()) e[`${que}_nombre`] = "Escriba el nombre o la razón social.";
  }
  if (d.motivo_traslado === MOTIVO.entreLocales && d.origen_sucursal_id && d.origen_sucursal_id === d.destino_sucursal_id) e.destino_sucursal_id = "Elija otro local: es el mismo del que sale.";
  const bultos = entero(d.bultos);
  if (!yaSeCuentan(medida) && bultos && !(/^[1-9]\d*$/.test(bultos) && Number(bultos) <= 100_000)) e.bultos = "Escriba cuántos bultos son, en números enteros.";
  return e;
}

export function envioDeLaGuia(d: DatosDeLaGuia, medida: string) {
  const parte = (que: "remitente" | "destinatario") => {
    const otro = d[que] === "OTRO";
    return { [que]: d[que] || null, [`${que}_tipo_documento`]: otro ? d[`${que}_tipo_documento`] : null, [`${que}_numero_documento`]: otro ? d[`${que}_numero_documento`].trim() : null, [`${que}_nombre`]: otro ? d[`${que}_nombre`].trim() : null };
  };
  const compra = d.motivo_traslado === MOTIVO.compra && Boolean(d.proveedor_nombre.trim());
  const local = (id: string) => (d.motivo_traslado === MOTIVO.entreLocales && id) || null;
  return {
    ...parte("remitente"), ...parte("destinatario"), motivo_traslado: d.motivo_traslado || null, motivo_detalle: d.motivo_traslado === MOTIVO.otros ? d.motivo_detalle.trim() || null : null,
    proveedor_tipo_documento: compra ? d.proveedor_tipo_documento : null, proveedor_numero_documento: compra ? d.proveedor_numero_documento.trim() : null, proveedor_nombre: compra ? d.proveedor_nombre.trim() : null,
    origen_sucursal_id: local(d.origen_sucursal_id), destino_sucursal_id: local(d.destino_sucursal_id), bultos: yaSeCuentan(medida) || !d.bultos.trim() ? null : Number(entero(d.bultos)),
  };
}

type Props = { datos: DatosDeLaGuia; errores: Errores; ocupado: boolean; cambiar: (cambio: Partial<DatosDeLaGuia>) => void };

const campoDe = ({ datos, errores, ocupado, cambiar }: Props) => (clave: keyof DatosDeLaGuia) => ({ value: datos[clave], error: errores[clave], disabled: ocupado, onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });

/** Documento y nombre de quien no es el cliente ni la empresa. */
function Identidad({ que, ...props }: Props & { que: "remitente" | "destinatario" | "proveedor" }) {
  const campo = campoDe(props);
  return (
    <>
      <div className="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-3">
        <Selector etiqueta="Documento" {...campo(`${que}_tipo_documento`)}>
          <option value="RUC">RUC</option>
          <option value="DNI">DNI</option>
        </Selector>
        <Campo etiqueta="Número" inputMode="numeric" maxLength={11} autoComplete="off" {...campo(`${que}_numero_documento`)} />
      </div>
      <Campo etiqueta="Nombre o razón social" maxLength={200} autoComplete="off" {...campo(`${que}_nombre`)} />
    </>
  );
}

/** En carga propia, lo que va en vez del cliente: por qué se traslada y lo que ese motivo pide. */
export function CamposDelTraslado({ opciones, ...props }: Props & { opciones: Opciones }) {
  const campo = campoDe(props);
  const { motivo_traslado: motivo } = props.datos;
  const local = (clave: "origen_sucursal_id" | "destino_sucursal_id", etiqueta: string) => {
    const elegido = opciones.locales.find((l) => l.id === props.datos[clave]);
    return (
      <Selector etiqueta={etiqueta} {...campo(clave)} ayuda={elegido && !elegido.codigo_sunat ? "No tiene código de SUNAT. Regístrelo en «Sucursales» antes de emitir la guía." : undefined}>
        <option value="">Sin elegir</option>
        {opciones.locales.map((l) => <option key={l.id} value={l.id}>{l.codigo_sunat ? `${l.nombre} (${l.codigo_sunat})` : l.nombre}</option>)}
      </Selector>
    );
  };
  return (
    <>
      <Selector etiqueta="Por qué se traslada" {...campo("motivo_traslado")}>
        <option value="">Elija el motivo</option>
        {opciones.motivos.map((m) => <option key={m.codigo} value={m.codigo}>{m.nombre}</option>)}
      </Selector>
      {motivo === MOTIVO.otros && <Campo etiqueta="Cuál es el motivo" maxLength={100} autoComplete="off" placeholder="Equipos para una feria" {...campo("motivo_detalle")} />}
      {motivo === MOTIVO.entreLocales && (
        <div className="grid grid-cols-1 items-start gap-5 sm:grid-cols-2">
          {local("origen_sucursal_id", "Sale del local")}
          {local("destino_sucursal_id", "Llega al local")}
          {opciones.locales.length < 2 && <p className="text-sm text-gris sm:col-span-2">Hacen falta dos locales. Se registran en «Sucursales».</p>}
        </div>
      )}
    </>
  );
}

export function CamposDeLaGuia({ medida, cantidad, esPropia, ...props }: Props & { medida: string; cantidad: string; esPropia: boolean }) {
  const campo = campoDe(props);
  const { datos } = props;
  const parte = (que: "remitente" | "destinatario", etiqueta: string) => (
    <div className="grid grid-cols-1 content-start gap-4">
      <Selector etiqueta={etiqueta} {...campo(que)}>
        {que === "destinatario" && <option value="">Sin elegir</option>}
        {!esPropia && <option value="CLIENTE">El cliente</option>}
        {esPropia && datos.motivo_traslado !== MOTIVO.venta && <option value="EMPRESA">Su empresa</option>}
        <option value="OTRO">Otra empresa o persona</option>
      </Selector>
      {datos[que] === "OTRO" && <Identidad que={que} {...props} />}
    </div>
  );
  // En una compra y entre locales, SUNAT exige que reciba la misma empresa.
  const recibeLaEmpresa = datos.motivo_traslado === MOTIVO.compra || datos.motivo_traslado === MOTIVO.entreLocales;
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Para la guía de remisión</h3>
      <div className="grid grid-cols-1 items-start gap-5 p-4 sm:grid-cols-2">
        {esPropia ? <>
          <p className="text-sm text-gris sm:col-span-2">{recibeLaEmpresa ? "Su empresa envía y también recibe la carga: así lo pide SUNAT para este motivo." : "Quien envía la carga es su empresa."}</p>
          {!recibeLaEmpresa && parte("destinatario", datos.motivo_traslado === MOTIVO.venta ? "Quién compró y la recibe" : "Quién la recibe")}
          {datos.motivo_traslado === MOTIVO.compra && <fieldset className="min-w-0"><legend className="float-left w-full font-titulo font-bold text-azul">A quién se le compró</legend><div className="clear-both grid gap-4 pt-2"><Identidad que="proveedor" {...props} /></div></fieldset>}
        </> : <>
          {parte("remitente", "Quién envía la carga")}
          {parte("destinatario", "Quién la recibe")}
        </>}
        {yaSeCuentan(medida)
          ? <p className="text-sm text-gris sm:col-span-2">Bultos: {cantidad.trim() || "los de la cantidad declarada"}, según lo que se declaró.</p>
          : <Campo etiqueta="Bultos (opcional)" inputMode="numeric" maxLength={7} autoComplete="off" {...campo("bultos")} />}
        <p className="text-sm text-gris sm:col-span-2">Se puede programar sin esto, pero la guía no se emite hasta saber {!recibeLaEmpresa || !esPropia ? "quién recibe y " : datos.motivo_traslado === MOTIVO.compra ? "a quién se compró y " : ""}qué se lleva.</p>
      </div>
    </Tarjeta>
  );
}
