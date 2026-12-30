/** Cuánto subió o bajó frente al anterior, en porcentaje. Null si no hay con qué comparar. */
export function Cambio({ valor }: { valor: number | null }) {
  if (valor === null) return <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">Sin comparación</span></span>;
  return <span className="whitespace-nowrap tabular-nums">{valor > 0 ? "Subió " : valor < 0 ? "Bajó " : ""}{Math.abs(valor)} %</span>;
}
