/** Importe en céntimos enteros, como lo guarda la API. */
export type Dinero = { centimos: number; moneda: string };

/** «S/ 1,240» o «S/ 1,240.50». */
export function dinero({ centimos, moneda }: Dinero): string {
  return new Intl.NumberFormat("es-PE", { style: "currency", currency: moneda, minimumFractionDigits: centimos % 100 === 0 ? 0 : 2 }).format(centimos / 100);
}

/** De lo que se escribe («220», «1,240.50») a céntimos enteros, sin pasar por decimales. Null si no es un importe. */
export function aCentimos(texto: string): number | null {
  const partes = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(texto.replace(/S\/|[\s,]/g, ""));
  return partes && Number(partes[1]) * 100 + Number((partes[2] ?? "").padEnd(2, "0"));
}
