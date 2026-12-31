"use client";

import { useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Confirmacion, Dialogo, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { useLista } from "@/lib/useLista";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { ConPermiso } from "../ConPermiso";
import { PanelDeTercero, type Tercero } from "./PanelDeTercero";

const SIN_FILTROS = { estado: "" };
type Abierta = { cual: "registrar" } | { cual: "editar" | "estado"; t: Tercero };

export function PantallaTerceros() {
  return <ConPermiso><Contenido /></ConPermiso>;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const gestiona = puede("PROGRAMAR_VIAJES");
  const lista = useLista<Tercero, typeof SIN_FILTROS>({ ruta: "/terceros", memoria: `nubecarga:terceros:${usuario.id}`, filtrosIniciales: SIN_FILTROS, ordenInicial: { clave: "nombre", direccion: "asc" } });
  const [ventana, setVentana] = useState<Abierta>();
  const deVentana = { alCerrar: () => setVentana(undefined), alTerminar: (mensaje: string) => { setVentana(undefined); avisar(mensaje); lista.recargar(); } };

  const columnas: Columna<Tercero>[] = [
    { clave: "nombre", titulo: "Transportista", ordenable: true, celda: (t) => <span className="font-semibold">{t.razon_social}</span> },
    { clave: "ruc", titulo: "RUC", ordenable: true, celda: (t) => <span className="tabular-nums">{t.ruc}</span> },
    { clave: "contacto", titulo: "Contacto", celda: (t) => t.contacto_nombre || t.contacto_telefono || t.contacto_email
      ? <>{t.contacto_nombre}{[t.contacto_telefono, t.contacto_email].filter(Boolean).map((x) => <span key={x} className="block wrap-anywhere text-gris">{x}</span>)}</>
      : <span className="text-gris">Sin contacto</span> },
    { clave: "viajes", titulo: "Viajes", ordenable: true, celda: (t) => <span className="tabular-nums">{t.viajes}</span> },
    { clave: "sin_comprobante", titulo: "Sin comprobante", ordenable: true, celda: (t) => t.sin_comprobante ? <Etiqueta tono="alerta">{t.sin_comprobante}</Etiqueta> : <span className="tabular-nums">0</span> },
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (t) => t.estado === "ACTIVO" ? <Etiqueta tono="ok">Activo</Etiqueta> : <Etiqueta>Inactivo</Etiqueta> },
    ...(gestiona ? [{ clave: "acciones", titulo: "Acciones", acciones: true, celda: (t: Tercero) => (
      <span className="flex flex-wrap gap-2">
        <Boton tono="linea" tamano="chico" aria-label={`Editar a ${t.razon_social}`} onClick={() => setVentana({ cual: "editar", t })}>Editar</Boton>
        <Boton tono="linea" tamano="chico" aria-label={`${t.estado === "ACTIVO" ? "Desactivar" : "Activar"} a ${t.razon_social}`} onClick={() => setVentana({ cual: "estado", t })}>{t.estado === "ACTIVO" ? "Desactivar" : "Activar"}</Boton>
      </span>
    ) }] : []),
  ];

  return (
    <Listado
      titulo="Transportistas contratados"
      lista={lista}
      columnas={columnas}
      claveDe={(t) => t.id}
      cosa={["transportista", "transportistas"]}
      buscador="Nombre, RUC o contacto"
      exportacion="/terceros/exportacion"
      vacio={lista.hayFiltros ? "Ningún transportista coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay transportistas. Registre con su RUC a quien le encarga viajes."}
      acciones={gestiona && <Boton tamano="chico" onClick={() => setVentana({ cual: "registrar" })}>Registrar transportista</Boton>}
      nota="«Sin comprobante» cuenta los viajes que ya descargaron y no tienen anotado el comprobante del transportista. Sus documentos, adelantos y liquidación se verán cuando exista ese módulo."
      filtros={
        <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
          <option value="">Todos los estados</option>
          <option value="ACTIVO">Activos</option>
          <option value="INACTIVO">Inactivos</option>
        </Selector>
      }
    >
      {ventana?.cual === "registrar" && <PanelDeTercero {...deVentana} />}
      {ventana?.cual === "editar" && <PanelDeTercero tercero={ventana.t} {...deVentana} />}
      {ventana?.cual === "estado" && <CambioDeEstado t={ventana.t} {...deVentana} />}
    </Listado>
  );
}

function CambioDeEstado({ t, alCerrar, alTerminar }: { t: Tercero; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);
  const activo = t.estado === "ACTIVO";

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/terceros/${t.id}/desactivacion`, { metodo: activo ? "POST" : "DELETE" });
      alTerminar(activo ? `Se desactivó a ${t.razon_social}.` : `Se activó a ${t.razon_social}.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={activo ? "Desactivar transportista" : "Activar transportista"} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro={activo} accion={activo ? "Desactivar" : "Activar"} enCurso="Guardando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p>{activo ? <><strong>{t.razon_social}</strong> ya no se podrá elegir en órdenes nuevas. Las que ya tiene siguen igual.</> : <><strong>{t.razon_social}</strong> se podrá elegir otra vez en las órdenes de viaje.</>}</p>
      </Confirmacion>
    </Dialogo>
  );
}
