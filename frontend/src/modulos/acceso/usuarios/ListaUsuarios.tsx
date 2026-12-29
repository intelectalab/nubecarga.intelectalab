"use client";

import { useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { fechaCompleta, haceCuanto } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { PanelDeUsuario } from "./PanelDeUsuario";
import { ESTADOS, type Opciones, type Usuario } from "./tipos";

const SIN_FILTROS = { rol: "", sucursal: "", estado: "", acceso: "" };

export function ListaUsuarios({ opciones, alCambiar }: { opciones?: Opciones; alCambiar: () => void }) {
  const { usuario: yo } = useSesion();
  const lista = useLista<Usuario, typeof SIN_FILTROS>({
    ruta: "/usuarios",
    memoria: `nubecarga:usuarios:${yo.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  /** «nuevo» invita; un id abre a esa persona. */
  const [abierto, setAbierto] = useState<string>();
  const [hecho, setHecho] = useState<string>();

  function abrir(id: string) {
    setHecho(undefined);
    setAbierto(id);
  }

  const columnas: Columna<Usuario>[] = [
    { clave: "nombre", titulo: "Usuario", ordenable: true, celda: (u) => <span className="font-semibold">{u.nombre}{u.id === yo.id && <span className="font-normal text-gris"> (usted)</span>}</span> },
    { clave: "correo", titulo: "Correo", ordenable: true, celda: (u) => u.correo },
    { clave: "rol", titulo: "Rol", ordenable: true, celda: (u) => <Etiqueta tono="info">{u.rol.nombre}</Etiqueta> },
    { clave: "sucursal", titulo: "Sucursal", celda: (u) => (u.todas_las_sucursales ? "Todas" : u.sucursales.map((s) => s.nombre).join(", ")) },
    { clave: "ultimo_acceso", titulo: "Último acceso", ordenable: true, celda: (u) => (u.ultimo_acceso ? <time dateTime={u.ultimo_acceso} title={fechaCompleta(u.ultimo_acceso)}>{haceCuanto(u.ultimo_acceso)}</time> : <span className="text-gris">Nunca</span>) },
    { clave: "segundo_factor", titulo: "Segundo factor", celda: (u) => (u.segundo_factor ? "Activo" : <span className="text-gris">Sin activar</span>) },
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (u) => <Etiqueta tono={ESTADOS[u.estado].tono}>{ESTADOS[u.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (u) => <Boton tono="linea" tamano="chico" disabled={!opciones} aria-label={`Editar a ${u.nombre}`} onClick={() => abrir(u.id)}>Editar</Boton> },
  ];

  return (
    <Listado
      titulo="Usuarios de la empresa"
      lista={lista}
      columnas={columnas}
      claveDe={(u) => u.id}
      cosa={["usuario", "usuarios"]}
      buscador="Buscar por nombre o correo"
      exportacion="/usuarios/exportacion"
      vacio="Ningún usuario coincide con lo que busca. Pruebe con otro nombre o limpie los filtros."
      hecho={hecho}
      acciones={<Boton tamano="chico" disabled={!opciones} onClick={() => abrir("nuevo")}>Invitar usuario</Boton>}
      nota="Cada persona activa su segundo factor desde «Mi cuenta». Los conductores entrarán por su app y los clientes por su portal cuando existan."
      filtros={<>
        <Selector etiqueta="Rol" etiquetaOculta className="max-sm:w-full" value={lista.filtros.rol} onChange={(e) => lista.filtrar({ rol: e.target.value })}>
          <option value="">Todos los roles</option>
          {opciones?.roles.map((r) => <option key={r.codigo} value={r.codigo}>{r.nombre}</option>)}
        </Selector>
        {opciones && opciones.sucursales.length > 0 && (
          <Selector etiqueta="Sucursal" etiquetaOculta className="max-sm:w-full" value={lista.filtros.sucursal} onChange={(e) => lista.filtrar({ sucursal: e.target.value })}>
            <option value="">Todas las sucursales</option>
            {opciones.sucursales.map((s) => <option key={s.id} value={s.id}>{s.nombre}</option>)}
          </Selector>
        )}
        <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
          <option value="">Todos los estados</option>
          {Object.entries(ESTADOS).map(([codigo, { nombre }]) => <option key={codigo} value={codigo}>{nombre}</option>)}
        </Selector>
        <Selector etiqueta="Último acceso" etiquetaOculta className="max-sm:w-full" value={lista.filtros.acceso} onChange={(e) => lista.filtrar({ acceso: e.target.value })}>
          <option value="">Cualquier acceso</option>
          <option value="HOY">Entraron hoy</option>
          <option value="SEMANA">Últimos 7 días</option>
          <option value="INACTIVO">Sin entrar hace más de 30 días</option>
          <option value="NUNCA">Nunca entraron</option>
        </Selector>
      </>}
    >
      {abierto && opciones && (
        <PanelDeUsuario
          key={abierto}
          id={abierto === "nuevo" ? undefined : abierto}
          opciones={opciones}
          alCerrar={() => setAbierto(undefined)}
          alTerminar={(mensaje) => {
            setAbierto(undefined);
            setHecho(mensaje);
            lista.recargar();
            alCambiar();
          }}
        />
      )}
    </Listado>
  );
}
