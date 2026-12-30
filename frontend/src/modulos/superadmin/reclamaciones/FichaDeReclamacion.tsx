"use client";

import { BookOpen } from "lucide-react";
import Link from "next/link";
import { useState, type FormEvent } from "react";
import { AreaDeTexto, Aviso, Boton, Confirmacion, Dialogo, EncabezadoDeFicha, Etiqueta, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { dinero } from "@/lib/dinero";
import { fechaCompleta, fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { Historial } from "../Historial";
import { useDatos } from "../useDatos";
import { quedan, TONO_DE_ESTADO, type ReclamacionCompleta } from "./tipos";

const SIN_DATO = <span className="font-normal text-gris">Sin registrar</span>;

export function FichaDeReclamacion({ id }: { id: string }) {
  const { datos: r, falla, recargar } = useDatos<ReclamacionCompleta>(`/superadmin/reclamaciones/${id}`);
  return (
    <div className="grid gap-5">
      <Link href="/superadmin/reclamaciones" className="w-fit text-sm font-medium text-azul hover:underline">← Volver al libro</Link>
      {!r && <div><EstadoDeCarga falla={falla} alReintentar={recargar} /></div>}
      {r && (
        <>
          <EncabezadoDeFicha icono={BookOpen} nombre={`Hoja ${r.numero}`} detalle={`${r.tipo.nombre} de ${r.nombre}`} estado={<Etiqueta tono={TONO_DE_ESTADO[r.estado.codigo]}>{r.estado.nombre}</Etiqueta>} />
          {r.estado.codigo === "VENCIDA" && <Aviso tono="critico" titulo={`El plazo terminó el ${fechaCorta(r.vence)}`}>Responda cuanto antes: el Indecopi puede sancionar por responder tarde.</Aviso>}
          {r.dias !== null && <Aviso tono="alerta" titulo={quedan(r.dias)}>Hay que responder a más tardar el {fechaCorta(r.vence)}.</Aviso>}
          <TarjetaDeDatos grupos={[
            { titulo: "Quién presenta la hoja", filas: [
              ["Nombre", r.nombre],
              ["Documento", r.documento],
              ["Domicilio", r.domicilio],
              ["Teléfono", r.telefono ?? SIN_DATO],
              ["Correo", <a key="c" className="text-azul hover:underline" href={`mailto:${r.correo}`}>{r.correo}</a>],
              ...(r.apoderado ? [["Madre, padre o apoderado", [r.apoderado.nombre, r.apoderado.domicilio, r.apoderado.telefono, r.apoderado.correo].filter(Boolean).join(", ")] as [string, string]] : []),
            ] },
            { titulo: "Sobre qué", filas: [
              [r.bien, r.descripcion],
              ["Monto reclamado", r.monto ? dinero(r.monto) : SIN_DATO],
              ["Registrada", fechaCompleta(r.fecha)],
              ["Código del libro", r.codigo_libro],
            ] },
          ]} />
          <Tarjeta className="grid gap-4 p-4">
            <div><h3 className="font-bold text-azul">Qué pasó</h3><p className="mt-2 max-w-prose leading-relaxed wrap-anywhere whitespace-pre-line">{r.detalle}</p></div>
            <div><h3 className="font-bold text-azul">Qué pide</h3><p className="mt-2 max-w-prose leading-relaxed wrap-anywhere whitespace-pre-line">{r.pedido}</p></div>
          </Tarjeta>
          {r.respuesta ? <Respuesta r={r} respuesta={r.respuesta} recargar={recargar} /> : <Responder r={r} recargar={recargar} />}
          <Historial hechos={r.historial} vacio="Todavía no se ha respondido." />
          <p className="max-w-prose text-sm leading-relaxed text-gris">Conformidad de la persona, en lugar de su firma: «{r.conformidad}»</p>
        </>
      )}
    </div>
  );
}

function Responder({ r, recargar }: { r: ReclamacionCompleta; recargar: () => void }) {
  const [texto, setTexto] = useState("");
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [confirmando, setConfirmando] = useState(false);
  const [enviando, setEnviando] = useState(false);

  function revisar(evento: FormEvent) {
    evento.preventDefault();
    const corta = texto.trim().length < 20;
    setError(corta ? "Explique la respuesta con un poco más de detalle." : undefined);
    setConfirmando(!corta);
  }

  async function enviar() {
    setEnviando(true);
    setFalla(undefined);
    try {
      await pedir(`/superadmin/reclamaciones/${r.id}/respuesta`, { metodo: "POST", datos: { respuesta: texto } });
      avisar(`Se guardó la respuesta y va en camino a ${r.correo}.`);
      recargar();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    }
    setConfirmando(false);
    setEnviando(false);
  }

  return (
    <Tarjeta className="p-4">
      <h3 className="mb-3 font-bold text-azul">Responder</h3>
      {falla && <AvisoDeError error={falla} />}
      <form onSubmit={revisar} className="grid gap-4">
        <AreaDeTexto etiqueta="Respuesta" rows={8} maxLength={5000} value={texto} onChange={(e) => setTexto(e.target.value)} error={error} ayuda="Diga qué revisaron, qué deciden y qué harán. Se envía tal como la escriba." />
        <Boton type="submit" className="justify-self-start" disabled={!texto.trim()}>Enviar respuesta</Boton>
      </form>
      {confirmando && (
        <Dialogo titulo="Enviar respuesta" alCerrar={() => setConfirmando(false)} bloqueado={enviando}>
          <Confirmacion accion="Enviar" enCurso="Enviando…" procesando={enviando} alCancelar={() => setConfirmando(false)} alConfirmar={enviar}>
            <p>Llegará por correo a <b className="wrap-anywhere">{r.correo}</b>.</p>
            <p>Queda como respuesta oficial de la hoja {r.numero}: después no se puede cambiar ni borrar.</p>
          </Confirmacion>
        </Dialogo>
      )}
    </Tarjeta>
  );
}

function Respuesta({ r, respuesta, recargar }: { r: ReclamacionCompleta; respuesta: NonNullable<ReclamacionCompleta["respuesta"]>; recargar: () => void }) {
  const [enviando, setEnviando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function reenviar() {
    setEnviando(true);
    setFalla(undefined);
    try {
      await pedir(`/superadmin/reclamaciones/${r.id}/envio`, { metodo: "POST" });
      avisar("La respuesta va en camino otra vez.");
      setTimeout(recargar, 3000);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      recargar();
    }
    setEnviando(false);
  }

  return (
    <Tarjeta className="p-4">
      <h3 className="font-bold text-azul">Respuesta enviada</h3>
      <p className="mt-2 max-w-prose leading-relaxed wrap-anywhere whitespace-pre-line">{respuesta.texto}</p>
      <p className="mt-2 text-sm text-gris">{respuesta.persona}, {fechaCompleta(respuesta.fecha)}</p>
      {falla && <Aviso tono="critico" className="mt-3" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <div className="mt-3 flex flex-wrap items-center gap-3 border-t border-linea pt-3 text-sm">
        {respuesta.enviada
          ? <p>El correo salió el {fechaCompleta(respuesta.enviada)} a {r.correo}.</p>
          : <><p className="flex-1 text-alerta-texto">El correo todavía no ha salido. Si pasaron varios minutos, vuelva a enviarlo.</p><Boton tono="linea" tamano="chico" onClick={recargar}>Actualizar</Boton><Boton tono="linea" tamano="chico" onClick={reenviar} cargando={enviando && "Enviando…"}>Volver a enviar</Boton></>}
      </div>
    </Tarjeta>
  );
}
