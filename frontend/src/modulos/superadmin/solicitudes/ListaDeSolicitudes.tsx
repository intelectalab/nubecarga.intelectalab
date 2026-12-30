"use client";

import Link from "next/link";
import { useState } from "react";
import { Boton, Campo, EnlaceBoton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { useSuperadmin } from "../sesion";
import { usePlanesDeInteres } from "../usePlanesDeInteres";
import { PanelDeSolicitud } from "./PanelDeSolicitud";
import { ETAPAS, TONO_DE_ETAPA, type Solicitud } from "./tipos";

const SIN_FILTROS = { etapa: "", plan: "", desde: "", hasta: "" };

const COLUMNAS: Columna<Solicitud>[] = [
  { clave: "empresa", titulo: "Empresa", ordenable: true, celda: (s) => <Link href={`/superadmin/solicitudes/${s.id}`} className="font-semibold text-azul hover:underline">{s.empresa}</Link> },
  { clave: "nombre", titulo: "Contacto", ordenable: true, celda: (s) => <>{s.nombre}<span className="block wrap-anywhere text-gris">{s.telefono ?? s.correo}</span></> },
  { clave: "flota", titulo: "Unidades", celda: (s) => s.flota },
  { clave: "plan", titulo: "Plan de interés", celda: (s) => s.plan },
  { clave: "fecha", titulo: "Recibida", ordenable: true, celda: (s) => <time dateTime={s.fecha} className="whitespace-nowrap tabular-nums">{fechaCompleta(s.fecha)}</time> },
  { clave: "etapa", titulo: "Etapa", celda: (s) => (s.archivada ? <Etiqueta>Archivada</Etiqueta> : <Etiqueta tono={TONO_DE_ETAPA[s.etapa.codigo]}>{s.etapa.nombre}</Etiqueta>) },
  { clave: "acciones", titulo: "Acciones", acciones: true, celda: (s) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/superadmin/solicitudes/${s.id}`} aria-label={`Ver la solicitud de ${s.empresa}`}>Ver ficha</EnlaceBoton> },
];

export function ListaDeSolicitudes() {
  const { id } = useSuperadmin();
  const [registrando, setRegistrando] = useState(false);
  const lista = useLista<Solicitud, typeof SIN_FILTROS>({
    ruta: "/superadmin/solicitudes",
    memoria: `nubecarga:superadmin:solicitudes:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "fecha", direccion: "desc" },
  });
  const { desde, hasta } = lista.filtros;
  const planes = usePlanesDeInteres();

  return (
    <Listado
      titulo="Solicitudes de demostración"
      lista={lista}
      columnas={COLUMNAS}
      claveDe={(s) => s.id}
      cosa={["solicitud", "solicitudes"]}
      buscador="Empresa, contacto, correo o RUC"
      exportacion="/superadmin/solicitudes/exportacion"
      vacio={lista.hayFiltros ? "Ninguna solicitud coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay solicitudes. Aquí llegan las del formulario de la página."}
      acciones={<Boton tamano="chico" onClick={() => setRegistrando(true)}>Registrar solicitud</Boton>}
      filtros={<>
        <Selector etiqueta="Etapa" etiquetaOculta className="max-sm:w-full" value={lista.filtros.etapa} onChange={(e) => lista.filtrar({ etapa: e.target.value })}>
          <option value="">Todas las etapas</option>
          {ETAPAS.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
          <option value="ARCHIVADA">Archivadas</option>
        </Selector>
        <Selector etiqueta="Plan de interés" etiquetaOculta className="max-sm:w-full" value={lista.filtros.plan} onChange={(e) => lista.filtrar({ plan: e.target.value })}>
          <option value="">Todos los planes</option>
          {planes.map(([valor, nombre]) => <option key={valor} value={valor}>{valor === "NO_SABE" ? "Aún no lo sabe" : nombre}</option>)}
        </Selector>
        {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
        <Campo compacto etiqueta="Desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
        <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
      </>}
    >
      {registrando && <PanelDeSolicitud alCerrar={() => setRegistrando(false)} alTerminar={(mensaje) => { setRegistrando(false); avisar(mensaje); lista.recargar(); }} />}
    </Listado>
  );
}
