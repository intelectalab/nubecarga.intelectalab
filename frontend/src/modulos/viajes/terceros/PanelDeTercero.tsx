"use client";

import { Boton, Campo, Dialogo } from "@/components/ui";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { errorDeCorreo } from "@/modulos/acceso/validar";
import { useVentana, type DeVentana } from "../seguimiento/Ventana";

export type Tercero = {
  id: string; ruc: string; razon_social: string; contacto_nombre: string | null; contacto_telefono: string | null; contacto_email: string | null; estado: "ACTIVO" | "INACTIVO";
  /** Encargados, y de esos los que ya descargaron sin comprobante. */
  viajes: number; sin_comprobante: number;
};

/** Registra un transportista o cambia sus datos. */
export function PanelDeTercero({ tercero: t, alCerrar, alTerminar }: DeVentana & { tercero?: Tercero }) {
  const f = useVentana(() => ({ ruc: t?.ruc ?? "", razon_social: t?.razon_social ?? "", contacto_nombre: t?.contacto_nombre ?? "", contacto_telefono: t?.contacto_telefono ?? "", contacto_email: t?.contacto_email ?? "" }));
  const { datos } = f;
  const ruc = datos.ruc.replace(/\s/g, "");
  const enviar = () => f.enviar({
    ruta: t ? `/terceros/${t.id}` : "/terceros", metodo: t ? "PUT" : "POST", envio: { ...datos, ruc },
    faltan: {
      ruc: ruc.length !== 11 && (ruc ? `El RUC tiene 11 dígitos y escribió ${ruc.length}.` : "Escriba el RUC."),
      razon_social: !datos.razon_social.trim() && "Escriba la razón social.",
      contacto_email: datos.contacto_email.trim() ? errorDeCorreo(datos.contacto_email) : false,
    },
    alTerminar: () => alTerminar(t ? `Se guardaron los cambios de ${datos.razon_social.trim()}.` : `Se registró a ${datos.razon_social.trim()}.`),
  });

  return (
    <Dialogo titulo={t ? "Editar transportista" : "Registrar transportista"} lateral alCerrar={alCerrar} bloqueado={f.enviando}>
      {f.falla && <AvisoDeError error={f.falla} />}
      <form noValidate onSubmit={(e) => { e.preventDefault(); enviar(); }} className="grid gap-5">
        <Campo autoFocus etiqueta="RUC" inputMode="numeric" maxLength={15} autoComplete="off" {...f.campo("ruc")} />
        <Campo etiqueta="Razón social" maxLength={200} autoComplete="off" {...f.campo("razon_social")} ayuda="Escríbala como figura en SUNAT." />
        <fieldset className="grid gap-5 border-t border-linea pt-5">
          <legend className="sr-only">Contacto</legend>
          <Campo etiqueta="Persona de contacto (opcional)" maxLength={120} autoComplete="off" {...f.campo("contacto_nombre")} />
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Campo etiqueta="Teléfono (opcional)" type="tel" maxLength={20} autoComplete="off" {...f.campo("contacto_telefono")} />
            <Campo etiqueta="Correo (opcional)" type="email" maxLength={254} autoComplete="off" {...f.campo("contacto_email")} />
          </div>
        </fieldset>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={f.enviando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={f.enviando && "Guardando…"}>{t ? "Guardar cambios" : "Registrar transportista"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
