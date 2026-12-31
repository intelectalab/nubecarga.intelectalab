"use client";

import { Route } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Confirmacion, Dialogo, EncabezadoDeFicha, Etiqueta, Tarjeta, TarjetaDeDatos, TarjetaPendiente } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles } from "../tarifario/conceptos";
import { Renglon } from "../tarifario/Resultado";
import { ConPermiso } from "./ConPermiso";
import { FormularioDeViaje } from "./FormularioDeViaje";
import { ESTADOS, kilos, nombreDe, placasDe, RUTA, RUTA_SOLICITUDES, type FichaViaje, type Opciones } from "./tipos";

/** Un borrador se sigue llenando; una programada se muestra y se corrige con «Editar». */
export function FichaDeViaje({ id }: { id: string }) {
  return <ConPermiso><Contenido id={id} /></ConPermiso>;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const router = useRouter();
  const [abierto, setAbierto] = useState<{ v: FichaViaje; opciones?: Opciones; vuelta: number }>();
  const [editando, setEditando] = useState(false);
  const [descartando, setDescartando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const programa = puede("PROGRAMAR_VIAJES");

  useEffect(() => {
    let vigente = true;
    pedir<FichaViaje>(`/viajes/${encodeURIComponent(id)}`)
      .then(async (v) => ({ v, opciones: programa && v.se_edita ? await pedir<Opciones>("/viajes/opciones") : undefined, vuelta }))
      .then((nuevo) => { if (vigente) { setAbierto(nuevo); setEditando(false); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta, programa]);

  // Next guarda la página oculta al salir: al volver se pide de nuevo, sin cambios a medio escribir.
  useEffect(() => () => { setAbierto(undefined); setEditando(false); setDescartando(false); }, []);

  const v = abierto?.v;
  const borrador = v?.estado === "BORRADOR";
  const placas = v && placasDe(v);
  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={RUTA} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a órdenes de viaje</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((n) => n + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!v && !falla && <p role="status" className="text-gris">Cargando la orden…</p>}
      {v && (
        <>
          <EncabezadoDeFicha
            icono={Route}
            nombre={nombreDe(v)}
            detalle={`${v.cliente} · ${v.ruta}`}
            estado={<Etiqueta ajustar tono={ESTADOS[v.estado].tono}>{ESTADOS[v.estado].nombre}</Etiqueta>}
            acciones={abierto.opciones && !editando && (borrador ? <Boton tono="linea" tamano="chico" onClick={() => setDescartando(true)}>Descartar borrador</Boton> : <Boton tono="linea" tamano="chico" onClick={() => setEditando(true)}>Editar</Boton>)}
          />
          {abierto.opciones && (borrador || editando) ? (
            <FormularioDeViaje key={abierto.vuelta} opciones={abierto.opciones} guardado={v} alCancelar={editando ? () => setEditando(false) : undefined} alGuardar={(nuevo, programo) => {
              avisar(!programo ? "Se guardó el borrador." : borrador ? `Se programó la orden ${nuevo.numero}.` : `Se guardaron los cambios de la orden ${nuevo.numero}.`);
              setVuelta((n) => n + 1);
            }} />
          ) : (
            <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
              <TarjetaDeDatos grupos={[
                { titulo: "Viaje", filas: [
                  ["Cliente", v.cliente],
                  ["Ruta", `${v.ruta} (${v.km.toLocaleString("es-PE")} km)`],
                  ["Se recoge en", <>{v.origen_direccion ?? "Sin dirección"}<span className="block font-normal text-gris">{v.origen_distrito}</span></>],
                  ["Se entrega en", <>{v.destino_direccion ?? "Sin dirección"}<span className="block font-normal text-gris">{v.destino_distrito}</span></>],
                  ["Sale", v.salida ? fechaCompleta(v.salida) : "Sin fecha"],
                  ["Termina (estimado)", v.fin ? fechaCompleta(v.fin) : "Sin fecha"],
                  ["Regreso", v.vuelve_vacio ? "Vuelve vacío" : "No se incluye"],
                  ["Sucursal", v.sucursal ?? "Toda la empresa"],
                ] },
                { titulo: "Unidad y conductor", filas: [
                  ["Unidad", placas ?? "Sin asignar"],
                  ["Configuración", v.configuracion ?? "—"],
                  ["Conductor", v.conductor ?? "Sin asignar"],
                  ["Carga útil de la unidad", kilos(v.carga_util_kg)],
                  ["Carga útil según la norma", v.carga_util_norma_kg === null ? "No figura" : kilos(v.carga_util_norma_kg)],
                ] },
                { titulo: "Carga", filas: [
                  ["Tipo", v.carga],
                  ["Qué se lleva", v.descripcion_carga ?? "Sin detalle"],
                  ["Declarado", v.declarado ?? "Sin declarar"],
                  ["Peso", kilos(v.peso_kg)],
                ] },
                { titulo: "Registro", filas: [
                  ["Solicitud", v.solicitud ? <Link href={`${RUTA_SOLICITUDES}/${v.solicitud_id}`} className="text-azul hover:underline">{v.solicitud}</Link> : "Sin solicitud"],
                  ["Creada por", `${v.autor}, ${fechaCompleta(v.creada)}`],
                  ["Programada por", v.programada ? `${v.programador}, ${fechaCompleta(v.programada)}` : "Todavía no"],
                ] },
              ]} />
              <div className="grid grid-cols-1 gap-5">
                <Tarjeta>
                  <div className="flex flex-wrap items-center justify-between gap-2 border-b border-linea px-4 py-3">
                    <h3 className="font-bold text-azul">Flete</h3>
                    {v.fuera_de_tarifario && <Etiqueta tono="alerta">Fuera de tarifario</Etiqueta>}
                  </div>
                  {v.subtotal === null ? <p className="p-4 text-gris">Todavía sin precio.</p> : (
                    <dl className="px-4 py-1">
                      <Renglon nombre="Flete" detalle={v.origen_precio === "COTIZACION" ? `Acordado en ${v.cotizacion}` : v.origen_precio === "MANUAL" ? "Precio escrito a mano" : "Según el Tarifario"} valor={soles(v.solo_flete ?? 0)} />
                      {v.recargos.map((x) => <Renglon key={x.tipo} nombre={x.nombre} detalle={x.horas === null ? undefined : `${x.horas} ${x.horas === 1 ? "hora" : "horas"}`} valor={soles(x.monto)} />)}
                      <Renglon grande nombre="Subtotal sin IGV" valor={soles(v.subtotal)} />
                    </dl>
                  )}
                </Tarjeta>
                <TarjetaPendiente titulo="Durante y después del viaje" cifras={["Guía", "Hitos", "Incidencias", "Detracción", "Gastos", "Liquidación"]} cuando="se llenará al construir el seguimiento del viaje, las guías y la liquidación." />
              </div>
            </div>
          )}
          {descartando && <Descarte v={v} alCerrar={() => setDescartando(false)} alTerminar={() => { avisar("Se descartó el borrador."); router.replace(RUTA); }} />}
        </>
      )}
    </div>
  );
}

function Descarte({ v, alCerrar, alTerminar }: { v: FichaViaje; alCerrar: () => void; alTerminar: () => void }) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/viajes/${v.id}`, { metodo: "DELETE" });
      alTerminar();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Descartar borrador" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Descartar" enCurso="Descartando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p>El borrador para <strong>{v.cliente}</strong> saldrá de la lista y no se podrá recuperar.</p>
        {v.solicitud && <p>La solicitud {v.solicitud} volverá a quedar pendiente.</p>}
      </Confirmacion>
    </Dialogo>
  );
}
