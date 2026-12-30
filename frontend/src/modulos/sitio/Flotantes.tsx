"use client";

import { MessageCircle, Send, X } from "lucide-react";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { llano } from "@/lib/textos";
import { RESPUESTAS, SIN_RESPUESTA, SUGERENCIAS } from "./contenido";
import { IconoDeWhatsApp } from "./IconoDeWhatsApp";

type Mensaje = { de: "sitio" | "persona"; texto: string };

const responder = (pregunta: string) => RESPUESTAS.find((r) => r.palabras.some((p) => new RegExp(`(^|[^a-z0-9])${p}`).test(llano(pregunta))))?.texto ?? SIN_RESPUESTA;

/** Chat con respuestas preparadas y botón de WhatsApp, siempre a la vista. */
export function Flotantes({ whatsapp }: { whatsapp?: string }) {
  const [abierto, setAbierto] = useState(false);
  const [mensajes, setMensajes] = useState<Mensaje[]>([{ de: "sitio", texto: "Hola. Soy el asistente automático de NubeCarga. ¿Qué necesita resolver primero?" }]);
  const boton = useRef<HTMLButtonElement>(null);
  const campo = useRef<HTMLInputElement>(null);
  const cuerpo = useRef<HTMLDivElement>(null);

  useEffect(() => { if (abierto) campo.current?.focus(); }, [abierto]);
  useEffect(() => { cuerpo.current?.scrollTo({ top: cuerpo.current.scrollHeight }); }, [mensajes, abierto]);

  function cerrar() {
    setAbierto(false);
    boton.current?.focus();
  }
  function preguntar(texto: string) {
    setMensajes((m) => [...m, { de: "persona", texto }, { de: "sitio", texto: responder(texto) }]);
  }
  function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const texto = String(new FormData(evento.currentTarget).get("consulta")).trim();
    if (!texto) return;
    preguntar(texto);
    evento.currentTarget.reset();
  }

  return (
    <div className="fixed right-4 bottom-4 z-30 flex flex-col items-end gap-3 sm:right-5 sm:bottom-5">
      {abierto && (
        <section role="dialog" aria-label="Chat con NubeCarga" onKeyDown={(e) => { if (e.key === "Escape") cerrar(); }} className="flex max-h-[calc(100dvh-7rem)] w-85 max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-lg border border-linea bg-superficie shadow-2xl">
          <div className="flex items-center justify-between bg-azul py-2 pr-2 pl-4 text-superficie">
            <p><b className="block font-titulo">NubeCarga</b><span className="text-sm text-lateral-texto">Respuestas automáticas</span></p>
            <button type="button" onClick={cerrar} aria-label="Cerrar chat" className="grid size-11 place-items-center rounded hover:bg-azul-700"><X size={20} /></button>
          </div>
          <div ref={cuerpo} role="log" aria-live="polite" tabIndex={0} aria-label="Conversación" className="flex h-68 min-h-24 flex-col gap-2.5 overflow-y-auto bg-papel p-3.5 text-sm leading-relaxed">
            {mensajes.map((m, i) => (
              <p key={i} className={`max-w-[85%] rounded-lg px-3 py-2 wrap-break-word ${m.de === "persona" ? "self-end bg-azul text-superficie" : "self-start border border-linea bg-superficie"}`}>{m.texto}</p>
            ))}
          </div>
          <div className="flex flex-wrap gap-2 border-t border-linea p-3">
            {SUGERENCIAS.map((s) => <button key={s} type="button" onClick={() => preguntar(s)} className="min-h-9 rounded-full border border-linea bg-papel px-3 text-sm hover:border-azul hover:text-azul">{s}</button>)}
          </div>
          <form onSubmit={enviar} className="flex gap-2 border-t border-linea p-3">
            <input ref={campo} name="consulta" maxLength={300} autoComplete="off" aria-label="Su consulta" placeholder="Escriba su consulta" className="h-11 min-w-0 flex-1 rounded border border-control bg-superficie px-3 text-base placeholder:text-gris focus:border-azul" />
            <button type="submit" aria-label="Enviar" className="grid size-11 shrink-0 place-items-center rounded bg-rojo text-superficie hover:bg-critico"><Send size={18} /></button>
          </form>
          <p className="border-t border-linea px-3 py-2 text-sm">
            <a href="#demo" onClick={() => setAbierto(false)} className="font-medium text-azul underline underline-offset-4">Ir al formulario</a>
            {whatsapp && <> o <a href={whatsapp} target="_blank" rel="noopener noreferrer" className="font-medium text-azul underline underline-offset-4">escribir por WhatsApp</a></>}
          </p>
        </section>
      )}
      {!abierto && whatsapp && <a href={whatsapp} target="_blank" rel="noopener noreferrer" aria-label="Escribir por WhatsApp" className="grid size-14 place-items-center rounded-full bg-whatsapp text-superficie shadow-lg"><IconoDeWhatsApp className="size-7" /></a>}
      <button ref={boton} type="button" onClick={() => setAbierto(!abierto)} aria-expanded={abierto} aria-label={abierto ? "Cerrar chat" : "Abrir chat"} className={`grid size-14 place-items-center rounded-full bg-azul text-superficie shadow-lg hover:bg-azul-700 ${abierto ? "max-sm:hidden" : ""}`}><MessageCircle size={24} /></button>
    </div>
  );
}
