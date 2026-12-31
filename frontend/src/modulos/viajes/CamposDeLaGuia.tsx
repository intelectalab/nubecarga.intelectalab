"use client";

import { Campo, Selector, Tarjeta } from "@/components/ui";
import type { FichaViaje } from "./tipos";

/** Quién envía, quién recibe y en cuántos bultos: lo que la guía pide además de la orden. */
export type DatosDeLaGuia = Record<"remitente" | "remitente_tipo_documento" | "remitente_numero_documento" | "remitente_nombre" | "destinatario" | "destinatario_tipo_documento" | "destinatario_numero_documento" | "destinatario_nombre" | "bultos", string>;
type Errores = Partial<Record<keyof DatosDeLaGuia, string>>;

export const guiaInicial = (v?: FichaViaje): DatosDeLaGuia => ({
  remitente: v?.remitente ?? "CLIENTE", remitente_tipo_documento: v?.remitente_tipo_documento ?? "RUC", remitente_numero_documento: v?.remitente_numero_documento ?? "", remitente_nombre: v?.remitente_nombre ?? "",
  destinatario: v?.destinatario ?? "", destinatario_tipo_documento: v?.destinatario_tipo_documento ?? "RUC", destinatario_numero_documento: v?.destinatario_numero_documento ?? "", destinatario_nombre: v?.destinatario_nombre ?? "",
  bultos: v?.bultos ? String(v.bultos) : "",
});

/** Si la carga se declaró en paletas o bultos, ya se sabe cuántos son. */
const yaSeCuentan = (medida: string) => medida === "PALLET" || medida === "BULTO";
const entero = (texto: string) => texto.replace(/[\s,]/g, "");

/** Lo escrito a medias o mal. Dejarlo vacío se permite: solo hace falta al emitir la guía. */
export function malDeLaGuia(d: DatosDeLaGuia, medida: string): Errores {
  const e: Errores = {};
  for (const que of ["remitente", "destinatario"] as const) {
    if (d[que] !== "OTRO") continue;
    const largo = d[`${que}_tipo_documento`] === "RUC" ? 11 : 8;
    if (!new RegExp(`^\\d{${largo}}$`).test(d[`${que}_numero_documento`].trim())) e[`${que}_numero_documento`] = `Escriba los ${largo} números.`;
    if (!d[`${que}_nombre`].trim()) e[`${que}_nombre`] = "Escriba el nombre o la razón social.";
  }
  const bultos = entero(d.bultos);
  if (!yaSeCuentan(medida) && bultos && !(/^[1-9]\d*$/.test(bultos) && Number(bultos) <= 100_000)) e.bultos = "Escriba cuántos bultos son, en números enteros.";
  return e;
}

export function envioDeLaGuia(d: DatosDeLaGuia, medida: string) {
  const parte = (que: "remitente" | "destinatario") => {
    const otro = d[que] === "OTRO";
    return { [que]: d[que] || null, [`${que}_tipo_documento`]: otro ? d[`${que}_tipo_documento`] : null, [`${que}_numero_documento`]: otro ? d[`${que}_numero_documento`].trim() : null, [`${que}_nombre`]: otro ? d[`${que}_nombre`].trim() : null };
  };
  return { ...parte("remitente"), ...parte("destinatario"), bultos: yaSeCuentan(medida) || !d.bultos.trim() ? null : Number(entero(d.bultos)) };
}

export function CamposDeLaGuia({ datos, medida, cantidad, errores, ocupado, cambiar }: { datos: DatosDeLaGuia; medida: string; cantidad: string; errores: Errores; ocupado: boolean; cambiar: (cambio: Partial<DatosDeLaGuia>) => void }) {
  const campo = (clave: keyof DatosDeLaGuia) => ({ value: datos[clave], error: errores[clave], disabled: ocupado, onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });
  const parte = (que: "remitente" | "destinatario", etiqueta: string) => (
    <div className="grid grid-cols-1 content-start gap-4">
      <Selector etiqueta={etiqueta} {...campo(que)}>
        {que === "destinatario" && <option value="">Sin elegir</option>}
        <option value="CLIENTE">El cliente</option>
        <option value="OTRO">Otra empresa o persona</option>
      </Selector>
      {datos[que] === "OTRO" && <>
        <div className="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-3">
          <Selector etiqueta="Documento" {...campo(`${que}_tipo_documento`)}>
            <option value="RUC">RUC</option>
            <option value="DNI">DNI</option>
          </Selector>
          <Campo etiqueta="Número" inputMode="numeric" maxLength={11} autoComplete="off" {...campo(`${que}_numero_documento`)} />
        </div>
        <Campo etiqueta="Nombre o razón social" maxLength={200} autoComplete="off" {...campo(`${que}_nombre`)} />
      </>}
    </div>
  );
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Para la guía de remisión</h3>
      <div className="grid grid-cols-1 items-start gap-5 p-4 sm:grid-cols-2">
        {parte("remitente", "Quién envía la carga")}
        {parte("destinatario", "Quién la recibe")}
        {yaSeCuentan(medida)
          ? <p className="text-sm text-gris sm:col-span-2">Bultos: {cantidad.trim() || "los de la cantidad declarada"}, según lo que se declaró.</p>
          : <Campo etiqueta="Bultos (opcional)" inputMode="numeric" maxLength={7} autoComplete="off" {...campo("bultos")} />}
        <p className="text-sm text-gris sm:col-span-2">Se puede programar sin esto, pero la guía no se emite hasta saber quién recibe y qué se lleva.</p>
      </div>
    </Tarjeta>
  );
}
