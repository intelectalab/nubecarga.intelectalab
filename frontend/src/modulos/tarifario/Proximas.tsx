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
      cuando: "Después del simulador de flete.",
    }} />
  ) : <SinPermiso />;
}

export function PantallaSimulador() {
  return useSesion().puede("VER_TARIFAS") ? (
    <PantallaProxima seccion={{
      nombre: "Simulador de flete",
      idea: "Saber cuánto cobrar antes de responderle al cliente.",
      tendra: ["Precio según la ruta, la unidad, la carga y el cliente", "Recargos por servicios adicionales", "Aviso si el precio queda por debajo del costo estimado"],
      cuando: "Es lo que sigue, junto con los recargos y el costo por kilómetro.",
    }} />
  ) : <SinPermiso />;
}
