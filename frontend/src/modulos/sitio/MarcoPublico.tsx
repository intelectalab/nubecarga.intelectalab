import type { ReactNode } from "react";
import { Cabecera } from "./Cabecera";
import { enlaceDeWhatsApp, type Contenido } from "./leerContenido";
import { Pie } from "./Pie";

/** Cabecera y pie de las páginas públicas que no son la de inicio. Al imprimir solo sale el contenido. */
export function MarcoPublico({ contenido, ancho = "max-w-3xl", children }: { contenido: Contenido | null; ancho?: string; children: ReactNode }) {
  return (
    <>
      <div className="contents print:hidden"><Cabecera /></div>
      <main className={`mx-auto w-full px-5 py-12 sm:py-16 print:py-0 ${ancho}`}>{children}</main>
      <div className="contents print:hidden"><Pie contenido={contenido} whatsapp={enlaceDeWhatsApp(contenido)} /></div>
    </>
  );
}
