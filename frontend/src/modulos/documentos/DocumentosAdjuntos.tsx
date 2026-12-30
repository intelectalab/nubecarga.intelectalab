"use client";

import { useEffect, useState } from "react";
import { Aviso, Boton, Confirmacion, Dialogo, Etiqueta, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta, fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { PanelDeDocumento } from "./PanelDeDocumento";
import { cuantoFalta, ESTADOS, type Casillero, type Documento } from "./tipos";

type Respuesta = { documentos: Casillero[]; historial: Documento[] };
type Ventana = { cual: "subir" | "corregir" | "retirar"; casillero: Casillero };

/** Los documentos que debe tener una unidad o un conductor, dentro de su ficha. */
export function DocumentosAdjuntos({ ruta, titular, gestiona, alRetirar, nota, alCambiar }: {
  /** De quién son, en la API: «/unidades/…» o «/conductores/…». */
  ruta: string;
  titular: string;
  gestiona: boolean;
  /** Qué pasa si se queda sin un documento. */
  alRetirar: string;
  nota: string;
  /** Para actualizar lo que depende de los documentos en el resto de la ficha. */
  alCambiar?: () => void;
}) {
  const [datos, setDatos] = useState<Respuesta>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<Ventana>();
  const [hecho, setHecho] = useState<string>();
  const [abriendo, setAbriendo] = useState<string>();
  const [sinAbrir, setSinAbrir] = useState<ErrorDeApi>();

  useEffect(() => {
    let vigente = true;
    pedir<Respuesta>(`${ruta}/documentos`)
      .then((d) => { if (vigente) { setDatos(d); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [ruta, vuelta]);

  function abrir(nueva: Ventana) {
    setHecho(undefined);
    setSinAbrir(undefined);
    setVentana(nueva);
  }
  function terminar(mensaje: string) {
    setVentana(undefined);
    setHecho(mensaje);
    setVuelta((v) => v + 1);
    alCambiar?.();
  }

  async function ver(documento: Documento) {
    // La pestaña se abre con el clic: si se espera a la API, el navegador la bloquea.
    const pestana = window.open("", "_blank");
    if (pestana) pestana.opener = null;
    setAbriendo(documento.id);
    setSinAbrir(undefined);
    try {
      const { url } = await pedir<{ url: string }>(`/documentos/${documento.id}/enlace`);
      if (pestana) pestana.location.replace(url);
      else window.location.assign(url);
    } catch (causa) {
      pestana?.close();
      setSinAbrir(comoErrorDeApi(causa));
    } finally {
      setAbriendo(undefined);
    }
  }
  const botonVer = (d: Documento) => <Boton tono="linea" tamano="chico" onClick={() => ver(d)} cargando={abriendo === d.id && "Abriendo…"} aria-label={`Ver ${d.nombre}, número ${d.numero}`}>Ver</Boton>;

  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold">Documentos</h3>
      {(hecho || sinAbrir) && (
        <div className="px-4 pt-4">
          {hecho && <Aviso tono="ok">{hecho}</Aviso>}
          {sinAbrir && <Aviso tono="critico" titulo={sinAbrir.partes.titulo}>{sinAbrir.partes.detalle}</Aviso>}
        </div>
      )}
      {falla && (
        <div className="p-4">
          <AvisoDeError error={falla} />
          <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>
        </div>
      )}
      {!datos && !falla && <p role="status" className="px-4 py-10 text-center text-gris">Cargando…</p>}
      {datos && (
        <ul className="divide-y divide-linea">
          {datos.documentos.map((c) => (
            <li key={c.tipo} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3">
              <div className="min-w-48 flex-1">
                <p className="font-semibold">{c.nombre}</p>
                <p className="text-sm wrap-anywhere text-gris">{c.en_uso ? `${c.en_uso.categoria ? `Categoría ${c.en_uso.categoria}, ` : ""}N.º ${c.en_uso.numero}${c.en_uso.cubre > 1 ? `. Cubre a ${c.en_uso.cubre} conductores` : ""}` : "Sin subir"}</p>
              </div>
              {c.en_uso && (
                <div className="flex min-w-60 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
                  <Etiqueta tono={ESTADOS[c.en_uso.estado].tono}>{ESTADOS[c.en_uso.estado].nombre}</Etiqueta>
                  <span className="text-sm">
                    {c.en_uso.fecha_vencimiento && c.en_uso.dias !== null ? <>{fechaCorta(c.en_uso.fecha_vencimiento)}<span className="block text-gris">{cuantoFalta(c.en_uso.dias)}</span></> : <span className="text-gris">No vence</span>}
                  </span>
                </div>
              )}
              <div className="flex flex-wrap gap-2 max-sm:grid max-sm:w-full max-sm:grid-cols-2">
                {c.en_uso && botonVer(c.en_uso)}
                {gestiona && c.en_uso && <Boton tono="linea" tamano="chico" aria-label={`Corregir ${c.nombre}`} onClick={() => abrir({ cual: "corregir", casillero: c })}>Corregir</Boton>}
                {gestiona && c.en_uso && <Boton tono="linea" tamano="chico" aria-label={`Retirar ${c.nombre}`} onClick={() => abrir({ cual: "retirar", casillero: c })}>Retirar</Boton>}
                {gestiona && <Boton tono={c.en_uso ? "linea" : "principal"} tamano="chico" aria-label={`${c.en_uso ? "Renovar" : "Subir"} ${c.nombre}`} onClick={() => abrir({ cual: "subir", casillero: c })}>{c.en_uso ? "Renovar" : "Subir"}</Boton>}
              </div>
            </li>
          ))}
        </ul>
      )}
      {datos && datos.historial.length > 0 && (
        <details className="border-t border-linea">
          <summary className="cursor-pointer px-4 py-3 font-semibold text-azul">Historial ({datos.historial.length})</summary>
          <ul className="divide-y divide-linea border-t border-linea">
            {datos.historial.map((d) => (
              <li key={d.id} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 text-sm">
                <div className="min-w-60 flex-1">
                  <p className="font-medium wrap-anywhere">{d.nombre}{d.categoria && ` ${d.categoria}`}, N.º {d.numero}</p>
                  <p className="text-gris">{d.fecha_vencimiento ? `Vencía el ${fechaCorta(d.fecha_vencimiento)}. ` : ""}Lo subió {d.subido_por}. {d.motivo === "RENOVADO" ? "Renovado" : "Retirado"}{d.archivado ? `: ${fechaCompleta(d.archivado)}` : ""}</p>
                </div>
                {botonVer(d)}
              </li>
            ))}
          </ul>
        </details>
      )}
      <p className="border-t border-linea px-4 py-3 text-sm text-gris">Próximo: de 30 a 8 días. Crítico: 7 días o menos. {nota}</p>

      {ventana && ventana.cual !== "retirar" && <PanelDeDocumento modo={ventana.cual} ruta={ruta} titular={titular} casillero={ventana.casillero} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
      {ventana?.cual === "retirar" && ventana.casillero.en_uso && <Retiro documento={ventana.casillero.en_uso} titular={titular} consecuencia={alRetirar} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
    </Tarjeta>
  );
}

function Retiro({ documento, titular, consecuencia, alCerrar, alTerminar }: { documento: Documento; titular: string; consecuencia: string; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [procesando, setProcesando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/documentos/${documento.id}`, { metodo: "DELETE" });
      alTerminar(`Se retiró: ${documento.nombre}. Quedó en el historial.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Retirar documento" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Retirar" enCurso="Retirando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿Retirar {documento.nombre} de {titular}?</p>
        <p>{consecuencia} El archivo se conserva en el historial, pero no se puede volver a poner en uso: tendría que subirlo otra vez.</p>
      </Confirmacion>
    </Dialogo>
  );
}
