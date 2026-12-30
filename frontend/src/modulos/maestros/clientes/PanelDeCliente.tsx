"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Dialogo, Selector, SelectorDeDistrito } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import type { Cliente, TipoDeDocumento } from "./tipos";

type Datos = {
  tipo_documento: TipoDeDocumento;
  numero_documento: string;
  razon_social: string;
  direccion: string;
  ubigeo: string;
  contacto_nombre: string;
  contacto_telefono: string;
  contacto_email: string;
  condicion_pago_dias: string;
};
type Errores = Partial<Record<keyof Datos, string>>;

const LARGO = { RUC: 11, DNI: 8 };

/** Registra un cliente o cambia los datos de uno. */
export function PanelDeCliente({ cliente, alCerrar, alTerminar }: { cliente?: Cliente; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [datos, setDatos] = useState<Datos>(() => ({
    tipo_documento: cliente?.tipo_documento ?? "RUC",
    numero_documento: cliente?.numero_documento ?? "",
    razon_social: cliente?.razon_social ?? "",
    direccion: cliente?.direccion ?? "",
    ubigeo: cliente?.ubigeo ?? "",
    contacto_nombre: cliente?.contacto_nombre ?? "",
    contacto_telefono: cliente?.contacto_telefono ?? "",
    contacto_email: cliente?.contacto_email ?? "",
    condicion_pago_dias: cliente ? String(cliente.condicion_pago_dias) : "",
  }));
  const [errores, setErrores] = useState<Errores>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const esRuc = datos.tipo_documento === "RUC";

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
    const largo = LARGO[datos.tipo_documento];
    const nuevos: Errores = {
      numero_documento: numero.length === largo ? undefined : numero ? `El ${datos.tipo_documento} tiene ${largo} dígitos y escribió ${numero.length}.` : `Escriba el ${datos.tipo_documento}.`,
      razon_social: datos.razon_social.trim() ? undefined : esRuc ? "Escriba la razón social." : "Escriba los nombres y apellidos.",
      ubigeo: datos.ubigeo.length === 0 || datos.ubigeo.length === 6 ? undefined : "Elija también el distrito, o deje el departamento sin elegir.",
      contacto_email: datos.contacto_email.trim() ? errorDeCorreo(datos.contacto_email) : undefined,
      condicion_pago_dias: /^\d{1,3}$/.test(datos.condicion_pago_dias.trim()) ? undefined : "Escriba los días de plazo. Si paga al contado, escriba 0.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const nombre = datos.razon_social.trim();
      await pedir(cliente ? `/clientes/${cliente.id}` : "/clientes", {
        metodo: cliente ? "PUT" : "POST",
        datos: { ...datos, numero_documento: numero, ubigeo: datos.ubigeo || null, condicion_pago_dias: Number(datos.condicion_pago_dias) },
      });
      alTerminar(cliente ? `Se guardaron los cambios de ${nombre}.` : `Se registró a ${nombre}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo={cliente ? "Editar cliente" : "Registrar cliente"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid gap-5">
        <div className="grid gap-5 sm:grid-cols-[9rem_1fr]">
          <Selector etiqueta="Documento" value={datos.tipo_documento} error={errores.tipo_documento} onChange={(e) => cambiar({ tipo_documento: e.target.value as TipoDeDocumento })}>
            <option value="RUC">RUC</option>
            <option value="DNI">DNI</option>
          </Selector>
          <Campo autoFocus etiqueta={`Número de ${datos.tipo_documento}`} inputMode="numeric" maxLength={15} {...campo("numero_documento")} />
        </div>
        <Campo etiqueta={esRuc ? "Razón social" : "Nombres y apellidos"} maxLength={200} {...campo("razon_social")} ayuda={esRuc ? "Escríbala como figura en SUNAT. El llenado automático con el RUC aún no está disponible." : undefined} />

        <fieldset className="grid gap-5 border-t border-linea pt-5">
          <legend className="sr-only">Dirección</legend>
          <Campo etiqueta="Dirección (opcional)" maxLength={250} {...campo("direccion")} />
          <SelectorDeDistrito valor={datos.ubigeo} alCambiar={(ubigeo) => cambiar({ ubigeo })} error={errores.ubigeo} />
        </fieldset>

        <fieldset className="grid gap-5 border-t border-linea pt-5">
          <legend className="sr-only">Contacto</legend>
          <Campo etiqueta="Persona de contacto (opcional)" maxLength={120} {...campo("contacto_nombre")} />
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Campo etiqueta="Teléfono (opcional)" type="tel" maxLength={20} {...campo("contacto_telefono")} />
            <Campo etiqueta="Correo (opcional)" type="email" maxLength={254} {...campo("contacto_email")} />
          </div>
        </fieldset>

        <div className="border-t border-linea pt-5">
          <Campo etiqueta="Plazo de pago, en días" inputMode="numeric" maxLength={3} className="max-w-60" {...campo("condicion_pago_dias")} ayuda="Escriba 0 si paga al contado." />
        </div>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>{cliente ? "Guardar cambios" : "Registrar cliente"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
