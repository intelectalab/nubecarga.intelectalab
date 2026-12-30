"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Confirmacion, Dialogo, Etiqueta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { DocumentosAdjuntos } from "@/modulos/documentos/DocumentosAdjuntos";
import { PanelDeConductor } from "./PanelDeConductor";
import { situacion, type Conductor } from "./tipos";
import { Vigencia } from "./Vigencia";

const PENDIENTE = <Etiqueta>Aún no disponible</Etiqueta>;

export function FichaDeConductor({ id }: { id: string }) {
  const { puede } = useSesion();
  if (!puede("GESTIONAR_CONDUCTORES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver los conductores">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido id={id} />;
}

function Contenido({ id }: { id: string }) {
  const [conductor, setConductor] = useState<Conductor>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"editar" | "estado">();
  const [hecho, setHecho] = useState<string>();
  const recargar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    pedir<Conductor>(`/conductores/${encodeURIComponent(id)}`)
      .then((c) => { if (vigente) { setConductor(c); setFalla(undefined); } })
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
    recargar();
  }

  return (
    <div className="grid gap-5">
      <Link href="/panel/conductores" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a conductores</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={recargar}>Volver a intentar</Boton>}
        </div>
      )}
      {!conductor && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {hecho && <Aviso tono="ok">{hecho}</Aviso>}
      {conductor && (
        <>
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
              <h2 className="text-2xl font-extrabold tracking-tight wrap-anywhere text-azul">{conductor.nombre}</h2>
              <p className="mt-1 flex flex-wrap items-center gap-3">
                <span>{conductor.tipo_documento === "DNI" ? "DNI" : "Carné de extranjería"} {conductor.numero_documento}</span>
                <Etiqueta tono={situacion(conductor).tono}>{situacion(conductor).nombre}</Etiqueta>
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <Boton tono="linea" tamano="chico" onClick={() => abrir("estado")}>{conductor.estado === "ACTIVO" ? "Desactivar" : "Activar"}</Boton>
              <Boton tamano="chico" onClick={() => abrir("editar")}>Editar</Boton>
            </div>
          </div>

          {conductor.estado === "ACTIVO" && conductor.problemas.length > 0 && (
            <Aviso tono="critico" titulo={`No puede salir a ruta: ${conductor.problemas.join(". ")}.`}>Suba o renueve lo que falta en «Documentos» y quedará habilitado en el momento. No admite excepción.</Aviso>
          )}

          <DocumentosAdjuntos
            ruta={`/conductores/${conductor.id}`} titular={conductor.nombre} gestiona alCambiar={recargar}
            alRetirar="El conductor quedará como no habilitado hasta que suba otro."
            nota="Sin licencia y SCTR vigentes, el conductor no está habilitado. El sistema impedirá asignarlo cuando existan los viajes."
          />

          <div className="grid items-start gap-5 xl:grid-cols-2">
            <TarjetaDeDatos titulo="Datos del conductor" filas={[
              ["Nombres", conductor.nombres],
              ["Apellidos", conductor.apellidos],
              ["Teléfono", conductor.telefono ?? <span className="font-normal text-gris">Sin registrar</span>],
              ["Categoría de licencia", conductor.licencia?.categoria ?? <span className="font-normal text-gris">Sin licencia</span>],
              ["Licencia vence", <Vigencia key="l" de={conductor.licencia} />],
              ["SCTR vence", <Vigencia key="s" de={conductor.sctr} />],
              ["Registrado", fechaCompleta(conductor.registrado)],
            ]} />
            <TarjetaDeDatos titulo="Cumplimiento y movimiento" filas={["Unidades que puede manejar", "MATPEL (carga peligrosa)", "Examen médico", "Antecedentes", "Papeletas de 12 meses", "Órdenes y kilómetros del mes", "Bonos"].map((d) => [d, PENDIENTE])} nota="Se irá llenando con los viajes, las multas y el resto del legajo." />
          </div>

          {ventana === "editar" && <PanelDeConductor conductor={conductor} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
          {ventana === "estado" && <CambioDeEstado conductor={conductor} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
        </>
      )}
    </div>
  );
}

function CambioDeEstado({ conductor, alCerrar, alTerminar }: { conductor: Conductor; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [procesando, setProcesando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const activo = conductor.estado === "ACTIVO";
  const accion = activo ? "Desactivar" : "Activar";

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/conductores/${conductor.id}/desactivacion`, { metodo: activo ? "POST" : "DELETE" });
      alTerminar(activo ? `${conductor.nombre} quedó inactivo.` : `${conductor.nombre} volvió a estar activo.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={`${accion} conductor`} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={activo} accion={accion} enCurso={activo ? "Desactivando…" : "Activando…"} procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿{accion} a {conductor.nombre}?</p>
        <p>{activo ? "No se podrá elegir en viajes nuevos cuando exista ese módulo, y sus documentos saldrán de la matriz de vencimientos. Sus datos se conservan, y puede activarlo cuando quiera." : "Vuelve con los mismos datos y documentos. Para salir a ruta necesita la licencia y el SCTR vigentes."}</p>
      </Confirmacion>
    </Dialogo>
  );
}
