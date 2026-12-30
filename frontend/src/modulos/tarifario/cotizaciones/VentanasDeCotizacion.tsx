"use client";

import { useState, type FormEvent } from "react";
import { AreaDeTexto, Aviso, Boton, Campo, Confirmacion, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles } from "../conceptos";
import type { FichaCotizacion } from "./tipos";

type Ventana = { c: FichaCotizacion; alCerrar: () => void; alTerminar: (mensaje: string) => void };

const LARGA = new Intl.DateTimeFormat("es-PE", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });

export function EnvioPorCorreo({ c, alCerrar, alTerminar }: Ventana) {
  const [datos, setDatos] = useState({
    para: c.cliente_correo ?? "", copia: "",
    mensaje: `Buenos días:\n\nLe enviamos la cotización ${c.numero} del flete de ${c.ruta}. Es válida hasta el ${LARGA.format(new Date(`${c.valida_hasta}T00:00:00Z`))}.\n\nQuedamos atentos a su respuesta.`,
  });
  const [errores, setErrores] = useState<Record<string, string | undefined>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);
  const campo = (clave: keyof typeof datos) => ({ value: datos[clave], error: errores[clave], disabled: enviando, onChange: (e: { target: { value: string } }) => { setDatos((antes) => ({ ...antes, [clave]: e.target.value })); setErrores((antes) => ({ ...antes, [clave]: undefined })); } });

  async function enviar(e: FormEvent) {
    e.preventDefault();
    const nuevos = { para: datos.para.trim() ? undefined : "Escriba el correo del cliente.", mensaje: datos.mensaje.trim() ? undefined : "Escriba el mensaje." };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;
    setEnviando(true);
    try {
      await pedir(`/cotizaciones/${c.id}/envios`, { metodo: "POST", datos: { para: datos.para.trim(), copia: datos.copia.trim() || null, mensaje: datos.mensaje } });
      alTerminar(`${c.numero} está en camino a ${datos.para.trim()}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setEnviando(false);
    }
  }

  return (
    <Dialogo titulo={`Enviar ${c.numero}`} lateral alCerrar={alCerrar} bloqueado={enviando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={enviar} className="grid grid-cols-1 gap-5">
        <Campo etiqueta="Para" type="email" maxLength={254} autoComplete="off" {...campo("para")} ayuda={c.cliente_correo ? "Es el correo de contacto del cliente." : "El cliente no tiene un correo registrado en su ficha."} />
        <Campo etiqueta="Copia (opcional)" type="email" maxLength={254} autoComplete="off" {...campo("copia")} />
        <AreaDeTexto etiqueta="Mensaje" rows={8} maxLength={2000} {...campo("mensaje")} />
        <Aviso>Lleva adjunto {c.numero}.pdf. Si el cliente responde, el correo le llega a {c.emisor}.</Aviso>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={enviando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={enviando && "Enviando…"}>Enviar</Boton>
        </div>
      </form>
    </Dialogo>
  );
}

export function DescarteDeBorrador({ c, alCerrar, alTerminar }: Ventana) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/cotizaciones/${c.id}`, { metodo: "DELETE" });
      alTerminar("Se descartó el borrador.");
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Descartar borrador" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Descartar" enCurso="Descartando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p>El borrador para <strong>{c.cliente}</strong> saldrá de la lista y no se podrá recuperar.</p>
      </Confirmacion>
    </Dialogo>
  );
}

/** Igual que en la API: MotivoDeRechazo. */
const MOTIVOS = { PRECIO: "Precio", PLAZO: "Plazo", ELIGIO_A_OTRO: "Eligió a otro", YA_NO_VIAJA: "Ya no viaja", OTRO: "Otro motivo" };

export function RespuestaDelCliente({ c, acepta, alCerrar, alTerminar }: Ventana & { acepta: boolean }) {
  const [motivo, setMotivo] = useState("");
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    if (!acepta && !motivo) return setError("Elija por qué no aceptó.");
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/cotizaciones/${c.id}/${acepta ? "aceptacion" : "rechazo"}`, { metodo: "POST", datos: acepta ? undefined : { motivo } });
      alTerminar(`${c.numero} quedó como ${acepta ? "aceptada" : "rechazada"}.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  const accion = acepta ? "Marcar como aceptada" : "Marcar como rechazada";
  return (
    <Dialogo titulo={accion} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={!acepta} accion={accion} enCurso="Guardando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p>{acepta ? <>{c.cliente} aceptó pagar <strong>{soles(c.total)}</strong> con IGV.</> : <>{c.cliente} no aceptó la cotización de <strong>{soles(c.total)}</strong>.</>}</p>
        {!acepta && (
          <Selector etiqueta="Por qué" value={motivo} error={error} disabled={procesando} onChange={(e) => { setMotivo(e.target.value); setError(undefined); }}>
            <option value="" disabled>Elija el motivo</option>
            {Object.entries(MOTIVOS).map(([codigo, nombre]) => <option key={codigo} value={codigo}>{nombre}</option>)}
          </Selector>
        )}
        <p>La respuesta no se puede cambiar después. Si el cliente cambia de opinión, duplique la cotización.</p>
      </Confirmacion>
    </Dialogo>
  );
}
