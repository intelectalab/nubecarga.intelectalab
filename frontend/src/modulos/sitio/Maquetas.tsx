import type { ReactNode } from "react";
import { Etiqueta } from "@/components/ui";

type Tono = "ok" | "alerta" | "critico";

function Maqueta({ titulo, nota, children }: { titulo: string; nota?: string; children: ReactNode }) {
  return (
    <figure className="min-w-0 overflow-hidden rounded-lg border border-linea bg-papel shadow-lg">
      <figcaption className="flex items-center justify-between gap-3 border-b border-linea bg-superficie px-4 py-2.5 text-sm font-medium text-gris">{titulo}<Etiqueta>Datos de ejemplo</Etiqueta></figcaption>
      <div className="p-4">{children}{nota && <p className="mt-3 text-sm text-gris">{nota}</p>}</div>
    </figure>
  );
}

const Estados = ({ filas }: { filas: [string, string, Tono][] }) => (
  <ul className="grid gap-2">{filas.map(([que, estado, tono]) => <li key={que} className="flex flex-wrap items-center justify-between gap-2 rounded border border-linea bg-superficie px-3 py-2.5 text-sm">{que}<Etiqueta tono={tono}>{estado}</Etiqueta></li>)}</ul>
);

const Cuenta = ({ filas, total }: { filas: { que: string; monto: string; barra?: string; color?: string }[]; total: [string, string] }) => (
  <dl className="text-sm tabular-nums">
    {filas.map((f) => (
      <div key={f.que} className="border-b border-dashed border-linea py-2.5"><div className="flex justify-between gap-4"><dt>{f.que}</dt><dd className="font-semibold whitespace-nowrap">{f.monto}</dd></div>{f.barra && <div aria-hidden className="mt-2 h-2 overflow-hidden rounded-full bg-linea"><div className={`h-full ${f.color}`} style={{ width: f.barra }} /></div>}</div>
    ))}
    <div className="mt-3 flex items-center justify-between gap-4 rounded bg-azul px-4 py-3 text-superficie"><dt>{total[0]}</dt><dd className="font-titulo text-xl font-extrabold whitespace-nowrap">{total[1]}</dd></div>
  </dl>
);

/** Muestras de pantalla del prototipo, por módulo. */
export const MAQUETAS: Record<string, ReactNode> = {
  viajes: <Maqueta titulo="Programación del martes"><Estados filas={[["V2J-841 · Lima → Arequipa", "GRE aceptada", "ok"], ["B7K-220 · Callao → Trujillo", "GRE aceptada", "ok"], ["D1M-509 · Lima → Pisco", "Sin guía", "critico"], ["C8R-664 · Chimbote → Lima", "SOAT vence en 9 días", "alerta"]]} /></Maqueta>,
  detraccion: <Maqueta titulo="Calculadora de detracción" nota="Valores de ruta ilustrativos. El sistema usará las tablas del MTC vigentes a la fecha de la operación."><Cuenta filas={[{ que: "Importe de la operación", monto: "S/ 2,000.00" }, { que: "Carga efectiva", monto: "18,000 kg" }, { que: "Piso 70 % de carga útil (30,000 kg)", monto: "21,000 kg" }, { que: "Valor referencial (S/ 120 × 21 TM)", monto: "S/ 2,520.00" }, { que: "Base aplicada", monto: "S/ 2,520.00" }]} total={["Detracción 4 %", "S/ 100.80"]} /></Maqueta>,
  liquidacion: <Maqueta titulo="Liquidación de un viaje" nota="Viaje de 1,000 km y 3 días. Rendimiento de 7.14 km por galón."><Cuenta filas={[{ que: "Flete facturado", monto: "S/ 5,200.00" }, { que: "Costos directos", monto: "− S/ 3,070.00", barra: "59%", color: "bg-azul" }, { que: "Costos indirectos imputados", monto: "− S/ 1,310.00", barra: "25%", color: "bg-rojo" }]} total={["Margen: 15.77 %", "S/ 820.00"]} /></Maqueta>,
  flota: <Maqueta titulo="Documentos por vencer"><Estados filas={[["C8R-664 · SOAT", "Faltan 9 días", "alerta"], ["D1M-509 · Revisión técnica", "Faltan 21 días", "alerta"], ["J. Quispe · Licencia A-IIIb", "Faltan 26 días", "alerta"], ["V2J-841 · Habilitación MTC", "Vigente", "ok"]]} /></Maqueta>,
};
