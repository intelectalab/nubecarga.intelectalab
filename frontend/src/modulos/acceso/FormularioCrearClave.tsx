"use client";

import { useEffect, useState, type FormEvent } from "react";
import { Boton, Campo, EnlaceBoton } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "./AvisoDeError";
import { Encabezado } from "./Encabezado";
import { LARGO_MINIMO } from "./validar";

type Enlace = { tipo: "INVITACION" | "RECUPERACION"; nombre: string; empresa: string; rol: string; correo: string };

/** El código viene después de # para que no viaje a ningún servidor dentro de la dirección. */
const leerCodigo = () => window.location.hash.slice(1);

export function FormularioCrearClave() {
  const [estado, setEstado] = useState<"revisando" | "listo" | "cargando" | "vencido" | "guardada">("revisando");
  const [enlace, setEnlace] = useState<Enlace>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [clave, setClave] = useState("");
  const [repetida, setRepetida] = useState("");
  const [errores, setErrores] = useState<{ clave?: string; repetida?: string }>({});

  useEffect(() => {
    let vigente = true;
    pedirSinSesion<Enlace>("/enlaces-acceso/consulta", { metodo: "POST", datos: { codigo: leerCodigo() } })
      .then((datos) => {
        if (!vigente) return;
        setEnlace(datos);
        setEstado("listo");
      })
      .catch((causa) => {
        if (!vigente) return;
        const error = comoErrorDeApi(causa);
        // Sin código, la API responde que falta el dato: para la persona es un enlace que no sirve.
        if (error.codigo === "ENLACE_VENCIDO" || error.codigo === "DATOS_INVALIDOS") return setEstado("vencido");
        setFalla(error);
      });
    return () => { vigente = false; };
  }, []);

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const nuevos = {
      clave: clave.length < LARGO_MINIMO ? `Tiene ${clave.length} de los ${LARGO_MINIMO} caracteres que necesita.` : undefined,
      repetida: clave !== repetida ? "No es igual a la contraseña de arriba." : undefined,
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (nuevos.clave || nuevos.repetida) return;

    setEstado("cargando");
    try {
      await pedirSinSesion("/enlaces-acceso/clave", { metodo: "POST", datos: { codigo: leerCodigo(), clave } });
      window.history.replaceState(null, "", window.location.pathname);
      setEstado("guardada");
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.codigo === "ENLACE_VENCIDO") return setEstado("vencido");
      if (error.campo === "clave") setErrores({ clave: error.message });
      else setFalla(error);
      setEstado("listo");
    }
  }

  if (estado === "revisando") {
    return falla ? (
      <>
        <Encabezado titulo="No se pudo revisar el enlace" />
        <AvisoDeError error={falla} />
        <Boton className="self-start" onClick={() => window.location.reload()}>Volver a intentar</Boton>
      </>
    ) : (
      <p role="status" className="text-gris">Revisando el enlace…</p>
    );
  }

  if (estado === "vencido") {
    return (
      <>
        <Encabezado titulo="Este enlace ya no sirve">
          Venció o ya se usó. Pida uno nuevo para crear su contraseña.
        </Encabezado>
        <EnlaceBoton href="/recuperar-contrasena" className="self-start">
          Pedir otro enlace
        </EnlaceBoton>
        <p className="mt-6 text-sm leading-relaxed text-gris">
          Si era una invitación, pídale al administrador de su empresa que se la envíe otra vez.
        </p>
      </>
    );
  }

  if (estado === "guardada") {
    return (
      <>
        <Encabezado titulo="Contraseña guardada">
          {enlace?.tipo === "INVITACION"
            ? `Ya puede ingresar con ${enlace.correo}.`
            : "Por seguridad, se cerraron las sesiones que tenía abiertas."}
        </Encabezado>
        <EnlaceBoton href="/ingresar" className="self-start">
          Ingresar
        </EnlaceBoton>
      </>
    );
  }

  return (
    <>
      {enlace?.tipo === "INVITACION" ? (
        <Encabezado titulo={`${enlace.nombre}, cree su contraseña`}>
          {enlace.empresa} le dio acceso como {enlace.rol}. Ingresará con {enlace.correo}.
        </Encabezado>
      ) : (
        <Encabezado titulo="Cree una contraseña nueva">Reemplaza a la anterior en todos sus equipos.</Encabezado>
      )}
      {falla && <AvisoDeError error={falla} />}
      <form method="post" noValidate onSubmit={enviar} className="grid gap-5">
        {/* Ayuda al gestor de contraseñas a guardarla con el correo correcto. */}
        {enlace && <input type="email" name="correo" autoComplete="username" value={enlace.correo} readOnly hidden />}
        <Campo
          etiqueta="Contraseña nueva"
          name="clave"
          type="password"
          autoComplete="new-password"
          value={clave}
          onChange={(e) => setClave(e.target.value)}
          error={errores.clave}
          ayuda={`Use ${LARGO_MINIMO} caracteres o más. Una frase corta es fácil de recordar.`}
        />
        <Campo
          etiqueta="Repita la contraseña"
          name="repetida"
          type="password"
          autoComplete="new-password"
          value={repetida}
          onChange={(e) => setRepetida(e.target.value)}
          error={errores.repetida}
        />
        <Boton type="submit" cargando={estado === "cargando" && "Guardando…"}>Guardar contraseña</Boton>
      </form>
    </>
  );
}
