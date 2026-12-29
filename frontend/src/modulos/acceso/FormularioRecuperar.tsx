"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { Boton, Campo } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "./AvisoDeError";
import { Encabezado } from "./Encabezado";
import { errorDeCorreo } from "./validar";

export function FormularioRecuperar() {
  const [estado, setEstado] = useState<"listo" | "cargando" | "enviado">("listo");
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [error, setError] = useState<string>();

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const correo = String(new FormData(evento.currentTarget).get("correo"));
    const nuevo = errorDeCorreo(correo);
    setError(nuevo);
    setFalla(undefined);
    if (nuevo) return;

    setEstado("cargando");
    try {
      await pedirSinSesion("/recuperaciones", { metodo: "POST", datos: { correo } });
      setEstado("enviado");
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setEstado("listo");
    }
  }

  const volver = (
    <Link href="/ingresar" className="mt-6 self-start py-1 font-medium text-azul underline underline-offset-4">
      Volver al ingreso
    </Link>
  );

  if (estado === "enviado") {
    return (
      <>
        {/* El mismo mensaje exista o no la cuenta: así nadie averigua qué correos están registrados. */}
        <Encabezado titulo="Revise su correo">
          Si ese correo tiene una cuenta, le llegará un enlace para crear otra contraseña. Vence en 60 minutos y sirve una sola vez.
        </Encabezado>
        <p className="text-sm leading-relaxed text-gris">
          ¿No llegó? Mire en correo no deseado o confirme con el administrador de su empresa qué correo registró.
        </p>
        <Boton tono="linea" className="mt-6 self-start" onClick={() => setEstado("listo")}>Usar otro correo</Boton>
        {volver}
      </>
    );
  }

  return (
    <>
      <Encabezado titulo="Recupere su contraseña">
        Escriba el correo con el que ingresa y le enviaremos un enlace para crear otra.
      </Encabezado>
      {falla && <AvisoDeError error={falla} />}
      <form method="post" noValidate onSubmit={enviar} className="grid gap-5">
        <Campo etiqueta="Correo" name="correo" type="email" autoComplete="username" autoCapitalize="none" spellCheck={false} error={error} />
        <Boton type="submit" cargando={estado === "cargando" && "Enviando…"}>Enviar enlace</Boton>
      </form>
      {volver}
    </>
  );
}
