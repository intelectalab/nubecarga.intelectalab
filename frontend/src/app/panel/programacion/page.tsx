import type { Metadata } from "next";
import { PantallaProgramacion } from "@/modulos/viajes/programacion/PantallaProgramacion";

export const metadata: Metadata = { title: "Programación de la semana | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaProgramacion />;
}
