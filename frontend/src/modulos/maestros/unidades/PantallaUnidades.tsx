"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { useLista } from "@/lib/useLista";
import { PanelDeUnidad } from "./PanelDeUnidad";
import { ESTADOS, kilos, marcaYModelo, nombreDeTipo, TIPOS, type Unidad } from "./tipos";
import { useCatalogos } from "./useCatalogos";

const SIN_FILTROS = { tipo: "", configuracion: "", carroceria: "", estado: "" };

type Resumen = { tractos: number; camiones: number; carretas: number; inactivas: number; por_carroceria: { nombre: string; cuantas: number }[] };

/** Depende de un módulo que aún no existe. */
const PENDIENTE = <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">Aún no disponible</span></span>;

const cuantos = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`;

export function PantallaUnidades() {
  const { puede } = useSesion();
  if (!puede("VER_UNIDADES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver las unidades">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const gestiona = puede("GESTIONAR_UNIDADES");
  const { catalogos } = useCatalogos();
  const lista = useLista<Unidad, typeof SIN_FILTROS>({
    ruta: "/unidades",
    memoria: `nubecarga:unidades:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "placa", direccion: "asc" },
  });
  const [resumen, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [registrando, setRegistrando] = useState(false);
  const [hecho, setHecho] = useState<string>();

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/unidades/resumen")
      .then((r) => { if (vigente) { setResumen(r); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  const columnas: Columna<Unidad>[] = [
    { clave: "placa", titulo: "Placa", ordenable: true, celda: (u) => (
      <>
        <Link href={`/panel/unidades/${u.id}`} className="font-semibold whitespace-nowrap text-azul hover:underline">{u.placa}</Link>
        {marcaYModelo(u) && <span className="block text-gris">{marcaYModelo(u)}</span>}
      </>
    ) },
    { clave: "tipo", titulo: "Tipo", ordenable: true, celda: nombreDeTipo },
    { clave: "configuracion", titulo: "Configuración", ordenable: true, celda: (u) => u.configuracion },
    { clave: "carga_util", titulo: "Carga útil", ordenable: true, celda: (u) => u.carga_util_kg === null ? <span className="text-gris">Según carreta</span> : <span className="whitespace-nowrap tabular-nums">{kilos(u.carga_util_kg)}</span> },
    { clave: "kilometraje", titulo: "Kilometraje", celda: () => PENDIENTE },
    { clave: "costo_km", titulo: "Costo por km", celda: () => PENDIENTE },
    { clave: "anio", titulo: "Año", ordenable: true, celda: (u) => u.anio ?? <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">Sin registrar</span></span> },
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (u) => <Etiqueta tono={ESTADOS[u.estado].tono}>{ESTADOS[u.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (u) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/panel/unidades/${u.id}`} aria-label={`Ver la ficha de ${u.placa}`}>Ver ficha</EnlaceBoton> },
  ];
  const configuraciones = catalogos?.configuraciones.filter((c) => !lista.filtros.tipo || c.tipo === lista.filtros.tipo) ?? [];

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Unidades motorizadas" valor={resumen ? resumen.tractos + resumen.camiones : "…"} detalle={resumen ? `${cuantos(resumen.tractos, "tracto", "tractos")}, ${cuantos(resumen.camiones, "camión", "camiones")}` : ""} />
        <Indicador titulo="Carretas" valor={resumen?.carretas ?? "…"} detalle={resumen ? resumen.por_carroceria.map((c) => `${c.cuantas} ${c.nombre.toLowerCase()}`).join(", ") || "Ninguna activa" : ""} />
        <Indicador titulo="Disponibles hoy" valor="—" detalle="Aún no disponible" tono="ok" />
        <Indicador titulo="Costo por km promedio" valor="—" detalle="Aún no disponible" />
      </dl>
      <Listado
        titulo="Unidades de la empresa"
        lista={lista}
        columnas={columnas}
        claveDe={(u) => u.id}
        cosa={["unidad", "unidades"]}
        buscador="Placa, marca o modelo"
        exportacion="/unidades/exportacion"
        vacio={lista.hayFiltros ? "Ninguna unidad coincide con lo que busca. Pruebe con otra placa o limpie los filtros." : gestiona ? "Todavía no hay unidades. Registre la primera con su placa." : "Todavía no hay unidades registradas."}
        hecho={hecho}
        acciones={gestiona && <Boton tamano="chico" onClick={() => { setHecho(undefined); setRegistrando(true); }}>Registrar unidad</Boton>}
        nota="El tracto y la carreta son unidades separadas, con placa propia. Kilometraje, costo por km y disponibilidad se llenarán cuando existan los viajes, el combustible y el taller."
        filtros={<>
          <Selector etiqueta="Tipo" etiquetaOculta className="max-sm:w-full" value={lista.filtros.tipo} onChange={(e) => lista.filtrar({ tipo: e.target.value, configuracion: "", carroceria: "" })}>
            <option value="">Todos los tipos</option>
            {Object.entries(TIPOS).map(([codigo, nombre]) => <option key={codigo} value={codigo}>{nombre}</option>)}
          </Selector>
          <Selector etiqueta="Configuración" etiquetaOculta className="max-sm:w-full" value={lista.filtros.configuracion} onChange={(e) => lista.filtrar({ configuracion: e.target.value })}>
            <option value="">Configuración</option>
            {configuraciones.map((c) => <option key={c.codigo} value={c.codigo}>{c.codigo}</option>)}
          </Selector>
          {lista.filtros.tipo === "CARRETA" && (
            <Selector etiqueta="Carrocería" etiquetaOculta className="max-sm:w-full" value={lista.filtros.carroceria} onChange={(e) => lista.filtrar({ carroceria: e.target.value })}>
              <option value="">Carrocería</option>
              {catalogos?.carrocerias.map((c) => <option key={c.codigo} value={c.codigo}>{c.nombre}</option>)}
            </Selector>
          )}
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="ACTIVO">Activas</option>
            <option value="INACTIVO">Inactivas</option>
          </Selector>
        </>}
      >
        {registrando && (
          <PanelDeUnidad
            alCerrar={() => setRegistrando(false)}
            alTerminar={(mensaje) => { setRegistrando(false); setHecho(mensaje); setVuelta((v) => v + 1); lista.recargar(); }}
          />
        )}
      </Listado>
    </div>
  );
}
