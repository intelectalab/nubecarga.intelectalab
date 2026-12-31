"use client";

import { useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Listado, type Columna } from "@/components/ui";
import { useLista } from "@/lib/useLista";
import { avisar } from "@/lib/avisos";
import { VentanaDeSucursal, type Sucursal } from "./VentanaDeSucursal";

const SIN_FILTROS = {};

export function PantallaSucursales() {
  const { esAdministrador } = useSesion();
  if (!esAdministrador) return <Aviso tono="alerta" titulo="Solo un administrador puede ver las sucursales">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario } = useSesion();
  const lista = useLista<Sucursal, Record<string, string>>({
    ruta: "/sucursales",
    memoria: `nubecarga:sucursales:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const [abierta, setAbierta] = useState<Sucursal | "nueva">();
  const puedeCambiar = usuario.todas_las_sucursales;

  function abrir(cual: Sucursal | "nueva") {
    setAbierta(cual);
  }

  const columnas: Columna<Sucursal>[] = [
    { clave: "nombre", titulo: "Sucursal", ordenable: true, celda: (s) => <span className="font-semibold">{s.nombre}</span> },
    { clave: "direccion", titulo: "Dirección", ordenable: true, celda: (s) => s.direccion ?? <span className="text-gris">Sin dirección</span> },
    { clave: "codigo", titulo: "Código de SUNAT", celda: (s) => s.codigo_sunat ? <span className="tabular-nums">{s.codigo_sunat}</span> : <span className="text-gris">Sin código</span> },
    { clave: "personas", titulo: "Personas asignadas", ordenable: true, celda: (s) => <span className="tabular-nums">{s.personas}</span> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (s) => <Boton tono="linea" tamano="chico" disabled={!puedeCambiar} aria-label={`Editar ${s.nombre}`} onClick={() => abrir(s)}>Editar</Boton> },
  ];

  return (
    <Listado
      titulo="Bases de operación"
      lista={lista}
      columnas={columnas}
      claveDe={(s) => s.id}
      cosa={["sucursal", "sucursales"]}
      buscador="Buscar por nombre o dirección"
      exportacion="/sucursales/exportacion"
      vacio={lista.hayFiltros ? "Ninguna sucursal coincide con lo que busca." : "Todavía no hay sucursales. Cree la primera, por ejemplo «Lima»."}
      acciones={<Boton tamano="chico" disabled={!puedeCambiar} onClick={() => abrir("nueva")}>Crear sucursal</Boton>}
      nota={<>
        {!puedeCambiar && "Usted ve solo sus sucursales. Para cambiarlas necesita acceso a todas. "}
        Las personas con acceso a todas las sucursales no se cuentan en cada una. Los viajes, vehículos y cajas se asociarán a una sucursal cuando existan esos módulos.
      </>}
    >
      {abierta && (
        <VentanaDeSucursal
          sucursal={abierta === "nueva" ? undefined : abierta}
          alCerrar={() => setAbierta(undefined)}
          alTerminar={(mensaje) => { setAbierta(undefined); avisar(mensaje); lista.recargar(); }}
        />
      )}
    </Listado>
  );
}
