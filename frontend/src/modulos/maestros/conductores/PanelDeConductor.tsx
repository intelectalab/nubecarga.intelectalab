"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import type { Conductor, TipoDeDocumento } from "./tipos";

type Datos = { nombres: string; apellidos: string; tipo_documento: TipoDeDocumento; numero_documento: string; telefono: string };

/** Registra un conductor o cambia sus datos. La licencia y el SCTR se suben desde su ficha. */
export function PanelDeConductor({ conductor, alCerrar, alTerminar }: { conductor?: Conductor; alCerrar: () => void; alTerminar: (mensaje: string, id?: string) => void }) {
  const [datos, setDatos] = useState<Datos>(() => ({
    nombres: conductor?.nombres ?? "",
    apellidos: conductor?.apellidos ?? "",
    tipo_documento: conductor?.tipo_documento ?? "DNI",
    numero_documento: conductor?.numero_documento ?? "",
    telefono: conductor?.telefono ?? "",
  }));
  const [errores, setErrores] = useState<Partial<Record<keyof Datos, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const esDni = datos.tipo_documento === "DNI";

  const cambiar = (cambio: Partial<Datos>) => setDatos((antes) => ({ ...antes, ...cambio }));
  const campo = (clave: keyof Datos) => ({
    value: datos[clave],
    error: errores[clave],
    autoComplete: "off",
    onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }),
  });

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const numero = datos.numero_documento.replace(/\s/g, "");
    const nuevos: typeof errores = {
      numero_documento: !numero ? `Escriba el ${esDni ? "DNI" : "carné de extranjería"}.` : esDni && numero.length !== 8 ? `El DNI tiene 8 dígitos y escribió ${numero.length}.` : undefined,
      nombres: datos.nombres.trim() ? undefined : "Escriba los nombres.",
      apellidos: datos.apellidos.trim() ? undefined : "Escriba los apellidos.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const nombre = `${datos.nombres.trim()} ${datos.apellidos.trim()}`;
      const r = await pedir<{ id?: string }>(conductor ? `/conductores/${conductor.id}` : "/conductores", {
        metodo: conductor ? "PUT" : "POST",
        datos: { ...datos, numero_documento: numero, telefono: datos.telefono.trim() || null },
      });
      alTerminar(conductor ? `Se guardaron los cambios de ${nombre}.` : `Se registró a ${nombre}.`, r.id);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo={conductor ? "Editar conductor" : "Registrar conductor"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid gap-5">
        <div className="grid items-start gap-5 sm:grid-cols-[11rem_1fr]">
          <Selector etiqueta="Documento" value={datos.tipo_documento} error={errores.tipo_documento} onChange={(e) => cambiar({ tipo_documento: e.target.value as TipoDeDocumento })}>
            <option value="DNI">DNI</option>
            <option value="CE">Carné de extranjería</option>
          </Selector>
          <Campo autoFocus etiqueta={esDni ? "Número de DNI" : "Número de carné"} inputMode={esDni ? "numeric" : "text"} maxLength={15} {...campo("numero_documento")} />
        </div>
        <Campo etiqueta="Nombres" maxLength={100} {...campo("nombres")} />
        <Campo etiqueta="Apellidos" maxLength={100} {...campo("apellidos")} />
        <Campo etiqueta="Teléfono (opcional)" type="tel" maxLength={20} {...campo("telefono")} />
        {!conductor && <p className="text-sm text-gris">Al registrarlo se abre su ficha para subir la licencia y el SCTR. Sin los dos no queda habilitado.</p>}
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>{conductor ? "Guardar cambios" : "Registrar conductor"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
