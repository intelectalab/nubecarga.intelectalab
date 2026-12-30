"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { useDatos } from "../useDatos";
import type { Negocio } from "./tipos";

export function PantallaNegocio() {
  const { datos, falla, recargar } = useDatos<Negocio>("/superadmin/negocio");
  return datos ? <Formulario inicial={datos} /> : <EstadoDeCarga falla={falla} alReintentar={recargar} />;
}

type Datos = Record<keyof Negocio, string>;

function Formulario({ inicial }: { inicial: Negocio }) {
  const [datos, setDatos] = useState(() => Object.fromEntries(Object.entries(inicial).map(([clave, valor]) => [clave, valor ?? ""])) as Datos);
  const [guardado, setGuardado] = useState(datos);
  const [errores, setErrores] = useState<Partial<Datos>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const campo = (clave: keyof Datos) => ({
    value: datos[clave],
    error: errores[clave],
    autoComplete: "off",
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos = {
      razon_social: datos.razon_social.trim() ? undefined : "Escriba la razón social.",
      ruc: datos.ruc.trim() ? undefined : "Escriba el RUC.",
      correo: datos.correo.trim() ? errorDeCorreo(datos.correo) : undefined,
      correo_avisos: datos.correo_avisos.trim() ? errorDeCorreo(datos.correo_avisos) : undefined,
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const limpios = Object.fromEntries(Object.entries(datos).map(([clave, valor]) => [clave, valor.trim() || null]));
      await pedir("/superadmin/negocio", { metodo: "PUT", datos: limpios });
      setGuardado(datos);
      avisar("Se guardaron los datos del negocio.");
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.campo && error.campo in datos) setErrores({ [error.campo]: error.message });
      else setFalla(error);
    } finally {
      setGuardando(false);
    }
  }

  return (
    <form noValidate onSubmit={guardar} className="grid max-w-3xl gap-5">
      {falla && <AvisoDeError error={falla} />}
      <Tarjeta className="p-5">
        <h2 className="font-bold text-azul">Lo que ve el público</h2>
        <p className="mt-1 mb-5 text-sm text-gris">Aparece en la página y en el texto base de los documentos legales. Los cambios se ven en uno o dos minutos. Un documento ya publicado no cambia solo.</p>
        <div className="grid gap-5 sm:grid-cols-2">
          <Campo etiqueta="Razón social" maxLength={200} {...campo("razon_social")} />
          <Campo etiqueta="RUC" inputMode="numeric" maxLength={11} {...campo("ruc")} />
          <Campo etiqueta="Dirección (opcional)" maxLength={250} className="sm:col-span-2" {...campo("direccion")} />
          <Campo etiqueta="Correo público (opcional)" type="email" autoCapitalize="none" spellCheck={false} maxLength={254} {...campo("correo")} ayuda="Vacío: la página no muestra ningún correo." />
          <Campo etiqueta="WhatsApp (opcional)" type="tel" maxLength={20} {...campo("whatsapp")} ayuda="Vacío: la página no muestra el botón de WhatsApp." />
        </div>
      </Tarjeta>
      <Tarjeta className="p-5">
        <h2 className="font-bold text-azul">Avisos internos</h2>
        <p className="mt-1 mb-5 text-sm text-gris">No se publica.</p>
        <Campo etiqueta="Correo que recibe las solicitudes (opcional)" type="email" autoCapitalize="none" spellCheck={false} maxLength={254} {...campo("correo_avisos")} ayuda="Vacío: las solicitudes llegan al tablero, pero nadie recibe un correo." />
      </Tarjeta>
      <div><Boton type="submit" disabled={JSON.stringify(datos) === JSON.stringify(guardado)} cargando={guardando && "Guardando…"}>Guardar cambios</Boton></div>
    </form>
  );
}
