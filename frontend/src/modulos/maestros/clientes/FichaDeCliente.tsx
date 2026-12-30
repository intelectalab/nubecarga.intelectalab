"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Confirmacion, Dialogo, Etiqueta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { PanelDeCliente } from "./PanelDeCliente";
import { ESTADOS, plazo, type Cliente } from "./tipos";

export function FichaDeCliente({ id }: { id: string }) {
  const { puede } = useSesion();
  if (!puede("GESTIONAR_CLIENTES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver los clientes">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido id={id} />;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const [cliente, setCliente] = useState<Cliente>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"editar" | "estado">();
  const [hecho, setHecho] = useState<string>();

  useEffect(() => {
    let vigente = true;
    pedir<Cliente>(`/clientes/${encodeURIComponent(id)}`)
      .then((c) => { if (vigente) { setCliente(c); setFalla(undefined); } })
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
  const activo = cliente?.estado === "ACTIVO";
  const pendientes = ["Órdenes de viaje", "Facturado", ...(puede("VER_MARGENES") ? ["Margen"] : []), "Por cobrar", "Días en que suele pagar"];
  return (
    <div className="grid gap-5">
      <Link href="/panel/clientes" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a clientes</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>}
        </div>
      )}
      {!cliente && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {hecho && <Aviso tono="ok">{hecho}</Aviso>}
      {cliente && (
        <>
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
              <h2 className="text-2xl font-extrabold tracking-tight wrap-break-word text-azul">{cliente.razon_social}</h2>
              <p className="mt-1 flex flex-wrap items-center gap-3">
                <span className="tabular-nums">{cliente.tipo_documento} {cliente.numero_documento}</span>
                <Etiqueta tono={ESTADOS[cliente.estado].tono}>{ESTADOS[cliente.estado].nombre}</Etiqueta>
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <Boton tono="linea" tamano="chico" onClick={() => abrir("estado")}>{activo ? "Desactivar" : "Activar"}</Boton>
              <Boton tamano="chico" onClick={() => abrir("editar")}>Editar</Boton>
            </div>
          </div>

          <div className="grid items-start gap-5 xl:grid-cols-2">
            <TarjetaDeDatos titulo="Datos del cliente" filas={[
              ["Dirección", cliente.direccion ?? vacio],
              ["Distrito", cliente.distrito ? `${cliente.distrito.distrito}, ${cliente.distrito.provincia}, ${cliente.distrito.departamento}` : vacio],
              ["Plazo de pago", plazo(cliente.condicion_pago_dias)],
              ["Registrado", fechaCompleta(cliente.registrado)],
            ]} />
            <TarjetaDeDatos titulo="Contacto" filas={[
              ["Persona", cliente.contacto_nombre ?? vacio],
              ["Teléfono", cliente.contacto_telefono ? <a className="text-azul hover:underline" href={`tel:${cliente.contacto_telefono.replace(/[^\d+]/g, "")}`}>{cliente.contacto_telefono}</a> : vacio],
              ["Correo", cliente.contacto_email ? <a className="text-azul hover:underline" href={`mailto:${cliente.contacto_email}`}>{cliente.contacto_email}</a> : vacio],
            ]} />
            <div className="xl:col-span-2">
              <TarjetaDeDatos titulo="Movimiento" filas={pendientes.map((nombre) => [nombre, <Etiqueta key={nombre}>Aún no disponible</Etiqueta>])} nota="Se llenará cuando existan los viajes, la facturación y las cobranzas." />
            </div>
          </div>

          {ventana === "editar" && <PanelDeCliente cliente={cliente} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
          {ventana === "estado" && <CambioDeEstado cliente={cliente} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
        </>
      )}
    </div>
  );
}

function CambioDeEstado({ cliente, alCerrar, alTerminar }: { cliente: Cliente; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [procesando, setProcesando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const activo = cliente.estado === "ACTIVO";
  const accion = activo ? "Desactivar" : "Activar";

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/clientes/${cliente.id}/desactivacion`, { metodo: activo ? "POST" : "DELETE" });
      alTerminar(activo ? `${cliente.razon_social} quedó inactivo.` : `${cliente.razon_social} volvió a estar activo.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={`${accion} cliente`} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={activo} accion={accion} enCurso={activo ? "Desactivando…" : "Activando…"} procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿{accion} a {cliente.razon_social}?</p>
        <p>{activo ? "No se podrá elegir en viajes nuevos cuando exista ese módulo. Sus datos y su historial se conservan, y puede activarlo cuando quiera." : "Se podrá elegir otra vez en viajes nuevos, con los mismos datos."}</p>
      </Confirmacion>
    </Dialogo>
  );
}
