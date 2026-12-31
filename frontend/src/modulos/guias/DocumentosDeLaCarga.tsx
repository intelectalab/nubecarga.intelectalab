"use client";

import { useState } from "react";
import { Boton, Campo, Casilla, Selector } from "@/components/ui";
import { useVentana, Ventana, type DeVentana } from "../viajes/seguimiento/Ventana";
import type { Sustento } from "./tipos";

const GUIA_DEL_REMITENTE = "09";
/** Los que acepta la API, con un ejemplo de cómo se escriben. */
const TIPOS = [
  [GUIA_DEL_REMITENTE, "Guía del remitente", "T001-1234"], ["01", "Factura", "F001-1234"], ["03", "Boleta de venta", "B001-1234"], ["04", "Liquidación de compra", "E001-1234"],
  ["50", "Declaración de aduanas (DAM)", "118-2027-10-012345"], ["52", "Declaración simplificada (DS)", "118-2027-18-012345"], ["92", "Cita u orden de entrega del puerto", ""], ["91", "Manifiesto de carga", ""],
  ["80", "Constancia de detracción", ""], ["81", "Autorización SCOP (combustibles)", ""],
] as const;
const MAXIMO = 50;

/** Los documentos que sustentan la carga. La guía del transportista exige la del remitente, o decir por qué no la hay. */
export function VentanaDeDocumentos({ viaje, sustento, esPropia, alCerrar, alTerminar }: DeVentana & { viaje: string; sustento: Sustento; /** La guía del remitente es la que emite la empresa: no se anota. */ esPropia: boolean }) {
  const tipos = TIPOS.filter(([codigo]) => !esPropia || codigo !== GUIA_DEL_REMITENTE);
  const primero = tipos[0][0];
  const [filas, setFilas] = useState(() => (sustento.documentos.length ? sustento.documentos : [{ tipo: primero, numero: "" }]).map((d, i) => ({ clave: i, tipo: d.tipo, numero: d.numero })));
  const [marcada, setSinGuia] = useState(sustento.remitente_sin_guia);
  const f = useVentana(() => ({}));
  const hayGuia = filas.some((x) => x.tipo === GUIA_DEL_REMITENTE && x.numero.trim());
  const sinGuia = marcada && !hayGuia;
  const campo = (i: number) => `documentos.${i}.numero`;
  const cambiar = (i: number, cambio: { tipo?: string; numero?: string }) => {
    setFilas((antes) => antes.map((x, n) => (n === i ? { ...x, ...cambio } : x)));
    f.setErrores((antes) => ({ ...antes, [campo(i)]: undefined }));
  };
  const quitar = (i: number) => { setFilas((antes) => antes.filter((_, n) => n !== i)); f.setErrores({}); };

  // Una fila que quedó en blanco no es un documento.
  const escritas = filas.filter((x) => x.numero.trim());
  const enviar = () => f.enviar({
    ruta: `/viajes/${viaje}/documentos-relacionados`, metodo: "PUT",
    envio: { documentos: escritas.map((x) => ({ tipo: x.tipo, numero: x.numero.trim() })), remitente_sin_guia: sinGuia },
    propios: Object.fromEntries(escritas.map((x, i) => [campo(i), campo(filas.indexOf(x))])),
    alTerminar: () => alTerminar("Se guardaron los documentos de la carga."),
  });

  return (
    <Ventana titulo="Documentos de la carga" accion="Guardar" enCurso="Guardando…" alEnviar={enviar} alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}>
      <p className="text-sm text-gris">{esPropia ? "Los que acompañan su carga, por ejemplo la factura. Si todavía no los tiene, puede dejarlo vacío." : "Pídaselos a quien envía la carga. Si son varias guías del remitente, agréguelas todas."}</p>
      {filas.map((x, i) => (
        <fieldset key={x.clave} className="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-3 border-b border-linea pb-5">
          <legend className="sr-only">Documento {i + 1}</legend>
          <Selector etiqueta="Documento" className="col-span-2" value={x.tipo} disabled={f.enviando} onChange={(e) => cambiar(i, { tipo: e.target.value })}>
            {tipos.map(([codigo, nombre]) => <option key={codigo} value={codigo}>{nombre}</option>)}
          </Selector>
          <Campo etiqueta="Número" autoComplete="off" maxLength={40} placeholder={TIPOS.find(([codigo]) => codigo === x.tipo)?.[2]} value={x.numero} disabled={f.enviando} error={f.errores[campo(i)]} onChange={(e) => cambiar(i, { numero: e.target.value })} />
          <Boton tono="linea" tamano="chico" disabled={f.enviando} aria-label={`Quitar documento ${i + 1}`} onClick={() => quitar(i)}>Quitar</Boton>
        </fieldset>
      ))}
      <Boton tono="linea" tamano="chico" className="w-fit" disabled={f.enviando || filas.length >= MAXIMO} onClick={() => setFilas((antes) => [...antes, { clave: Math.max(-1, ...antes.map((x) => x.clave)) + 1, tipo: antes.length ? "01" : primero, numero: "" }])}>Agregar documento</Boton>
      {!esPropia && <div>
        <Casilla checked={sinGuia} disabled={hayGuia || f.enviando} onChange={(e) => setSinGuia(e.target.checked)}>El remitente no está obligado a emitir guía</Casilla>
        {sinGuia && <p className="text-sm text-gris">Entonces anote el comprobante que sustenta la carga, por ejemplo la factura.</p>}
      </div>}
    </Ventana>
  );
}

export function VentanaDeRegistroMtc({ actual, alCerrar, alTerminar }: DeVentana & { actual: string | null }) {
  const f = useVentana(() => ({ registro_mtc: actual ?? "" }));
  return (
    <Ventana titulo="Registro del MTC" accion="Guardar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: "/guias/registro-mtc", metodo: "PUT", envio: { registro_mtc: f.datos.registro_mtc.trim() || null }, alTerminar: () => alTerminar("Se guardó el registro del MTC.") })}>
      <Campo autoFocus etiqueta="Registro de la empresa" maxLength={20} autoComplete="off" {...f.campo("registro_mtc")} ayuda="Como figura en su constancia de transporte de mercancías. Sirve para todas las guías siguientes." />
    </Ventana>
  );
}
