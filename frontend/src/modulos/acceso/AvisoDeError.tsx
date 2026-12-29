import { Aviso } from "@/components/ui";
import type { ErrorDeApi } from "@/lib/api";

export function AvisoDeError({ error }: { error: ErrorDeApi }) {
  const { titulo, detalle } = error.partes;
  return (
    <Aviso tono={error.codigo === "INGRESO_EN_PAUSA" ? "alerta" : "critico"} className="mb-5" titulo={titulo}>
      {detalle}
    </Aviso>
  );
}
