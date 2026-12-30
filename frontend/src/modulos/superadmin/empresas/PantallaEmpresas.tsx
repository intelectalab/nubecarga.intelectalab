"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { useSuperadmin } from "../sesion";
import { PanelDeEmpresa } from "./PanelDeEmpresa";
import { ESTADOS, type Empresa } from "./tipos";

const SIN_FILTROS = { estado: "" };

const COLUMNAS: Columna<Empresa>[] = [
  { clave: "nombre", titulo: "Empresa", ordenable: true, celda: (e) => <Link href={`/superadmin/empresas/${e.id}`} className="font-semibold text-azul hover:underline">{e.razon_social}</Link> },
  { clave: "ruc", titulo: "RUC", celda: (e) => <span className="tabular-nums">{e.ruc}</span> },
  { clave: "usuarios", titulo: "Usuarios", ordenable: true, celda: (e) => <span className="tabular-nums">{e.usuarios}</span> },
  { clave: "unidades", titulo: "Unidades", ordenable: true, celda: (e) => <span className="tabular-nums">{e.unidades}</span> },
  { clave: "alta", titulo: "Fecha de alta", ordenable: true, celda: (e) => <time dateTime={e.alta} className="whitespace-nowrap tabular-nums">{fechaCompleta(e.alta)}</time> },
  { clave: "estado", titulo: "Estado", ordenable: true, celda: (e) => <Etiqueta tono={ESTADOS[e.estado].tono}>{ESTADOS[e.estado].nombre}</Etiqueta> },
  { clave: "acciones", titulo: "Acciones", acciones: true, celda: (e) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/superadmin/empresas/${e.id}`} aria-label={`Ver la ficha de ${e.razon_social}`}>Ver ficha</EnlaceBoton> },
];

export function PantallaEmpresas() {
  const { id } = useSuperadmin();
  const lista = useLista<Empresa, typeof SIN_FILTROS>({
    ruta: "/superadmin/empresas",
    memoria: `nubecarga:superadmin:empresas:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const [resumen, setResumen] = useState<{ activas: number; suspendidas: number; nuevas: number }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [creando, setCreando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<NonNullable<typeof resumen>>("/superadmin/empresas/resumen")
      .then((r) => { if (vigente) { setResumen(r); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Indicador titulo="Activas" valor={resumen?.activas ?? "…"} detalle="pueden ingresar" tono="ok" />
        <Indicador titulo="Suspendidas" valor={resumen?.suspendidas ?? "…"} detalle="sin acceso" tono="critico" />
        <Indicador titulo="Nuevas este mes" valor={resumen?.nuevas ?? "…"} detalle="por fecha de alta" />
      </dl>
      <Listado
        titulo="Empresas clientes"
        lista={lista}
        columnas={COLUMNAS}
        claveDe={(e) => e.id}
        cosa={["empresa", "empresas"]}
        buscador="Nombre o RUC"
        exportacion="/superadmin/empresas/exportacion"
        vacio={lista.hayFiltros ? "Ninguna empresa coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay empresas. Cree la primera con su RUC."}
        acciones={<Boton tamano="chico" onClick={() => setCreando(true)}>Crear empresa</Boton>}
        nota="Aquí no se ven los viajes, las tarifas ni los clientes de cada empresa: el superadmin no tiene acceso a esos datos."
        filtros={
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="ACTIVO">Activas</option>
            <option value="SUSPENDIDO">Suspendidas</option>
          </Selector>
        }
      >
        {creando && <PanelDeEmpresa alCerrar={() => setCreando(false)} alTerminar={(_, mensaje) => { setCreando(false); avisar(mensaje); setVuelta((v) => v + 1); lista.recargar(); }} />}
      </Listado>
    </div>
  );
}
