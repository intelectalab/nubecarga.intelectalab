"use client";

import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import { Marco } from "./Marco";
import { gruposPara, INICIO, MI_CUENTA, tituloDe } from "./menu";
import { ContextoSesion, type Sesion } from "./sesion";
import { useSesionDelMarco } from "./useSesionDelMarco";

/** Carga de nuevo la página: así no queda en memoria ningún dato de quien salió. */
function irAlIngreso() {
  window.location.replace("/ingresar");
}

export function MarcoDelPanel({ children }: { children: ReactNode }) {
  const ruta = usePathname();
  const { sesion, ...estado } = useSesionDelMarco<Sesion>("/sesiones/actual", irAlIngreso);

  return (
    <Marco
      {...estado}
      ruta={ruta}
      titulo={tituloDe(ruta, sesion)}
      lugar={sesion && <>{sesion.empresa.nombre} · <span className="whitespace-nowrap">RUC {sesion.empresa.ruc}</span></>}
      persona={sesion && { nombre: sesion.usuario.nombre, detalle: sesion.usuario.rol.nombre, cuenta: MI_CUENTA }}
      enlaces={[INICIO]}
      grupos={sesion && gruposPara(sesion)}
    >
      {sesion && <ContextoSesion value={sesion}>{children}</ContextoSesion>}
    </Marco>
  );
}
