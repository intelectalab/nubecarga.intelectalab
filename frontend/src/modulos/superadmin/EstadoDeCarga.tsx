import { Boton } from "@/components/ui";
import type { ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";

/** Mientras llegan los datos, o si no llegaron. */
export function EstadoDeCarga({ falla, alReintentar }: { falla?: ErrorDeApi; alReintentar: () => void }) {
  if (!falla) return <p role="status" className="text-gris">Cargando…</p>;
  return <><AvisoDeError error={falla} /><Boton tono="linea" onClick={alReintentar}>Volver a intentar</Boton></>;
}
