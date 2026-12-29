"use client";

import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Confirmacion, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "../AvisoDeError";
import { FormularioUsuario, type DatosDeUsuario } from "./FormularioUsuario";
import type { Opciones, UsuarioConExcepciones } from "./tipos";

type Vista = "datos" | "suspender" | "reactivar" | "sesiones" | "factor";

/** Invita a una persona o abre a una que ya existe, con todo lo que se puede hacer sobre ella. */
export function PanelDeUsuario({ id, opciones, alCerrar, alTerminar }: {
  id?: string;
  opciones: Opciones;
  alCerrar: () => void;
  alTerminar: (mensaje: string) => void;
}) {
  const { usuario: yo } = useSesion();
  const [usuario, setUsuario] = useState<UsuarioConExcepciones>();
  const [vista, setVista] = useState<Vista>("datos");
  const [enCurso, setEnCurso] = useState<"guardar" | "reenviar" | "confirmar">();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const ruta = `/usuarios/${id}`;

  useEffect(() => {
    if (!id) return;
    let vigente = true;
    pedir<UsuarioConExcepciones>(`/usuarios/${id}`)
      .then((u) => { if (vigente) setUsuario(u); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id]);

  async function hacer(cual: typeof enCurso, accion: () => Promise<string>) {
    setEnCurso(cual);
    setFalla(undefined);
    try {
      alTerminar(await accion());
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setEnCurso(undefined);
    }
  }

  const guardar = (datos: DatosDeUsuario) => hacer("guardar", async () => {
    if (id) {
      // El correo es la identidad de la persona: no se cambia.
      await pedir(ruta, { metodo: "PUT", datos: { ...datos, correo: undefined } });
      return `Se guardaron los cambios de ${datos.nombre}.`;
    }
    await pedir("/usuarios", { metodo: "POST", datos });
    return `Enviamos la invitación a ${datos.correo}. El enlace vence en 7 días.`;
  });

  function cambiarVista(nueva: Vista) {
    setFalla(undefined);
    setVista(nueva);
  }

  const nombre = usuario?.nombre ?? "";
  const esUsted = usuario?.id === yo.id;
  const confirmar = {
    procesando: enCurso === "confirmar",
    alCancelar: () => cambiarVista("datos"),
  };

  return (
    <Dialogo titulo={id ? nombre || "Usuario" : "Invitar usuario"} lateral alCerrar={alCerrar} bloqueado={Boolean(enCurso)}>
      {falla && <AvisoDeError error={falla} />}
      {id && !usuario && !falla && <p role="status" className="text-gris">Cargando…</p>}

      {/* Al confirmar se oculta, no se quita: si cancela, encuentra lo que ya había escrito. */}
      {(!id || usuario) && (
        <div hidden={vista !== "datos"}>
          <FormularioUsuario usuario={usuario} esUsted={esUsted} opciones={opciones} guardando={enCurso === "guardar"} campoConError={falla?.campo ?? undefined} alGuardar={guardar} />
          {usuario && (
            <section className="mt-8 border-t border-linea pt-5">
              <h3 className="font-bold">Acceso de {nombre}</h3>
              <div className="mt-3 flex flex-wrap gap-2">
                {usuario.estado === "INVITADO" && (
                  <Boton tono="linea" tamano="chico" cargando={enCurso === "reenviar" && "Enviando…"} onClick={() => hacer("reenviar", async () => {
                    await pedir(`${ruta}/invitacion`, { metodo: "POST" });
                    return `Enviamos otra invitación a ${usuario.correo}. El enlace anterior ya no sirve.`;
                  })}>
                    Reenviar invitación
                  </Boton>
                )}
                {usuario.estado === "ACTIVO" && (
                  <Boton tono="linea" tamano="chico" disabled={usuario.sesiones_abiertas === 0} onClick={() => cambiarVista("sesiones")}>
                    {usuario.sesiones_abiertas === 0 ? "Sin sesiones abiertas" : `Cerrar sesiones (${usuario.sesiones_abiertas})`}
                  </Boton>
                )}
                {usuario.segundo_factor && (
                  <Boton tono="linea" tamano="chico" disabled={esUsted} onClick={() => cambiarVista("factor")}>Quitar segundo factor</Boton>
                )}
                {usuario.estado === "SUSPENDIDO"
                  ? <Boton tono="linea" tamano="chico" onClick={() => cambiarVista("reactivar")}>Reactivar</Boton>
                  : <Boton tono="linea" tamano="chico" disabled={esUsted} onClick={() => cambiarVista("suspender")}>Suspender</Boton>}
              </div>
              {esUsted && <p className="mt-3 text-sm text-gris">No puede suspenderse a sí mismo. Pídalo a otro administrador.{usuario.segundo_factor && " Su segundo factor se desactiva desde «Mi cuenta»."}</p>}
            </section>
          )}
        </div>
      )}

      {usuario && vista === "suspender" && (
        <Confirmacion {...confirmar} peligro accion="Suspender" enCurso="Suspendiendo…" alConfirmar={() => hacer("confirmar", async () => {
          await pedir(`${ruta}/suspension`, { metodo: "POST" });
          return `${nombre} quedó sin acceso y se cerraron sus sesiones.`;
        })}>
          <p className="font-semibold">¿Suspender a {nombre}?</p>
          <p>Se cerrarán sus sesiones en este momento y no podrá volver a entrar. Lo que ya registró se conserva y puede reactivar su acceso cuando quiera.</p>
        </Confirmacion>
      )}
      {usuario && vista === "reactivar" && (
        <Confirmacion {...confirmar} accion="Reactivar" enCurso="Reactivando…" alConfirmar={() => hacer("confirmar", async () => {
          await pedir(`${ruta}/suspension`, { metodo: "DELETE" });
          return `${nombre} recuperó su acceso.`;
        })}>
          <p className="font-semibold">¿Reactivar a {nombre}?</p>
          <p>Recuperará el mismo rol, sucursales y permisos. Si nunca creó su contraseña, le enviaremos otra invitación.</p>
        </Confirmacion>
      )}
      {usuario && vista === "factor" && (
        <Confirmacion {...confirmar} peligro accion="Quitar" enCurso="Quitando…" alConfirmar={() => hacer("confirmar", async () => {
          await pedir(`${ruta}/segundo-factor`, { metodo: "DELETE" });
          return `${nombre} ya no usa segundo factor. Le avisamos por correo.`;
        })}>
          <p className="font-semibold">¿Quitar el segundo factor de {nombre}?</p>
          <p>Desde ahora entrará solo con su contraseña: si alguien la conoce, podrá usar su cuenta. Se cerrarán sus sesiones y podrá activarlo otra vez cuando quiera.</p>
          <p>Hágalo solo si está seguro de que se lo pidió esa persona, por ejemplo porque perdió el celular.</p>
        </Confirmacion>
      )}
      {usuario && vista === "sesiones" && (
        <Confirmacion {...confirmar} accion="Cerrar sesiones" enCurso="Cerrando…" alConfirmar={() => hacer("confirmar", async () => {
          const { cerradas } = await pedir<{ cerradas: number }>(`${ruta}/sesiones`, { metodo: "DELETE" });
          return cerradas === 1 ? `Se cerró 1 sesión de ${nombre}.` : `Se cerraron ${cerradas} sesiones de ${nombre}.`;
        })}>
          <p className="font-semibold">¿Cerrar las sesiones de {nombre}?</p>
          <p>{esUsted ? "También se cerrará esta: tendrá que ingresar de nuevo." : "Saldrá de todos sus equipos, pero podrá volver a ingresar con su contraseña."}</p>
        </Confirmacion>
      )}
    </Dialogo>
  );
}
