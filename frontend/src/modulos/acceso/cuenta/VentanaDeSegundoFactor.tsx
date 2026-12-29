"use client";

import { useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "../AvisoDeError";
import { CampoDeCodigo } from "../CampoDeCodigo";

export type Tramite = "activar" | "respaldos" | "desactivar";

const TITULOS: Record<Tramite, string> = {
  activar: "Activar segundo factor",
  respaldos: "Códigos de respaldo nuevos",
  desactivar: "Desactivar segundo factor",
};

export function VentanaDeSegundoFactor({ tramite, alCerrar, alTerminar }: { tramite: Tramite; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [clave, setClave] = useState("");
  const [codigo, setCodigo] = useState("");
  const [llave, setLlave] = useState<{ secreto: string; imagen: string }>();
  const [respaldos, setRespaldos] = useState<string[]>();
  const [copiado, setCopiado] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const pideClave = tramite === "activar" && !llave;

  async function enviar(evento: FormEvent) {
    evento.preventDefault();
    setEnviando(true);
    setFalla(undefined);
    try {
      if (pideClave) {
        setLlave(await pedir("/mi-cuenta/segundo-factor", { metodo: "POST", datos: { clave } }));
        setClave("");
      } else if (tramite === "desactivar") {
        await pedir("/mi-cuenta/segundo-factor", { metodo: "DELETE", datos: { codigo } });
        return alTerminar("Segundo factor desactivado. Desde ahora entra solo con su contraseña.");
      } else {
        const ruta = tramite === "activar" ? "confirmacion" : "respaldos";
        const datos = await pedir<{ respaldos: string[] }>(`/mi-cuenta/segundo-factor/${ruta}`, { metodo: "POST", datos: { codigo } });
        setRespaldos(datos.respaldos);
      }
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setCodigo("");
    }
    setEnviando(false);
  }

  function guardarArchivo() {
    const texto = `Códigos de respaldo de NubeCarga\nCada uno sirve una sola vez.\n\n${respaldos?.join("\n")}\n`;
    const direccion = URL.createObjectURL(new Blob([texto], { type: "text/plain;charset=utf-8" }));
    Object.assign(document.createElement("a"), { href: direccion, download: "nubecarga-codigos-de-respaldo.txt" }).click();
    setTimeout(() => URL.revokeObjectURL(direccion), 1000);
  }

  if (respaldos) {
    const terminar = () => alTerminar(tramite === "activar"
      ? "Segundo factor activado. Se cerraron sus sesiones en otros equipos."
      : "Códigos nuevos creados. Los anteriores ya no sirven.");
    return (
      <Dialogo titulo="Guarde sus códigos de respaldo" alCerrar={terminar}>
        <p className="leading-relaxed">Sirven para entrar si pierde el celular. Cada uno funciona una sola vez.</p>
        <ul className="my-4 grid gap-x-4 gap-y-1.5 rounded border border-linea bg-papel p-4 text-center font-semibold tracking-wide whitespace-nowrap tabular-nums sm:grid-cols-2">
          {respaldos.map((r) => <li key={r}>{r}</li>)}
        </ul>
        <Aviso tono="alerta" titulo="No los volveremos a mostrar">Guárdelos fuera de este equipo, no junto a su contraseña.</Aviso>
        <div className="mt-5 flex flex-wrap justify-end gap-3">
          <Boton tono="linea" onClick={() => navigator.clipboard.writeText(respaldos.join("\n")).then(() => setCopiado(true), () => setCopiado(false))}>{copiado ? "Copiados" : "Copiar"}</Boton>
          <Boton tono="linea" onClick={guardarArchivo}>Descargar</Boton>
          <Boton onClick={terminar}>Ya los guardé</Boton>
        </div>
      </Dialogo>
    );
  }

  return (
    <Dialogo titulo={TITULOS[tramite]} alCerrar={alCerrar} bloqueado={enviando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={enviar} className="grid gap-5">
        {pideClave && (
          <>
            <p className="leading-relaxed">Necesita una app autenticadora en su celular, como Google Authenticator o Microsoft Authenticator. Antes, confirme que es usted.</p>
            <Campo autoFocus etiqueta="Su contraseña" type="password" autoComplete="current-password" value={clave} onChange={(e) => setClave(e.target.value)} />
          </>
        )}
        {llave && (
          <>
            <p className="leading-relaxed">Abra su app autenticadora, elija agregar una cuenta y escanee este código.</p>
            {/* eslint-disable-next-line @next/next/no-img-element -- es una imagen secreta que llega dentro de la respuesta, no un archivo */}
            <img src={llave.imagen} alt="Código QR para su app autenticadora" width={220} height={220} className="mx-auto rounded border border-linea" />
            <details className="text-sm">
              <summary className="min-h-10 cursor-pointer py-2 font-medium text-azul">No puedo escanearlo</summary>
              <p className="text-gris">Escriba esta clave en su app, en la opción de ingresar una clave:</p>
              <p className="mt-1 font-semibold tracking-wide break-all select-all">{llave.secreto.match(/.{1,4}/g)?.join(" ")}</p>
            </details>
          </>
        )}
        {tramite === "desactivar" && <p className="leading-relaxed">Entrará solo con su contraseña: si alguien la descubre, podrá usar su cuenta. Para confirmarlo, escriba un código.</p>}
        {tramite === "respaldos" && <p className="leading-relaxed">Los códigos anteriores dejarán de servir. Para confirmarlo, escriba un código.</p>}
        {!pideClave && <CampoDeCodigo valor={codigo} alCambiar={setCodigo} soloApp={tramite === "activar"} />}
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" onClick={alCerrar} disabled={enviando}>Cancelar</Boton>
          <Boton type="submit" tono={tramite === "desactivar" ? "peligro" : "principal"} disabled={!(pideClave ? clave : codigo.trim())} cargando={enviando && "Comprobando…"}>
            {pideClave ? "Continuar" : tramite === "activar" ? "Activar" : tramite === "desactivar" ? "Desactivar" : "Crear códigos"}
          </Boton>
        </div>
      </form>
    </Dialogo>
  );
}
