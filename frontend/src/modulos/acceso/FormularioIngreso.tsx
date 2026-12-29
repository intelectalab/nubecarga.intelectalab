"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Boton, Campo } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "./AvisoDeError";
import { Encabezado } from "./Encabezado";
import { errorDeCorreo } from "./validar";

export function FormularioIngreso() {
  const router = useRouter();
  const [enviando, setEnviando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [errores, setErrores] = useState<{ correo?: string; clave?: string }>({});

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
      await pedirSinSesion("/sesiones", { metodo: "POST", datos: { correo, clave } });
      router.replace("/panel");
    } catch (error) {
      setFalla(comoErrorDeApi(error));
      setEnviando(false);
    }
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
