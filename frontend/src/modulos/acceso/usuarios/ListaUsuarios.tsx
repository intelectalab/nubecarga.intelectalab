"use client";

import { useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Buscador, Etiqueta, Paginacion, Selector, Tabla, Tarjeta, type Columna } from "@/components/ui";
import { comoErrorDeApi, descargar, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta, haceCuanto } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { AvisoDeError } from "../AvisoDeError";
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
  const [exportando, setExportando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function exportar() {
    setExportando(true);
    setFalla(undefined);
    try {
      await descargar(`/usuarios/exportacion?${lista.consulta}`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setExportando(false);
    }
  }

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
    <Tarjeta>
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-linea px-4 py-3">
        <h2 className="font-bold">Usuarios de la empresa</h2>
        <div className="flex flex-wrap gap-2">
          <Boton tono="linea" tamano="chico" onClick={exportar} cargando={exportando && "Preparando…"} disabled={!lista.meta?.total}>Exportar a Excel</Boton>
          <Boton tamano="chico" disabled={!opciones} onClick={() => abrir("nuevo")}>Invitar usuario</Boton>
        </div>
      </div>

      <div className="flex flex-wrap gap-2 border-b border-linea px-4 py-3">
        <Buscador etiqueta="Buscar por nombre o correo" valor={lista.buscar} alBuscar={lista.escribir} className="w-full sm:w-64" />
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
        {lista.hayFiltros && <Boton tono="linea" tamano="chico" onClick={lista.limpiar}>Limpiar filtros</Boton>}
      </div>

      {hecho && <Aviso tono="ok" className="m-4">{hecho}</Aviso>}
      {falla && <div className="px-4 pt-4"><AvisoDeError error={falla} /></div>}

      {lista.error && !lista.cargando ? (
        <div className="p-4">
          <AvisoDeError error={lista.error} />
          <Boton tono="linea" tamano="chico" onClick={lista.recargar}>Volver a intentar</Boton>
        </div>
      ) : (
        <>
          <Tabla
            descripcion="Usuarios de la empresa"
            columnas={columnas}
            filas={lista.filas}
            claveDe={(u) => u.id}
            orden={lista.orden}
            alOrdenar={lista.ordenar}
            cargando={lista.cargando}
            vacio="Ningún usuario coincide con lo que busca. Pruebe con otro nombre o limpie los filtros."
          />
          {lista.meta && <Paginacion meta={lista.meta} cosa={["usuario", "usuarios"]} alIr={lista.irA} alCambiarTamano={lista.cambiarPorPagina} />}
        </>
      )}
      <p className="border-t border-linea px-4 py-3 text-sm text-gris">
        El segundo factor se podrá activar pronto. Los conductores entrarán por su app y los clientes por su portal cuando existan.
      </p>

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
    </Tarjeta>
  );
}
