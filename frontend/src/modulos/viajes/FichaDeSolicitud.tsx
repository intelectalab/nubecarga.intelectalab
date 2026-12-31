"use client";

import { ClipboardList } from "lucide-react";
import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { AreaDeTexto, Aviso, Boton, Confirmacion, Dialogo, EncabezadoDeFicha, EnlaceBoton, Etiqueta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles } from "../tarifario/conceptos";
import { ConPermiso } from "./ConPermiso";
import { FormularioDeSolicitud } from "./FormularioDeSolicitud";
import { diaDe, ESTADOS_DE_SOLICITUD, kilos, nombreDe, RUTA, RUTA_SOLICITUDES, type FichaSolicitud, type Opciones } from "./tipos";

export function FichaDeSolicitud({ id }: { id: string }) {
  return <ConPermiso><Contenido id={id} /></ConPermiso>;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const [s, setS] = useState<FichaSolicitud>();
  const [opciones, setOpciones] = useState<Opciones>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [anulando, setAnulando] = useState(false);
  const [abriendo, setAbriendo] = useState(false);
  const recargar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    pedir<FichaSolicitud>(`/solicitudes-flete/${encodeURIComponent(id)}`)
      .then((nueva) => { if (vigente) { setS(nueva); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta]);

  // Next guarda la página oculta al salir: al volver se pide de nuevo.
  useEffect(() => () => { setS(undefined); setOpciones(undefined); setAnulando(false); setAbriendo(false); }, []);

  async function editar() {
    setAbriendo(true);
    try {
      setOpciones(await pedir<Opciones>("/viajes/opciones"));
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setAbriendo(false);
    }
  }

  const gestiona = puede("PROGRAMAR_VIAJES") && s?.estado === "PENDIENTE";
  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={RUTA_SOLICITUDES} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a solicitudes</Link>
      {falla && <AvisoDeError error={falla} />}
      {!s && !falla && <p role="status" className="text-gris">Cargando la solicitud…</p>}
      {s && (
        <>
          <EncabezadoDeFicha
            icono={ClipboardList}
            nombre={`Solicitud ${s.numero}`}
            detalle={`${s.cliente} · para el ${diaDe(s.fecha_requerida)}`}
            estado={<Etiqueta ajustar tono={ESTADOS_DE_SOLICITUD[s.estado].tono}>{ESTADOS_DE_SOLICITUD[s.estado].nombre}</Etiqueta>}
            acciones={gestiona && !opciones && <>
              <Boton tono="linea" tamano="chico" onClick={() => setAnulando(true)}>Anular</Boton>
              <Boton tono="linea" tamano="chico" cargando={abriendo && "Abriendo…"} onClick={editar}>Editar</Boton>
              <EnlaceBoton tamano="chico" href={`${RUTA}/nueva?solicitud=${s.id}`}>Crear orden de viaje</EnlaceBoton>
            </>}
          />
          {s.atrasada && <Aviso tono="alerta" titulo="La fecha pedida ya pasó">Acuerde otra con el cliente, o anule la solicitud si ya no va.</Aviso>}
          {s.motivo_anulacion && <Aviso titulo="Solicitud anulada">Motivo: {s.motivo_anulacion}</Aviso>}
          {opciones ? (
            <FormularioDeSolicitud opciones={opciones} guardada={s} alCancelar={() => setOpciones(undefined)} alGuardar={() => { setOpciones(undefined); avisar(`Se guardaron los cambios de ${s.numero}.`); recargar(); }} />
          ) : (
            <TarjetaDeDatos grupos={[
              { titulo: "Pedido", filas: [
                ["Cliente", s.cliente],
                ["Ruta", s.ruta],
                ["La necesita", diaDe(s.fecha_requerida)],
                ["Se recoge en", <>{s.origen_direccion ?? "Sin dirección"}<span className="block font-normal text-gris">{s.origen_distrito}</span></>],
                ["Se entrega en", <>{s.destino_direccion ?? "Sin dirección"}<span className="block font-normal text-gris">{s.destino_distrito}</span></>],
                ["Sucursal", s.sucursal ?? "Toda la empresa"],
              ] },
              { titulo: "Carga", filas: [
                ["Tipo", s.carga],
                ["Qué se lleva", s.descripcion_carga ?? "Sin detalle"],
                ["Declarado", s.declarado ?? "Sin declarar"],
                ["Peso", kilos(s.peso_kg)],
              ] },
              { titulo: "Seguimiento", filas: [
                ["Cotización", s.cotizacion ? `${s.cotizacion}, ${soles(s.cotizacion_subtotal ?? 0)} sin IGV` : "Sin cotización: se usa el Tarifario"],
                ["Orden de viaje", s.orden ? <Link href={`${RUTA}/${s.orden.id}`} className="text-azul hover:underline">{nombreDe(s.orden)}</Link> : s.estado === "ATENDIDA" ? "De otra sucursal" : "Todavía no tiene"],
                ["Registrada por", `${s.autor}, ${fechaCompleta(s.creada)}`],
              ] },
            ]} />
          )}
          {anulando && <Anulacion s={s} alCerrar={() => setAnulando(false)} alTerminar={() => { setAnulando(false); avisar(`Se anuló la solicitud ${s.numero}.`); recargar(); }} />}
        </>
      )}
    </div>
  );
}

function Anulacion({ s, alCerrar, alTerminar }: { s: FichaSolicitud; alCerrar: () => void; alTerminar: () => void }) {
  const [motivo, setMotivo] = useState("");
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    if (!motivo.trim()) return setError("Escriba por qué se anula.");
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/solicitudes-flete/${s.id}/anulacion`, { metodo: "POST", datos: { motivo: motivo.trim() } });
      alTerminar();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Anular solicitud" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Anular" enCurso="Anulando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p>La solicitud {s.numero} de <strong>{s.cliente}</strong> quedará anulada y ya no se podrá programar. No se puede deshacer.</p>
        <AreaDeTexto etiqueta="Motivo" rows={2} maxLength={300} value={motivo} error={error} disabled={procesando} onChange={(e) => { setMotivo(e.target.value); setError(undefined); }} />
      </Confirmacion>
    </Dialogo>
  );
}
