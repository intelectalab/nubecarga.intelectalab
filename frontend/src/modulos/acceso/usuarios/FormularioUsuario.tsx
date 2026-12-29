"use client";

import { useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, Casilla, Selector } from "@/components/ui";
import { errorDeCorreo } from "../validar";
import type { Opciones, UsuarioConExcepciones } from "./tipos";

export type DatosDeUsuario = {
  nombre: string;
  correo: string;
  rol: string;
  todas_las_sucursales: boolean;
  sucursales: string[];
  excepciones: Record<string, boolean>;
};

type Errores = { nombre?: string; correo?: string; rol?: string; sucursales?: string };

export function FormularioUsuario({ usuario, esUsted, opciones, guardando, campoConError, alGuardar }: {
  usuario?: UsuarioConExcepciones;
  esUsted: boolean;
  opciones: Opciones;
  guardando: boolean;
  campoConError?: string;
  alGuardar: (datos: DatosDeUsuario) => void;
}) {
  const [datos, setDatos] = useState<DatosDeUsuario>(() => ({
    nombre: usuario?.nombre ?? "",
    correo: usuario?.correo ?? "",
    rol: usuario?.rol.codigo ?? "",
    todas_las_sucursales: usuario?.todas_las_sucursales ?? (opciones.puede_dar_todas && opciones.sucursales.length === 0),
    sucursales: usuario?.sucursales.map((s) => s.id) ?? [],
    // El servidor devuelve [] u objeto vacío cuando no hay ninguna.
    excepciones: { ...usuario?.excepciones },
  }));
  const [errores, setErrores] = useState<Errores>({});
  const cambiar = (cambio: Partial<DatosDeUsuario>) => setDatos((antes) => ({ ...antes, ...cambio }));

  const rol = opciones.roles.find((r) => r.codigo === datos.rol);
  const esAdministrador = datos.rol === "ADMINISTRADOR";
  const cuantas = Object.keys(datos.excepciones).length;

  function enviar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos: Errores = {
      nombre: datos.nombre.trim() ? undefined : "Escriba el nombre y apellido.",
      correo: usuario ? undefined : datos.correo.trim() ? errorDeCorreo(datos.correo) : "Escriba el correo de la persona.",
      rol: datos.rol ? undefined : "Elija un rol.",
      sucursales: datos.todas_las_sucursales || datos.sucursales.length > 0 ? undefined : "Elija al menos una sucursal, o marque todas.",
    };
    setErrores(nuevos);
    if (Object.values(nuevos).some(Boolean)) return;
    alGuardar({ ...datos, nombre: datos.nombre.trim(), correo: datos.correo.trim(), excepciones: esAdministrador ? {} : datos.excepciones });
  }

  function cambiarExcepcion(permiso: string, valor: string) {
    const excepciones = { ...datos.excepciones };
    if (valor === "") delete excepciones[permiso];
    else excepciones[permiso] = valor === "si";
    cambiar({ excepciones });
  }

  return (
    <form noValidate onSubmit={enviar} className="grid gap-5">
      <Campo etiqueta="Nombre y apellido" maxLength={120} autoComplete="off" value={datos.nombre} onChange={(e) => cambiar({ nombre: e.target.value })} error={errores.nombre} />
      <Campo
        etiqueta="Correo"
        type="email"
        maxLength={254}
        autoComplete="off"
        autoCapitalize="none"
        spellCheck={false}
        disabled={Boolean(usuario)}
        value={datos.correo}
        onChange={(e) => cambiar({ correo: e.target.value })}
        error={errores.correo ?? (campoConError === "correo" ? "Revise el correo." : undefined)}
        ayuda={usuario ? "El correo no se cambia. Si es otro, invite de nuevo a la persona." : "Ahí le llegará el enlace para crear su contraseña."}
      />

      {esUsted && <Aviso>No puede cambiar su propio rol, sucursales ni permisos. Pídalo a otro administrador.</Aviso>}

      <Selector
        etiqueta="Rol"
        disabled={esUsted}
        value={datos.rol}
        onChange={(e) => cambiar({ rol: e.target.value })}
        error={errores.rol}
        ayuda={esAdministrador ? "Tiene todos los permisos, incluido gestionar usuarios." : undefined}
      >
        <option value="" disabled>Elija un rol</option>
        {opciones.roles.map((r) => (
          <option key={r.codigo} value={r.codigo} disabled={!r.puede_darlo && r.codigo !== usuario?.rol.codigo}>
            {r.nombre}{!r.usa_panel ? " (todavía no disponible)" : !r.puede_darlo ? " (tiene permisos que usted no tiene)" : ""}
          </option>
        ))}
      </Selector>

      <fieldset disabled={esUsted} aria-describedby={errores.sucursales ? "error-sucursales" : undefined}>
        <legend className="mb-1 text-sm font-semibold">Sucursales</legend>
        <Casilla disabled={!opciones.puede_dar_todas} checked={datos.todas_las_sucursales} onChange={(e) => cambiar({ todas_las_sucursales: e.target.checked })}>
          Todas, también las que se creen después
        </Casilla>
        {!datos.todas_las_sucursales && opciones.sucursales.map((s) => (
          <Casilla
            key={s.id}
            checked={datos.sucursales.includes(s.id)}
            onChange={(e) => cambiar({ sucursales: e.target.checked ? [...datos.sucursales, s.id] : datos.sucursales.filter((x) => x !== s.id) })}
          >
            {s.nombre}
          </Casilla>
        ))}
        {opciones.sucursales.length === 0 && <p className="text-sm text-gris">Su empresa todavía no tiene sucursales registradas.</p>}
        {errores.sucursales && <p id="error-sucursales" className="mt-1 text-sm text-critico">{errores.sucursales}</p>}
      </fieldset>

      {rol && !esAdministrador && (
        <details className="rounded border border-linea">
          <summary className="min-h-11 cursor-pointer px-4 py-2.5 font-semibold">
            Excepciones de permisos{cuantas > 0 && ` (${cuantas})`}
          </summary>
          <fieldset disabled={esUsted} className="border-t border-linea px-4 pb-3">
            <legend className="sr-only">Excepciones de permisos</legend>
            <p className="py-3 text-sm text-gris">Use una excepción solo si esta persona necesita algo distinto a su rol. Los permisos marcados como delicados se avisan a los administradores.</p>
            {opciones.permisos.map((p) => {
              const segunRol = rol.permisos.includes(p.codigo);
              const valor = datos.excepciones[p.codigo];
              return (
                <div key={p.codigo} className="grid items-center gap-x-4 gap-y-1 border-t border-linea py-2.5 sm:grid-cols-[1fr_11rem]">
                  <span className="text-sm">
                    {p.nombre}
                    {p.critico && <span className="text-alerta"> (delicado)</span>}
                    {!p.puede_darlo && <span className="block text-gris">Usted no tiene este permiso.</span>}
                  </span>
                  <Selector
                    etiqueta={p.nombre}
                    etiquetaOculta
                    disabled={!p.puede_darlo}
                    value={valor === undefined ? "" : valor ? "si" : "no"}
                    onChange={(e) => cambiarExcepcion(p.codigo, e.target.value)}
                  >
                    <option value="">Según su rol: {segunRol ? "sí" : "no"}</option>
                    <option value="si">Permitir</option>
                    <option value="no">Quitar</option>
                  </Selector>
                </div>
              );
            })}
          </fieldset>
        </details>
      )}

      <Boton type="submit" className="justify-self-start" cargando={guardando && (usuario ? "Guardando…" : "Enviando…")}>
        {usuario ? "Guardar cambios" : "Enviar invitación"}
      </Boton>
    </form>
  );
}
