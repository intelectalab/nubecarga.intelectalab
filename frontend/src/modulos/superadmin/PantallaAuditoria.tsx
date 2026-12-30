"use client";

import { Campo, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { useSuperadmin } from "./sesion";

type Evento = { id: string; fecha: string; persona: string | null; accion: string; alerta: boolean; sobre: string | null; detalle: string | null; origen: string | null };

const SIN_FILTROS = { grupo: "", desde: "", hasta: "" };

const COLUMNAS: Columna<Evento>[] = [
  { clave: "fecha", titulo: "Fecha y hora", ordenable: true, celda: (e) => <time dateTime={e.fecha} className="whitespace-nowrap tabular-nums">{fechaCompleta(e.fecha)}</time> },
  { clave: "persona", titulo: "Persona", ordenable: true, celda: (e) => <span className="font-semibold">{e.persona ?? "—"}</span> },
  { clave: "accion", titulo: "Acción", celda: (e) => (e.alerta ? <Etiqueta tono="critico">{e.accion}</Etiqueta> : e.accion) },
  { clave: "sobre", titulo: "Sobre", celda: (e) => e.sobre ?? "—" },
  { clave: "detalle", titulo: "Detalle", celda: (e) => e.detalle ?? "—" },
  { clave: "origen", titulo: "Origen", celda: (e) => <span className="tabular-nums">{e.origen ?? "—"}</span> },
];

export function PantallaAuditoria() {
  const { id } = useSuperadmin();
  const lista = useLista<Evento, typeof SIN_FILTROS>({
    ruta: "/superadmin/auditoria",
    memoria: `nubecarga:superadmin:auditoria:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "fecha", direccion: "desc" },
  });
  const { desde, hasta } = lista.filtros;

  return (
    <Listado
      titulo="Lo que hizo el equipo de NubeCarga"
      lista={lista}
      columnas={COLUMNAS}
      claveDe={(e) => e.id}
      cosa={["evento", "eventos"]}
      buscador="Persona, empresa o detalle"
      exportacion="/superadmin/auditoria/exportacion"
      vacio="Ningún evento coincide con lo que busca. Pruebe con otras fechas o limpie los filtros."
      nota="Nadie puede modificar ni borrar este registro."
      filtros={<>
        <Selector etiqueta="Acción" etiquetaOculta className="max-sm:w-full" value={lista.filtros.grupo} onChange={(e) => lista.filtrar({ grupo: e.target.value })}>
          <option value="">Todas las acciones</option>
          <option value="INGRESOS">Ingresos y salidas</option>
          <option value="EMPRESAS">Empresas</option>
          <option value="SOLICITUDES">Solicitudes</option>
          <option value="PAGINA">Página web</option>
          <option value="RECLAMACIONES">Libro de reclamaciones</option>
          <option value="EQUIPO">Usuarios del equipo</option>
          <option value="EXPORTACIONES">Exportaciones</option>
        </Selector>
        {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
        <Campo compacto etiqueta="Desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
        <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
      </>}
    />
  );
}
