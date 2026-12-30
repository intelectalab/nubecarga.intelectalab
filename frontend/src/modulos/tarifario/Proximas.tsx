"use client";

import { useSesion } from "@/components/marco/sesion";
import { PantallaProxima } from "@/components/ui";
import { SinPermiso } from "./SinPermiso";

export function PantallaCotizaciones() {
  return useSesion().puede("VER_TARIFAS") ? (
    <PantallaProxima seccion={{
      nombre: "Cotizaciones",
      idea: "Cotizar un flete y enviarlo al cliente en PDF.",
      tendra: ["El precio sale de la tarifa o del convenio del cliente", "Recargos, subtotal, IGV y total", "PDF con los datos de su empresa y envío por correo", "Estado de cada cotización: enviada, aceptada, rechazada o vencida"],
      cuando: "Es lo que sigue.",
    }} />
  ) : <SinPermiso />;
}
