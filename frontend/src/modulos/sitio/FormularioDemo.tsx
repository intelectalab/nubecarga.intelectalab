"use client";

import { useState, type FormEvent } from "react";
import { Aviso, AreaDeTexto, Boton, Campo, Casilla, Selector } from "@/components/ui";
import { comoErrorDeApi, pedirSinSesion, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import { FLOTAS, PLANES_DE_INTERES } from "./contenido";

type Errores = Record<string, string | undefined>;

type Props = { planes?: [string, string][]; negocio?: { razon_social: string; ruc: string }; privacidad?: boolean };

export function FormularioDemo({ planes = [], negocio, privacidad = false }: Props) {
  const [flota, setFlota] = useState("");
  const [plan, setPlan] = useState("NO_SABE");
  const [errores, setErrores] = useState<Errores>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);
  const [enviadaPor, setEnviadaPor] = useState<string>();

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    const leido = new FormData(formulario);
    const dato = (nombre: string) => String(leido.get(nombre) ?? "").trim();
    const acepta = leido.get("acepta") === "on";
    const nuevos: Errores = {
      nombre: dato("nombre") ? undefined : "Escriba su nombre y apellido.",
      empresa: dato("empresa") ? undefined : "Escriba el nombre de su empresa.",
      email: errorDeCorreo(dato("email")),
      flota: flota ? undefined : "Elija cuántas unidades tiene.",
      acepta: acepta ? undefined : "Marque la casilla para que podamos contactarlo.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) {
      requestAnimationFrame(() => formulario.querySelector<HTMLElement>("[aria-invalid=true]")?.focus());
      return;
    }

    setEnviando(true);
    try {
      const campos = Object.fromEntries(["nombre", "empresa", "ruc", "telefono", "email", "mensaje", "sitio_web"].map((c) => [c, dato(c) || null]));
      await pedirSinSesion("/solicitudes-demo", { metodo: "POST", datos: { ...campos, flota, plan_interes: plan, acepta } });
      setEnviadaPor(dato("nombre").split(/\s+/)[0]);
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.campo && error.campo !== "sitio_web") setErrores({ [error.campo]: error.message });
      else setFalla(error);
    } finally {
      setEnviando(false);
    }
  }

  if (enviadaPor) {
    return <Aviso tono="ok" titulo="Recibimos su solicitud">Gracias, {enviadaPor}. Lo contactaremos el mismo día hábil.</Aviso>;
  }

  return (
    <form method="post" noValidate onSubmit={enviar}>
      {falla && <AvisoDeError error={falla} />}
      <div className="grid gap-4 sm:grid-cols-2">
        <Campo etiqueta="Nombre y apellido" name="nombre" autoComplete="name" maxLength={120} error={errores.nombre} />
        <Campo etiqueta="Empresa" name="empresa" autoComplete="organization" maxLength={200} error={errores.empresa} />
        <Campo etiqueta="RUC (opcional)" name="ruc" inputMode="numeric" maxLength={11} error={errores.ruc} />
        <Campo etiqueta="WhatsApp (opcional)" name="telefono" type="tel" autoComplete="tel" maxLength={20} placeholder="9XX XXX XXX" error={errores.telefono} />
        <Campo etiqueta="Correo" name="email" type="email" autoComplete="email" autoCapitalize="none" spellCheck={false} maxLength={254} className="sm:col-span-2" error={errores.email} />
        <Selector etiqueta="Unidades en flota" className="min-w-0" value={flota} onChange={(e) => setFlota(e.target.value)} error={errores.flota}>
          <option value="">Sin elegir</option>
          {FLOTAS.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
        </Selector>
        <Selector etiqueta="Plan de interés" className="min-w-0" value={plan} onChange={(e) => setPlan(e.target.value)} error={errores.plan_interes}>
          {PLANES_DE_INTERES.map(([valor, nombre]) => <option key={valor} value={valor}>{planes.find(([codigo]) => codigo === valor)?.[1] ?? nombre}</option>)}
        </Selector>
        <AreaDeTexto etiqueta="Qué necesita resolver primero (opcional)" name="mensaje" maxLength={1000} placeholder="Por ejemplo: emitir la GRE transportista antes de marzo" className="sm:col-span-2" error={errores.mensaje} />
      </div>
      {/* Trampa para robots: una persona no la ve ni llega a ella con el teclado. */}
      <div aria-hidden className="absolute left-[-9999px]"><label>No llene este campo<input name="sitio_web" tabIndex={-1} autoComplete="off" /></label></div>
      <Casilla name="acepta" aria-invalid={Boolean(errores.acepta)} aria-describedby={errores.acepta ? "error-acepta" : undefined} className="mt-4 text-sm">
        Acepto que NubeCarga use estos datos para contactarme sobre mi solicitud, conforme a la Ley N.º 29733.
      </Casilla>
      {errores.acepta && <p id="error-acepta" className="mt-1 text-sm text-critico">{errores.acepta}</p>}
      <Boton type="submit" tono="marca" className="mt-4 w-full" cargando={enviando && "Enviando…"}>Enviar solicitud</Boton>
      <p className="mt-3 text-sm text-gris">Puede pedir ver, corregir o eliminar sus datos cuando quiera. {negocio && `Los trata ${negocio.razon_social}, RUC ${negocio.ruc}.`}{privacidad && <> <a href="/privacidad" target="_blank" className="text-azul underline underline-offset-4">Leer la política de privacidad</a></>}</p>
    </form>
  );
}
