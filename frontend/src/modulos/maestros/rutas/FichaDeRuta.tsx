"use client";

import Link from "next/link";
import { Route } from "lucide-react";
import { useEffect, useState, type ReactNode } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Confirmacion, Dialogo, EncabezadoDeFicha, Etiqueta, TarjetaDeDatos, TarjetaPendiente } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta, fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { PanelDeRuta } from "./PanelDeRuta";
import { ESTADOS, km, kmVirtuales, porCarretera, soles, type Ruta } from "./tipos";

const PENDIENTE = <Etiqueta>Aún no disponible</Etiqueta>;
const lugar = (l: Ruta["origen"]) => `${l.distrito}, ${l.provincia}, ${l.departamento}`;

export function FichaDeRuta({ id }: { id: string }) {
  const { puede } = useSesion();
  if (!puede("VER_RUTAS")) return <Aviso tono="alerta" titulo="No tiene permiso para ver las rutas">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido id={id} />;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const [ruta, setRuta] = useState<Ruta>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"editar" | "estado">();
  const recargar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    pedir<Ruta>(`/rutas/${encodeURIComponent(id)}`)
      .then((c) => { if (vigente) { setRuta(c); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta]);

  function abrir(cual: typeof ventana) {
    setVentana(cual);
  }
  function terminar(mensaje: string) {
    setVentana(undefined);
    avisar(mensaje);
    recargar();
  }

  return (
    <div className="grid gap-5">
      <Link href="/panel/tarifario/rutas" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a rutas</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={recargar}>Volver a intentar</Boton>}
        </div>
      )}
      {!ruta && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {ruta && (
        <>
          <EncabezadoDeFicha
            icono={Route}
            nombre={ruta.nombre}
            detalle={`${ruta.origen.distrito} → ${ruta.destino.distrito}`}
            estado={<Etiqueta tono={ESTADOS[ruta.estado].tono}>{ESTADOS[ruta.estado].nombre}</Etiqueta>}
            acciones={puede("GESTIONAR_RUTAS") && <>
              <Boton tono="linea" tamano="chico" onClick={() => abrir("estado")}>{ruta.estado === "ACTIVO" ? "Desactivar" : "Activar"}</Boton>
              <Boton tamano="chico" onClick={() => abrir("editar")}>Editar</Boton>
            </>}
          />

          <TarjetaDeDatos grupos={[
            { titulo: "Datos de la ruta", filas: [
              ["Origen", lugar(ruta.origen)],
              ["Destino", lugar(ruta.destino)],
              ["Kilómetros reales", km(ruta.km_reales)],
              ...(ruta.tarifas === undefined ? [] : [["Tarifas vigentes", ruta.tarifas || <Etiqueta key="tarifas" tono="alerta">Sin tarifa</Etiqueta>]] satisfies [string, ReactNode][]),
              ["Registrada", fechaCompleta(ruta.registrado)],
            ], nota: "Los kilómetros reales sirven para costos y tarifas. No se usan para la detracción." },
            { titulo: "Tabla oficial del MTC", filas: [
              ...(ruta.tramo ? [
                ["Tramo oficial", `Lima a ${ruta.tramo.destino}`],
                ["Por la carretera", porCarretera(ruta.tramo)],
                ["Kilómetros virtuales", kmVirtuales(ruta.tramo.km_virtual)],
                ["Valor por tonelada", soles(ruta.tramo.valor_tm)],
                ["Norma", `${ruta.tramo.norma}, desde el ${fechaCorta(ruta.tramo.desde)}`],
              ] satisfies [string, string][] : [["Tramo oficial", <span key="tramo" className="font-normal text-gris">{ruta.tramo_retirado ? `El tramo a ${ruta.tramo_retirado} ya no está en la tabla vigente` : "Sin elegir"}</span>]] satisfies [string, ReactNode][]),
              ["Corredor", PENDIENTE],
            ], nota: "Los kilómetros virtuales los fija la norma y no son la distancia real. Servirán para la detracción." },
          ]} />
          <TarjetaPendiente titulo="Movimiento" cifras={["Viajes del mes", ...(puede("VER_MARGENES") ? ["Margen"] : [])]} cuando="se llenará con los viajes." />

          {ventana === "editar" && <PanelDeRuta ruta={ruta} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
          {ventana === "estado" && <CambioDeEstado ruta={ruta} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
        </>
      )}
    </div>
  );
}

function CambioDeEstado({ ruta, alCerrar, alTerminar }: { ruta: Ruta; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [procesando, setProcesando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const activo = ruta.estado === "ACTIVO";
  const accion = activo ? "Desactivar" : "Activar";

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/rutas/${ruta.id}/desactivacion`, { metodo: activo ? "POST" : "DELETE" });
      alTerminar(activo ? `${ruta.nombre} quedó inactiva.` : `${ruta.nombre} volvió a estar activa.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={`${accion} ruta`} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={activo} accion={accion} enCurso={activo ? "Desactivando…" : "Activando…"} procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿{accion} la ruta {ruta.nombre}?</p>
        <p>{activo ? "No se podrá elegir en tarifas nuevas, ni en viajes cuando exista ese módulo. Las tarifas que ya tiene siguen vigentes y sus datos se conservan, y puede activarla cuando quiera." : "Vuelve con los mismos datos."}</p>
      </Confirmacion>
    </Dialogo>
  );
}
