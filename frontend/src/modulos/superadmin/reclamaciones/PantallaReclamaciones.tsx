"use client";

import Link from "next/link";
import { Aviso, Campo, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { fechaCompleta, fechaCorta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { useSuperadmin } from "../sesion";
import { useDatos } from "../useDatos";
import { quedan, TONO_DE_ESTADO, type Reclamacion } from "./tipos";

const SIN_FILTROS = { estado: "", tipo: "", desde: "", hasta: "" };

const COLUMNAS: Columna<Reclamacion>[] = [
  { clave: "numero", titulo: "Hoja", ordenable: true, celda: (r) => <><Link href={`/superadmin/reclamaciones/${r.id}`} className="font-semibold whitespace-nowrap text-azul tabular-nums hover:underline">{r.numero}</Link><span className="block text-gris">{r.tipo.nombre}</span></> },
  { clave: "nombre", titulo: "Persona", ordenable: true, celda: (r) => <>{r.nombre}<span className="block wrap-anywhere text-gris">{r.correo}</span></> },
  { clave: "fecha", titulo: "Registrada", celda: (r) => <time dateTime={r.fecha} className="whitespace-nowrap tabular-nums">{fechaCompleta(r.fecha)}</time> },
  { clave: "vence", titulo: "Responder hasta", ordenable: true, celda: (r) => <><time dateTime={r.vence} className="whitespace-nowrap tabular-nums">{fechaCorta(r.vence)}</time>{r.dias !== null && <span className={`block ${r.dias <= 3 ? "font-semibold text-critico" : "text-gris"}`}>{quedan(r.dias)}</span>}</> },
  { clave: "estado", titulo: "Estado", celda: (r) => <Etiqueta tono={TONO_DE_ESTADO[r.estado.codigo]}>{r.estado.nombre}</Etiqueta> },
  { clave: "acciones", titulo: "Acciones", acciones: true, celda: (r) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/superadmin/reclamaciones/${r.id}`} aria-label={`Abrir la hoja ${r.numero}`}>{r.estado.codigo === "RESPONDIDA" ? "Ver hoja" : "Responder"}</EnlaceBoton> },
];

export function PantallaReclamaciones() {
  const { id } = useSuperadmin();
  const { datos: resumen, falla } = useDatos<{ pendientes: number; vencidas: number; respondidas: number }>("/superadmin/reclamaciones/resumen");
  const lista = useLista<Reclamacion, typeof SIN_FILTROS>({
    ruta: "/superadmin/reclamaciones",
    memoria: `nubecarga:superadmin:reclamaciones:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "numero", direccion: "desc" },
  });
  const { desde, hasta } = lista.filtros;
  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Indicador titulo="Por responder" valor={resumen?.pendientes ?? "…"} detalle="dentro del plazo" tono="alerta" />
        <Indicador titulo="Fuera de plazo" valor={resumen?.vencidas ?? "…"} detalle="sin respuesta" tono="critico" />
        <Indicador titulo="Respondidas" valor={resumen?.respondidas ?? "…"} detalle="en total" tono="ok" />
      </dl>
      <Listado
        titulo="Hojas de reclamación"
        lista={lista}
        columnas={COLUMNAS}
        claveDe={(r) => r.id}
        cosa={["hoja", "hojas"]}
        buscador="Número, persona, documento o correo"
        exportacion="/superadmin/reclamaciones/exportacion"
        vacio={lista.hayFiltros ? "Ninguna hoja coincide con lo que busca. Pruebe con otro dato o limpie los filtros." : "Nadie ha presentado un reclamo. Aquí llegan los del libro virtual de la página."}
        nota="La ley da 15 días hábiles para responder. La fecha se cuenta sin descontar feriados, así que puede vencer antes, nunca después. Las hojas se guardan al menos dos años y nadie puede borrarlas."
        acciones={<EnlaceBoton tono="linea" tamano="chico" href="/libro-de-reclamaciones" target="_blank">Ver el libro en la página</EnlaceBoton>}
        filtros={<>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="PENDIENTE">Por responder</option>
            <option value="VENCIDA">Fuera de plazo</option>
            <option value="RESPONDIDA">Respondidas</option>
          </Selector>
          <Selector etiqueta="Tipo" etiquetaOculta className="max-sm:w-full" value={lista.filtros.tipo} onChange={(e) => lista.filtrar({ tipo: e.target.value })}>
            <option value="">Reclamos y quejas</option>
            <option value="RECLAMO">Reclamos</option>
            <option value="QUEJA">Quejas</option>
          </Selector>
          {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
          <Campo compacto etiqueta="Desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
          <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
        </>}
      />
    </div>
  );
}
