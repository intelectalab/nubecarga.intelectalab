import { Aviso } from "@/components/ui";

export function SinPermiso() {
  return <Aviso tono="alerta" titulo="No tiene permiso para ver las tarifas">Pídalo al administrador de su empresa.</Aviso>;
}
