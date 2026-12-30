"use client";

import { useMemo, useState } from "react";
import { Aviso, Boton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { useSuperadmin } from "../sesion";
import { PanelDeInvitacion } from "./PanelDeInvitacion";
import { PanelDePersona } from "./PanelDePersona";
import { ESTADOS, ROLES, type Persona } from "./tipos";

const SIN_FILTROS = { rol: "", estado: "" };

export function PantallaEquipo() {
  const { administra } = useSuperadmin();
  if (!administra) return <Aviso tono="alerta" titulo="No tiene permiso para ver al equipo">Pídalo a un administrador del equipo.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { id } = useSuperadmin();
  const [invitando, setInvitando] = useState(false);
  const [persona, setPersona] = useState<Persona>();
  const lista = useLista<Persona, typeof SIN_FILTROS>({
    ruta: "/superadmin/equipo",
    memoria: `nubecarga:superadmin:equipo:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const columnas = useMemo<Columna<Persona>[]>(() => [
    { clave: "nombre", titulo: "Persona", ordenable: true, celda: (p) => <><span className="font-semibold">{p.nombre}</span>{p.soy_yo && <span className="text-gris"> (usted)</span>}<span className="block wrap-anywhere text-gris">{p.correo}</span></> },
    { clave: "rol", titulo: "Rol", ordenable: true, celda: (p) => p.rol.nombre },
    { clave: "acceso", titulo: "Último ingreso", ordenable: true, celda: (p) => (p.ultimo_acceso ? <time dateTime={p.ultimo_acceso} className="whitespace-nowrap tabular-nums">{fechaCompleta(p.ultimo_acceso)}</time> : "Todavía no") },
    { clave: "sesiones", titulo: "Sesiones abiertas", celda: (p) => <span className="tabular-nums">{p.sesiones}</span> },
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (p) => <><Etiqueta tono={ESTADOS[p.estado].tono}>{ESTADOS[p.estado].nombre}</Etiqueta>{p.enlace_vencido && <span className="mt-1 block text-sm text-critico">El enlace venció</span>}</> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (p) => <Boton tono="linea" tamano="chico" onClick={() => setPersona(p)} aria-label={`Gestionar a ${p.nombre}`}>Gestionar</Boton> },
  ], []);

  function terminar(mensaje: string) {
    setInvitando(false);
    setPersona(undefined);
    avisar(mensaje);
    lista.recargar();
  }

  return (
    <Listado
      titulo="Personas que entran al superadmin"
      lista={lista}
      columnas={columnas}
      claveDe={(p) => p.id}
      cosa={["persona", "personas"]}
      buscador="Nombre o correo"
      exportacion="/superadmin/equipo/exportacion"
      vacio="Nadie coincide con lo que busca. Pruebe con otro nombre o limpie los filtros."
      acciones={<Boton tamano="chico" onClick={() => setInvitando(true)}>Invitar persona</Boton>}
      nota="Todas entran con contraseña y un código de su celular. Nadie puede cambiar su propio acceso, así siempre queda un administrador."
      filtros={<>
        <Selector etiqueta="Rol" etiquetaOculta className="max-sm:w-full" value={lista.filtros.rol} onChange={(e) => lista.filtrar({ rol: e.target.value })}>
          <option value="">Todos los roles</option>
          {ROLES.map(([codigo, nombre]) => <option key={codigo} value={codigo}>{nombre}</option>)}
        </Selector>
        <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
          <option value="">Todos los estados</option>
          {Object.entries(ESTADOS).map(([codigo, { nombre }]) => <option key={codigo} value={codigo}>{nombre}</option>)}
        </Selector>
      </>}
    >
      {invitando && <PanelDeInvitacion alCerrar={() => setInvitando(false)} alTerminar={terminar} />}
      {persona && <PanelDePersona persona={persona} alCerrar={() => setPersona(undefined)} alTerminar={terminar} />}
    </Listado>
  );
}
