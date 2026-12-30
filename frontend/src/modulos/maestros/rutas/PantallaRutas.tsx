"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { useLista } from "@/lib/useLista";
import { lugares, useUbigeos } from "@/lib/useUbigeos";
import { PanelDeRuta } from "./PanelDeRuta";
import { ESTADOS, km, kmVirtuales, porCarretera, type Ruta } from "./tipos";

const SIN_FILTROS = { origen: "", destino: "", estado: "" };

export function PantallaRutas() {
  const { puede } = useSesion();
  if (!puede("VER_RUTAS")) return <Aviso tono="alerta" titulo="No tiene permiso para ver las rutas">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const { ubigeos } = useUbigeos();
  const lista = useLista<Ruta, typeof SIN_FILTROS>({
    ruta: "/rutas",
    memoria: `nubecarga:rutas:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const [resumen, setResumen] = useState<{ activas: number; inactivas: number; con_tramo: number }>();
  const [tarifas, setTarifas] = useState<{ rutas: number; rutas_sin_tarifa: number }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const veTarifas = puede("VER_TARIFAS");
  const [registrando, setRegistrando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<{ activas: number; inactivas: number; con_tramo: number }>("/rutas/resumen")
      .then((r) => { if (vigente) { setResumen(r); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    if (veTarifas) pedir<{ rutas: number; rutas_sin_tarifa: number }>("/tarifas/resumen").then((r) => { if (vigente) setTarifas(r); }).catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta, veTarifas]);

  const lugar = (l: Ruta["origen"]) => <>{l.distrito}<span className="block text-gris">{l.departamento}</span></>;
  const columnas: Columna<Ruta>[] = [
    { clave: "nombre", titulo: "Ruta", ordenable: true, celda: (r) => <Link href={`/panel/tarifario/rutas/${r.id}`} className="font-semibold text-azul hover:underline">{r.nombre}</Link> },
    { clave: "origen", titulo: "Origen", ordenable: true, celda: (r) => lugar(r.origen) },
    { clave: "destino", titulo: "Destino", ordenable: true, celda: (r) => lugar(r.destino) },
    { clave: "km", titulo: "Km reales", ordenable: true, celda: (r) => <span className="whitespace-nowrap tabular-nums">{km(r.km_reales)}</span> },
    { clave: "tramo", titulo: "Tramo oficial", ordenable: true, celda: (r) => r.tramo ? <span title={`Por ${porCarretera(r.tramo)}`}>{r.tramo.destino}<span className="block whitespace-nowrap text-gris tabular-nums">{kmVirtuales(r.tramo.km_virtual)} virtuales</span></span> : <span className="text-gris">Sin tramo</span> },
    ...(veTarifas ? [{ clave: "tarifas", titulo: "Tarifas", celda: (r: Ruta) => r.tarifas ? <span className="whitespace-nowrap">{r.tarifas} {r.tarifas === 1 ? "vigente" : "vigentes"}</span> : <Etiqueta tono="alerta">Sin tarifa</Etiqueta> }] : []),
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (r) => <Etiqueta tono={ESTADOS[r.estado].tono}>{ESTADOS[r.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (r) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/panel/tarifario/rutas/${r.id}`} aria-label={`Ver la ficha de ${r.nombre}`}>Ver ficha</EnlaceBoton> },
  ];
  const departamentos = lugares(ubigeos, 2).map((d) => <option key={d.codigo} value={d.codigo}>{d.nombre}</option>);

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-3">
        <Indicador titulo="Rutas activas" valor={resumen?.activas ?? "…"} detalle={resumen ? `${resumen.inactivas} ${resumen.inactivas === 1 ? "inactiva" : "inactivas"}` : ""} />
        <Indicador titulo="Con tramo oficial" valor={resumen?.con_tramo ?? "…"} detalle="de las activas" />
        {veTarifas && <Indicador titulo="Con tarifa vigente" valor={tarifas ? tarifas.rutas - tarifas.rutas_sin_tarifa : "…"} detalle="de las activas" />}
      </dl>
      <Listado
        titulo="Rutas de la empresa"
        lista={lista}
        columnas={columnas}
        claveDe={(r) => r.id}
        cosa={["ruta", "rutas"]}
        buscador="Nombre, origen o destino"
        exportacion="/rutas/exportacion"
        vacio={lista.hayFiltros ? "Ninguna ruta coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : `Todavía no hay rutas.${puede("GESTIONAR_RUTAS") ? " Registre la primera con su origen y su destino." : ""}`}
        acciones={puede("GESTIONAR_RUTAS") && <Boton tamano="chico" onClick={() => setRegistrando(true)}>Registrar ruta</Boton>}
        nota="Los kilómetros reales son la distancia de carretera. Los virtuales los fija el MTC para la detracción."
        filtros={<>
          <Selector etiqueta="Origen" etiquetaOculta className="max-sm:w-full" value={lista.filtros.origen} onChange={(e) => lista.filtrar({ origen: e.target.value })}>
            <option value="">Cualquier origen</option>
            {departamentos}
          </Selector>
          <Selector etiqueta="Destino" etiquetaOculta className="max-sm:w-full" value={lista.filtros.destino} onChange={(e) => lista.filtrar({ destino: e.target.value })}>
            <option value="">Cualquier destino</option>
            {departamentos}
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="ACTIVO">Activas</option>
            <option value="INACTIVO">Inactivas</option>
          </Selector>
        </>}
      >
        {registrando && <PanelDeRuta alCerrar={() => setRegistrando(false)} alTerminar={(mensaje) => { setRegistrando(false); avisar(mensaje); setVuelta((v) => v + 1); lista.recargar(); }} />}
      </Listado>
    </div>
  );
}
