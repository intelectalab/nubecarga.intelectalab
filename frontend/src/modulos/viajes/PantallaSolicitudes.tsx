"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Campo, EnlaceBoton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { useLista } from "@/lib/useLista";
import { ConPermiso } from "./ConPermiso";
import { diaDe, ESTADOS_DE_SOLICITUD, kilos, nombreDe, RUTA, RUTA_SOLICITUDES, type Solicitud } from "./tipos";

const SIN_FILTROS = { cliente: "", estado: "", desde: "", hasta: "" };

const COLUMNAS: Columna<Solicitud>[] = [
  { clave: "numero", titulo: "Solicitud", ordenable: true, celda: (s) => <Link href={`${RUTA_SOLICITUDES}/${s.id}`} className="font-semibold whitespace-nowrap text-azul hover:underline">{s.numero}</Link> },
  { clave: "cliente", titulo: "Cliente", ordenable: true, celda: (s) => s.cliente },
  { clave: "ruta", titulo: "Ruta", ordenable: true, celda: (s) => s.ruta },
  { clave: "carga", titulo: "Carga", ordenable: true, celda: (s) => <>{s.carga}{(s.declarado || s.peso_kg !== null) && <span className="block text-gris">{s.declarado ?? kilos(s.peso_kg)}</span>}</> },
  { clave: "fecha", titulo: "La necesita", ordenable: true, celda: (s) => <span className="whitespace-nowrap">{diaDe(s.fecha_requerida)}{s.atrasada && <span className="block text-critico">Ya pasó</span>}</span> },
  { clave: "estado", titulo: "Estado", ordenable: true, celda: (s) => <Etiqueta ajustar tono={ESTADOS_DE_SOLICITUD[s.estado].tono}>{ESTADOS_DE_SOLICITUD[s.estado].nombre}</Etiqueta> },
  { clave: "orden", titulo: "Orden", celda: (s) => s.orden ? <Link href={`${RUTA}/${s.orden.id}`} className="whitespace-nowrap text-azul hover:underline">{nombreDe(s.orden)}</Link> : "—" },
  { clave: "acciones", titulo: "Acciones", acciones: true, celda: (s) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`${RUTA_SOLICITUDES}/${s.id}`} aria-label={`Ver la solicitud ${s.numero}`}>Ver ficha</EnlaceBoton> },
];

export function PantallaSolicitudes() {
  return <ConPermiso><Contenido /></ConPermiso>;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const lista = useLista<Solicitud, typeof SIN_FILTROS>({ ruta: "/solicitudes-flete", memoria: `nubecarga:solicitudes:${usuario.id}`, filtrosIniciales: SIN_FILTROS, ordenInicial: { clave: "numero", direccion: "desc" } });
  const [clientes, setClientes] = useState<{ id: string; razon_social: string }[]>([]);
  const [falla, setFalla] = useState<ErrorDeApi>();

  useEffect(() => {
    let vigente = true;
    pedir<{ clientes: typeof clientes }>("/solicitudes-flete/resumen")
      .then((r) => { if (vigente) setClientes(r.clientes); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const { desde, hasta } = lista.filtros;
  return (
    <div className="grid grid-cols-1 gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <Listado
        titulo="Solicitudes de flete"
        lista={lista}
        columnas={COLUMNAS}
        claveDe={(s) => s.id}
        cosa={["solicitud", "solicitudes"]}
        buscador="Número, cliente, ruta o carga"
        exportacion="/solicitudes-flete/exportacion"
        vacio={lista.hayFiltros ? "Ninguna solicitud coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay solicitudes. Registre el pedido de un cliente o créela desde una cotización aceptada."}
        acciones={puede("PROGRAMAR_VIAJES") && <EnlaceBoton tamano="chico" href={`${RUTA_SOLICITUDES}/nueva`}>Nueva solicitud</EnlaceBoton>}
        nota="Es el pedido del cliente antes de asignar unidad y conductor. Si nació de una cotización, conserva el precio acordado."
        filtros={<>
          <Selector etiqueta="Cliente" etiquetaOculta className="max-sm:w-full sm:max-w-64" value={lista.filtros.cliente} onChange={(e) => lista.filtrar({ cliente: e.target.value })}>
            <option value="">Todos los clientes</option>
            {clientes.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            {Object.entries(ESTADOS_DE_SOLICITUD).map(([codigo, e]) => <option key={codigo} value={codigo}>{e.nombre}</option>)}
          </Selector>
          {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
          <Campo compacto etiqueta="La necesita desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
          <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
        </>}
      />
    </div>
  );
}
