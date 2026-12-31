"use client";

import { Campo } from "@/components/ui";
import { aCentimos } from "@/lib/dinero";
import { useVentana, Ventana, type DeVentana } from "../seguimiento/Ventana";
import type { FichaViaje } from "../tipos";

/** Lo que se le paga al transportista y el comprobante que entrega después del viaje. */
export function VentanaDePago({ v, alCerrar, alTerminar }: DeVentana & { v: FichaViaje }) {
  const f = useVentana(() => ({ costo: v.costo_tercero === null ? "" : String(v.costo_tercero / 100), comprobante: v.comprobante_tercero ?? "" }));
  const costo = aCentimos(f.datos.costo);
  const comprobante = f.datos.comprobante.trim();
  return (
    <Ventana titulo="Pago al transportista" accion="Guardar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({
        ruta: `/viajes/${v.id}/tercero`, metodo: "PUT", envio: { costo_tercero_centimos: costo, comprobante: comprobante || null }, propios: { costo_tercero_centimos: "costo" },
        faltan: { costo: !costo && "Escriba cuánto se le paga en soles, por ejemplo 4,100.", comprobante: comprobante !== "" && !/^[A-Za-z0-9]{4}-\d{1,8}$/.test(comprobante) && "Escriba la serie y el número, por ejemplo F001-118." },
        alTerminar: () => alTerminar(`Se guardó el pago a ${v.tercero}.`),
      })}>
      <p><strong>{v.tercero}</strong></p>
      <Campo autoFocus etiqueta="Se le paga" inputMode="decimal" maxLength={13} autoComplete="off" placeholder="S/ 0.00" {...f.campo("costo")} ayuda="Por todo el viaje, sin IGV." />
      <Campo etiqueta="Su comprobante (opcional)" placeholder="F001-118" maxLength={13} autoComplete="off" {...f.campo("comprobante")} ayuda="La factura que le entrega por este viaje." />
    </Ventana>
  );
}
