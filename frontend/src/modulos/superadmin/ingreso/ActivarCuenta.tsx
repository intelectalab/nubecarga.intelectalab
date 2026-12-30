"use client";

import { useEffect, useState, type FormEvent } from "react";
import { Boton, Campo, EnlaceBoton } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { CampoDeCodigo } from "@/modulos/acceso/CampoDeCodigo";
import { Encabezado } from "@/modulos/acceso/Encabezado";
import { LlaveParaLaApp } from "@/modulos/acceso/LlaveParaLaApp";
import { LARGO_MINIMO } from "@/modulos/acceso/validar";

type Cuenta = { nombre: string; correo: string; secreto: string; imagen: string };

/** El código viene después de # para que no viaje a ningún servidor dentro de la dirección. */
const leerEnlace = () => window.location.hash.slice(1);

/** Contraseña y segundo factor en dos pasos. Nada queda guardado hasta comprobar el código. */
export function ActivarCuenta() {
  const [estado, setEstado] = useState<"revisando" | "clave" | "codigo" | "vencido" | "lista">("revisando");
  const [cuenta, setCuenta] = useState<Cuenta>();
  const [clave, setClave] = useState("");
  const [repetida, setRepetida] = useState("");
  const [codigo, setCodigo] = useState("");
  const [errores, setErrores] = useState<{ clave?: string; repetida?: string; codigo?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedirSinSesion<Cuenta>("/superadmin/activacion/consulta", { metodo: "POST", datos: { enlace: leerEnlace() } })
      .then((c) => { if (vigente) { setCuenta(c); setEstado("clave"); } })
      .catch((causa) => {
        if (!vigente) return;
        const error = comoErrorDeApi(causa);
        if (error.codigo === "ENLACE_VENCIDO" || error.codigo === "DATOS_INVALIDOS") setEstado("vencido");
        else setFalla(error);
      });
    return () => { vigente = false; };
  }, []);

  function continuar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos = {
      clave: clave.length < LARGO_MINIMO ? `Tiene ${clave.length} de los ${LARGO_MINIMO} caracteres que necesita.` : undefined,
      repetida: clave !== repetida ? "No es igual a la contraseña de arriba." : undefined,
    };
    setErrores(nuevos);
    if (!nuevos.clave && !nuevos.repetida) setEstado("codigo");
  }

  async function activar(evento: FormEvent) {
    evento.preventDefault();
    setEnviando(true);
    setErrores({});
    setFalla(undefined);
    try {
      await pedirSinSesion("/superadmin/activacion", { metodo: "POST", datos: { enlace: leerEnlace(), clave, codigo } });
      window.history.replaceState(null, "", window.location.pathname);
      setClave("");
      setRepetida("");
      setCuenta(undefined);
      setEstado("lista");
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      setCodigo("");
      if (error.codigo === "ENLACE_VENCIDO") setEstado("vencido");
      else if (error.campo === "clave") { setErrores({ clave: error.message }); setEstado("clave"); }
      else if (error.campo === "codigo") setErrores({ codigo: error.message });
      else setFalla(error);
    }
    setEnviando(false);
  }

  if (estado === "revisando") {
    return falla ? (
      <>
        <Encabezado titulo="No se pudo revisar el enlace" />
        <AvisoDeError error={falla} />
        <Boton className="self-start" onClick={() => window.location.reload()}>Volver a intentar</Boton>
      </>
    ) : <p role="status" className="text-gris">Revisando el enlace…</p>;
  }
  if (estado === "vencido") return <Encabezado titulo="Este enlace ya no sirve">Venció o ya se usó. Pida a un administrador del equipo que le envíe otro.</Encabezado>;
  if (estado === "lista") {
    return (
      <>
        <Encabezado titulo="Su cuenta está lista">Para ingresar use su contraseña y el código de su app. Si su app muestra todavía el mismo código, espere a que cambie.</Encabezado>
        <EnlaceBoton href="/superadmin/ingresar" className="self-start">Ingresar</EnlaceBoton>
      </>
    );
  }

  if (estado === "codigo" && cuenta) {
    return (
      <>
        <Encabezado titulo="Active su segundo factor">Paso 2 de 2. Es obligatorio en la administración de NubeCarga.</Encabezado>
        {falla && <AvisoDeError error={falla} />}
        <form method="post" noValidate onSubmit={activar} className="grid gap-5">
          <LlaveParaLaApp {...cuenta} />
          <CampoDeCodigo valor={codigo} alCambiar={setCodigo} error={errores.codigo} soloApp />
          <Boton type="submit" disabled={!codigo.trim()} cargando={enviando && "Activando…"}>Activar mi cuenta</Boton>
        </form>
        <button type="button" onClick={() => setEstado("clave")} disabled={enviando} className="mt-5 min-h-10 self-start font-medium text-azul underline underline-offset-4">Cambiar la contraseña</button>
      </>
    );
  }

  return (
    <>
      <Encabezado titulo={`${cuenta?.nombre}, cree su contraseña`}>Paso 1 de 2. Ingresará con {cuenta?.correo}.</Encabezado>
      <form method="post" noValidate onSubmit={continuar} className="grid gap-5">
        {/* Ayuda al gestor de contraseñas a guardarla con el correo correcto. */}
        <input type="email" name="correo" autoComplete="username" value={cuenta?.correo} readOnly hidden />
        <Campo etiqueta="Contraseña" name="clave" type="password" autoComplete="new-password" value={clave} onChange={(e) => setClave(e.target.value)} error={errores.clave} ayuda={`Use ${LARGO_MINIMO} caracteres o más. Una frase corta es fácil de recordar.`} />
        <Campo etiqueta="Repita la contraseña" name="repetida" type="password" autoComplete="new-password" value={repetida} onChange={(e) => setRepetida(e.target.value)} error={errores.repetida} />
        <Boton type="submit">Continuar</Boton>
      </form>
    </>
  );
}
