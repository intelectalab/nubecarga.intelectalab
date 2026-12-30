"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Confirmacion, Dialogo, Etiqueta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { DocumentosAdjuntos } from "@/modulos/documentos/DocumentosAdjuntos";
import { PanelDeUnidad } from "./PanelDeUnidad";
import { ESTADOS, kilos, marcaYModelo, nombreDeTipo, type Unidad } from "./tipos";

const PENDIENTE = <Etiqueta>Aún no disponible</Etiqueta>;

export function FichaDeUnidad({ id }: { id: string }) {
  const { puede } = useSesion();
  if (!puede("VER_UNIDADES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver las unidades">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido id={id} />;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const [unidad, setUnidad] = useState<Unidad>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"editar" | "estado">();
  const [hecho, setHecho] = useState<string>();

  useEffect(() => {
    let vigente = true;
    pedir<Unidad>(`/unidades/${encodeURIComponent(id)}`)
      .then((u) => { if (vigente) { setUnidad(u); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta]);

  function abrir(cual: typeof ventana) {
    setHecho(undefined);
    setVentana(cual);
  }
  function terminar(mensaje: string) {
    setVentana(undefined);
    setHecho(mensaje);
    setVuelta((v) => v + 1);
  }

  const vacio = <span className="font-normal text-gris">Sin registrar</span>;
  return (
    <div className="grid gap-5">
      <Link href="/panel/unidades" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a unidades</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!unidad && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {hecho && <Aviso tono="ok">{hecho}</Aviso>}
      {unidad && (
        <>
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
              <h2 className="text-2xl font-extrabold tracking-tight text-azul">{unidad.placa}</h2>
              <p className="mt-1 flex flex-wrap items-center gap-3">
                <span>{[nombreDeTipo(unidad), marcaYModelo(unidad), unidad.anio].filter(Boolean).join(" · ")}</span>
                <Etiqueta tono={ESTADOS[unidad.estado].tono}>{ESTADOS[unidad.estado].nombre}</Etiqueta>
              </p>
            </div>
            {puede("GESTIONAR_UNIDADES") && (
              <div className="flex flex-wrap gap-2">
                <Boton tono="linea" tamano="chico" onClick={() => abrir("estado")}>{unidad.estado === "ACTIVO" ? "Desactivar" : "Activar"}</Boton>
                <Boton tamano="chico" onClick={() => abrir("editar")}>Editar</Boton>
              </div>
            )}
          </div>

          <div className="grid items-start gap-5 xl:grid-cols-2">
            <TarjetaDeDatos titulo="Datos de la unidad" filas={[
              ["Tipo", nombreDeTipo(unidad)],
              ["Configuración", unidad.configuracion],
              ["Carga útil real", unidad.carga_util_kg === null ? (unidad.tipo === "TRACTO" ? <span className="font-normal text-gris">La pone la carreta</span> : vacio) : kilos(unidad.carga_util_kg)],
              ["Marca y modelo", marcaYModelo(unidad) || vacio],
              ["Año", unidad.anio ?? vacio],
              ["Propiedad", unidad.propio ? "Propia" : "De terceros"],
              ["Registrada", fechaCompleta(unidad.registrado)],
            ]} />
            <TarjetaDeDatos titulo="Movimiento" filas={["Kilometraje", "Costo por km", "Disponibilidad", "Historial de viajes y taller"].map((d) => [d, PENDIENTE])} nota="Se llenará cuando existan los viajes, el combustible y el taller." />
            <div className="xl:col-span-2">
              {/* Al cambiar de tracto a camión, o la placa, se vuelve a pedir. */}
              <DocumentosAdjuntos
                key={vuelta} ruta={`/unidades/${unidad.id}`} titular={unidad.placa} gestiona={puede("GESTIONAR_UNIDADES")}
                alRetirar="La unidad quedará sin este documento y dejará de avisarse su vencimiento."
                nota="Por ahora un documento vencido de la unidad solo se advierte."
              />
            </div>
          </div>

          {ventana === "editar" && <PanelDeUnidad unidad={unidad} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
          {ventana === "estado" && <CambioDeEstado unidad={unidad} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
        </>
      )}
    </div>
  );
}

function CambioDeEstado({ unidad, alCerrar, alTerminar }: { unidad: Unidad; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [procesando, setProcesando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const activa = unidad.estado === "ACTIVO";
  const accion = activa ? "Desactivar" : "Activar";

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/unidades/${unidad.id}/desactivacion`, { metodo: activa ? "POST" : "DELETE" });
      alTerminar(activa ? `${unidad.placa} quedó inactiva.` : `${unidad.placa} volvió a estar activa.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={`${accion} unidad`} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={activa} accion={accion} enCurso={activa ? "Desactivando…" : "Activando…"} procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿{accion} la unidad {unidad.placa}?</p>
        <p>{activa ? "No se podrá elegir en viajes nuevos cuando exista ese módulo. Sus datos y su historial se conservan, y puede activarla cuando quiera." : "Se podrá elegir otra vez en viajes nuevos, con los mismos datos."}</p>
      </Confirmacion>
    </Dialogo>
  );
}
