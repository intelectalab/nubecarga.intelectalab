"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Confirmacion, Dialogo, Etiqueta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { PanelDeRuta } from "./PanelDeRuta";
import { ESTADOS, km, type Ruta } from "./tipos";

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
  const [hecho, setHecho] = useState<string>();
  const recargar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    pedir<Ruta>(`/rutas/${encodeURIComponent(id)}`)
      .then((c) => { if (vigente) { setRuta(c); setFalla(undefined); } })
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
      <Link href="/panel/rutas" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a rutas</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={recargar}>Volver a intentar</Boton>}
        </div>
      )}
      {!ruta && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {hecho && <Aviso tono="ok">{hecho}</Aviso>}
      {ruta && (
        <>
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
              <h2 className="text-2xl font-extrabold tracking-tight wrap-anywhere text-azul">{ruta.nombre}</h2>
              <p className="mt-1 flex flex-wrap items-center gap-3">
                <span>{ruta.origen.distrito} → {ruta.destino.distrito}</span>
                <Etiqueta tono={ESTADOS[ruta.estado].tono}>{ESTADOS[ruta.estado].nombre}</Etiqueta>
              </p>
            </div>
            {puede("GESTIONAR_RUTAS") && <div className="flex flex-wrap gap-2">
              <Boton tono="linea" tamano="chico" onClick={() => abrir("estado")}>{ruta.estado === "ACTIVO" ? "Desactivar" : "Activar"}</Boton>
              <Boton tamano="chico" onClick={() => abrir("editar")}>Editar</Boton>
            </div>}
          </div>

          <div className="grid items-start gap-5 xl:grid-cols-2">
            <TarjetaDeDatos titulo="Datos de la ruta" filas={[
              ["Origen", lugar(ruta.origen)],
              ["Destino", lugar(ruta.destino)],
              ["Kilómetros reales", km(ruta.km_reales)],
              ["Registrada", fechaCompleta(ruta.registrado)],
            ]} nota="Los kilómetros reales sirven para costos y tarifas. No se usan para la detracción." />
            <TarjetaDeDatos titulo="Tabla oficial del MTC" filas={["Tramo oficial", "Kilómetros virtuales", "Valor por tonelada", "Corredor"].map((d) => [d, PENDIENTE])} nota="Se verá al cargar la tabla vigente. Los kilómetros virtuales los fija la norma y no son la distancia real." />
            <TarjetaDeDatos titulo="Tarifas y movimiento" filas={["Tarifas vigentes", "Viajes del mes", ...(puede("VER_MARGENES") ? ["Margen"] : [])].map((d) => [d, PENDIENTE])} nota="Se irá llenando con las tarifas y los viajes." />
          </div>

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
        <p>{activo ? "No se podrá elegir en viajes ni tarifas nuevas cuando existan esos módulos. Sus datos se conservan, y puede activarla cuando quiera." : "Vuelve con los mismos datos."}</p>
      </Confirmacion>
    </Dialogo>
  );
}
