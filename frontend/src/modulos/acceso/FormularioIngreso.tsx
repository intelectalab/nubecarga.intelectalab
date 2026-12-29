"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Boton, Campo } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "./AvisoDeError";
import { CampoDeCodigo } from "./CampoDeCodigo";
import { Encabezado } from "./Encabezado";
import { errorDeCorreo } from "./validar";

export function FormularioIngreso() {
  const router = useRouter();
  const [enviando, setEnviando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [errores, setErrores] = useState<{ correo?: string; clave?: string }>({});
  const [faltaCodigo, setFaltaCodigo] = useState(false);
  const [codigo, setCodigo] = useState("");

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const datos = new FormData(evento.currentTarget);
    const correo = String(datos.get("correo"));
    const clave = String(datos.get("clave"));
    const nuevos = { correo: errorDeCorreo(correo), clave: clave ? undefined : "Escriba su contraseña." };
    setErrores(nuevos);
    setFalla(undefined);
    if (nuevos.correo || nuevos.clave) return;

    setEnviando(true);
    try {
      const { falta_segundo_factor } = await pedirSinSesion<{ falta_segundo_factor?: boolean }>("/sesiones", { metodo: "POST", datos: { correo, clave } });
      if (!falta_segundo_factor) return router.replace("/panel");
      setCodigo("");
      setFaltaCodigo(true);
      setEnviando(false);
    } catch (error) {
      setFalla(comoErrorDeApi(error));
      setEnviando(false);
    }
  }

  async function enviarCodigo(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    setFalla(undefined);
    setEnviando(true);
    try {
      await pedirSinSesion("/sesiones/segundo-factor", { metodo: "POST", datos: { codigo } });
      router.replace("/panel");
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      // Pasó el tiempo para escribirlo: empieza de nuevo.
      if (error.codigo === "INGRESO_VENCIDO") setFaltaCodigo(false);
      setFalla(error);
      setCodigo("");
      setEnviando(false);
    }
  }

  if (faltaCodigo) {
    return (
      <>
        <Encabezado titulo="Escriba su código">Su cuenta pide un segundo paso para comprobar que es usted.</Encabezado>
        {falla && <AvisoDeError error={falla} />}
        <form method="post" noValidate onSubmit={enviarCodigo} className="grid gap-5">
          <CampoDeCodigo valor={codigo} alCambiar={setCodigo} />
          <Boton type="submit" disabled={!codigo.trim()} cargando={enviando && "Comprobando…"}>Ingresar</Boton>
        </form>
        <button type="button" onClick={() => { setFaltaCodigo(false); setFalla(undefined); }} className="mt-5 min-h-10 self-start font-medium text-azul underline underline-offset-4">
          Volver al inicio
        </button>
        <p className="mt-8 border-t border-linea pt-5 text-sm leading-relaxed text-gris">
          ¿Perdió el celular y sus códigos de respaldo? Pídale al administrador de su empresa que le quite el segundo factor.
        </p>
      </>
    );
  }

  return (
    <>
      <Encabezado titulo="Ingrese a su empresa" />

      {falla && <AvisoDeError error={falla} />}

      {/* method="post": si se envía antes de cargar el código, la contraseña no queda en la dirección. */}
      <form method="post" noValidate onSubmit={enviar} className="grid gap-5">
        <Campo etiqueta="Correo" name="correo" type="email" autoComplete="username" autoCapitalize="none" spellCheck={false} error={errores.correo} />
        <Campo
          etiqueta="Contraseña"
          name="clave"
          type="password"
          autoComplete="current-password"
          error={errores.clave}
        />
        <Boton type="submit" cargando={enviando && "Ingresando…"}>
          Ingresar
        </Boton>
      </form>

      <Link href="/recuperar-contrasena" className="mt-5 self-start py-1 font-medium text-azul underline underline-offset-4">
        Olvidé mi contraseña
      </Link>
      <p className="mt-8 border-t border-linea pt-5 text-sm leading-relaxed text-gris">
        ¿Aún no tiene acceso? Pídale una invitación al administrador de su empresa.
      </p>
    </>
  );
}
