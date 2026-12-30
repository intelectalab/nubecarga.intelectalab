"use client";

import { useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";

const VACIO = { ruc: "", razon_social: "", administrador: "", correo: "" };
type Datos = typeof VACIO;

/** Crea la empresa e invita a su primer administrador. Desde una solicitud llega con sus datos escritos. */
export function PanelDeEmpresa({ desde, alCerrar, alTerminar }: {
  desde?: { solicitud: string; datos: Datos };
  alCerrar: () => void;
  alTerminar: (id: string, mensaje: string) => void;
}) {
  const [datos, setDatos] = useState<Datos>(desde?.datos ?? VACIO);
  const [errores, setErrores] = useState<Partial<Datos>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const campo = (clave: keyof Datos) => ({
    value: datos[clave],
    error: errores[clave],
    autoComplete: "off",
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  async function crear(evento: FormEvent) {
    evento.preventDefault();
    const ruc = datos.ruc.replace(/\s/g, "");
    const nuevos = {
      ruc: ruc.length === 11 ? undefined : ruc ? `El RUC tiene 11 dígitos y escribió ${ruc.length}.` : "Escriba el RUC.",
      razon_social: datos.razon_social.trim() ? undefined : "Escriba la razón social.",
      administrador: datos.administrador.trim() ? undefined : "Escriba el nombre del administrador.",
      correo: datos.correo.trim() ? errorDeCorreo(datos.correo) : "Escriba el correo del administrador.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const { id } = await pedir<{ id: string }>("/superadmin/empresas", { metodo: "POST", datos: { ...datos, ruc, solicitud_id: desde?.solicitud ?? null } });
      alTerminar(id, `Se creó ${datos.razon_social.trim()} y se envió la invitación a ${datos.correo.trim()}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo="Crear empresa" lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={crear} className="grid gap-5">
        {desde && <Aviso>Los datos vienen de la solicitud. Revíselos antes de crear la empresa.</Aviso>}
        <Campo autoFocus etiqueta="RUC" inputMode="numeric" maxLength={15} {...campo("ruc")} />
        <Campo etiqueta="Razón social" maxLength={200} {...campo("razon_social")} ayuda="Escríbala como figura en SUNAT." />
        <fieldset className="grid gap-5 border-t border-linea pt-5">
          <legend className="sr-only">Administrador de la empresa</legend>
          <Campo etiqueta="Nombre del administrador" maxLength={120} {...campo("administrador")} />
          <Campo etiqueta="Correo del administrador" type="email" autoCapitalize="none" spellCheck={false} maxLength={254} {...campo("correo")} ayuda="Le llegará una invitación para crear su contraseña. Esa persona invita al resto de su equipo." />
        </fieldset>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Creando…"}>Crear e invitar</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
