"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Boton, Campo } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { CampoDeCodigo } from "@/modulos/acceso/CampoDeCodigo";
import { Encabezado } from "@/modulos/acceso/Encabezado";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import { destinoPendiente } from "../sesion";

export function IngresoDeSuperadmin() {
  const router = useRouter();
  const [paso, setPaso] = useState<"clave" | "codigo">("clave");
  const [codigo, setCodigo] = useState("");
  const [errores, setErrores] = useState<{ correo?: string; clave?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);

  async function enviarClave(evento: FormEvent<HTMLFormElement>) {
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
      await pedirSinSesion("/superadmin/ingreso", { metodo: "POST", datos: { correo, clave } });
      setCodigo("");
      setPaso("codigo");
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    }
    setEnviando(false);
  }

  async function enviarCodigo(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    setFalla(undefined);
    setEnviando(true);
    try {
      await pedirSinSesion("/superadmin/ingreso/codigo", { metodo: "POST", datos: { codigo } });
      router.replace(destinoPendiente());
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.codigo === "INGRESO_VENCIDO") setPaso("clave");
      setFalla(error);
      setCodigo("");
      setEnviando(false);
    }
  }

  if (paso === "codigo") {
    return (
      <>
        <Encabezado titulo="Escriba su código">Es el segundo paso para comprobar que es usted.</Encabezado>
        {falla && <AvisoDeError error={falla} />}
        <form method="post" noValidate onSubmit={enviarCodigo} className="grid gap-5">
          <CampoDeCodigo valor={codigo} alCambiar={setCodigo} soloApp />
          <Boton type="submit" disabled={!codigo.trim()} cargando={enviando && "Comprobando…"}>Ingresar</Boton>
        </form>
        <button type="button" onClick={() => { setPaso("clave"); setFalla(undefined); }} className="mt-5 min-h-10 self-start font-medium text-azul underline underline-offset-4">Volver al inicio</button>
        <p className="mt-8 border-t border-linea pt-5 text-sm leading-relaxed text-gris">¿Perdió el celular? Pida a un administrador del equipo que restablezca su acceso.</p>
      </>
    );
  }

  return (
    <>
      <Encabezado titulo="Administración de NubeCarga">Solo para el equipo de NubeCarga.</Encabezado>
      {falla && <AvisoDeError error={falla} />}
      {/* method="post": si se envía antes de cargar el código, la contraseña no queda en la dirección. */}
      <form method="post" noValidate onSubmit={enviarClave} className="grid gap-5">
        <Campo etiqueta="Correo" name="correo" type="email" autoComplete="username" autoCapitalize="none" spellCheck={false} error={errores.correo} />
        <Campo etiqueta="Contraseña" name="clave" type="password" autoComplete="current-password" error={errores.clave} />
        <Boton type="submit" cargando={enviando && "Comprobando…"}>Continuar</Boton>
      </form>
      <p className="mt-8 border-t border-linea pt-5 text-sm leading-relaxed text-gris">¿Olvidó su contraseña? Pida a un administrador del equipo que restablezca su acceso.</p>
    </>
  );
}
