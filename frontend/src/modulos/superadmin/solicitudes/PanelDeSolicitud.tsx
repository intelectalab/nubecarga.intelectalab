"use client";

import { useState, type FormEvent } from "react";
import { AreaDeTexto, Boton, Campo, Casilla, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import { FLOTAS } from "@/modulos/sitio/contenido";
import { usePlanesDeInteres } from "../usePlanesDeInteres";

const VACIO = { nombre: "", empresa: "", ruc: "", telefono: "", email: "", flota: "", plan_interes: "NO_SABE", mensaje: "" };
type Datos = typeof VACIO;

/** Registra a quien llamó o escribió por fuera de la página. */
export function PanelDeSolicitud({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const planes = usePlanesDeInteres();
  const [datos, setDatos] = useState(VACIO);
  const [acepta, setAcepta] = useState(false);
  const [errores, setErrores] = useState<Partial<Record<keyof Datos | "acepta", string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const campo = (clave: keyof Datos) => ({
    value: datos[clave],
    error: errores[clave],
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos = {
      nombre: datos.nombre.trim() ? undefined : "Escriba el nombre y apellido.",
      empresa: datos.empresa.trim() ? undefined : "Escriba el nombre de la empresa.",
      email: datos.email.trim() ? errorDeCorreo(datos.email) : "Escriba el correo.",
      flota: datos.flota ? undefined : "Elija cuántas unidades tiene.",
      acepta: acepta ? undefined : "Confirme que la persona aceptó que la contacten.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      await pedir("/superadmin/solicitudes", { metodo: "POST", datos: { ...datos, ruc: datos.ruc.trim() || null, telefono: datos.telefono.trim() || null, mensaje: datos.mensaje.trim() || null, acepta } });
      alTerminar(`Se registró la solicitud de ${datos.empresa.trim()}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && (nueva.campo in datos || nueva.campo === "acepta")) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo="Registrar solicitud" lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} autoComplete="off" className="grid gap-5">
        <Campo autoFocus etiqueta="Nombre y apellido" maxLength={120} {...campo("nombre")} />
        <div className="grid items-start gap-5 sm:grid-cols-2">
          <Campo etiqueta="Empresa" maxLength={200} {...campo("empresa")} />
          <Campo etiqueta="RUC (opcional)" inputMode="numeric" maxLength={11} {...campo("ruc")} />
          <Campo etiqueta="Correo" type="email" autoCapitalize="none" spellCheck={false} maxLength={254} {...campo("email")} />
          <Campo etiqueta="WhatsApp (opcional)" type="tel" maxLength={20} {...campo("telefono")} />
          <Selector etiqueta="Unidades en flota" className="min-w-0" {...campo("flota")}>
            <option value="">Sin elegir</option>
            {FLOTAS.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
          </Selector>
          <Selector etiqueta="Plan de interés" className="min-w-0" {...campo("plan_interes")}>
            {planes.map(([valor, nombre]) => <option key={valor} value={valor}>{valor === "NO_SABE" ? "Aún no lo sabe" : nombre}</option>)}
          </Selector>
        </div>
        <AreaDeTexto etiqueta="Qué necesita resolver (opcional)" maxLength={1000} {...campo("mensaje")} />
        <div>
          <Casilla checked={acepta} onChange={(e) => setAcepta(e.target.checked)} aria-invalid={Boolean(errores.acepta)} aria-describedby={errores.acepta ? "error-acepta" : undefined}>La persona aceptó que NubeCarga use sus datos para contactarla.</Casilla>
          {errores.acepta && <p id="error-acepta" className="mt-1 text-sm text-critico">{errores.acepta}</p>}
        </div>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>Registrar solicitud</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
