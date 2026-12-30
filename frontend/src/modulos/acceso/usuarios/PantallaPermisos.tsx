"use client";

import { useSesion } from "@/components/marco/sesion";
import { Aviso } from "@/components/ui";
import { MatrizDePermisos } from "./MatrizDePermisos";

export function PantallaPermisos() {
  const { puede } = useSesion();
  if (!puede("GESTIONAR_USUARIOS")) return <Aviso tono="alerta" titulo="No tiene permiso para ver la matriz de permisos">Pídalo al administrador de su empresa.</Aviso>;
  return <MatrizDePermisos />;
}
