"use client";

import { FileText } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, EncabezadoDeFicha, EnlaceBoton, Etiqueta, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, descargar, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles } from "../conceptos";
import { Renglon } from "../Resultado";
import { SinPermiso } from "../SinPermiso";
import { aDatos, FormularioDeCotizacion, type Inicio } from "./FormularioDeCotizacion";
import { pedirListas } from "./NuevaCotizacion";
import { diaDe, enToneladas, estadoDe, nombreDe, RUTA, type Envio, type FichaCotizacion } from "./tipos";
import { DescarteDeBorrador, EnvioPorCorreo, RespuestaDelCliente } from "./VentanasDeCotizacion";

/** Un borrador se sigue llenando; una emitida solo se muestra. */
export function FichaDeCotizacion({ id }: { id: string }) {
  return useSesion().puede("VER_TARIFAS") ? <Contenido id={id} /> : <SinPermiso />;
}

function Contenido({ id }: { id: string }) {
  const [abierta, setAbierta] = useState<{ c: FichaCotizacion; listas?: Inicio["listas"] }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [descartando, setDescartando] = useState(false);
  const router = useRouter();
  const recargar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    pedir<FichaCotizacion>(`/cotizaciones/${encodeURIComponent(id)}`)
      .then(async (c) => ({ c, listas: c.numero ? undefined : await pedirListas() }))
      .then((nueva) => { if (vigente) { setAbierta(nueva); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta]);

  // Next guarda la página oculta al salir: al volver se pide de nuevo, sin cambios a medio escribir.
  useEffect(() => () => { setAbierta(undefined); setDescartando(false); }, []);

  // El correo sale en unos segundos: se vuelve a mirar unas cuantas veces.
  const enCamino = abierta?.c.envios.some((e) => e.estado === "EN_COLA");
  useEffect(() => {
    if (!enCamino || vuelta > 12) return;
    const espera = setTimeout(() => setVuelta((v) => v + 1), 5000);
    return () => clearTimeout(espera);
  }, [enCamino, vuelta]);

  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={RUTA} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a cotizaciones</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={recargar}>Volver a intentar</Boton>}
        </div>
      )}
      {!abierta && !falla && <p role="status" className="text-gris">Cargando la cotización…</p>}
      {abierta?.listas && (
        <>
          <EncabezadoDeFicha icono={FileText} nombre="Cotización en borrador" detalle={`${abierta.c.cliente} · empezada por ${abierta.c.autor}`} estado={<Etiqueta>Sin número</Etiqueta>} acciones={<Boton tono="linea" tamano="chico" onClick={() => setDescartando(true)}>Descartar borrador</Boton>} />
          <FormularioDeCotizacion inicio={{ listas: abierta.listas, datos: aDatos(abierta.c) }} id={id} alGuardar={recargar} />
          {descartando && <DescarteDeBorrador c={abierta.c} alCerrar={() => setDescartando(false)} alTerminar={(mensaje) => { avisar(mensaje); router.replace(RUTA); }} />}
        </>
      )}
      {abierta && !abierta.listas && <Emitida c={abierta.c} recargar={recargar} />}
    </div>
  );
}

function Emitida({ c, recargar }: { c: FichaCotizacion; recargar: () => void }) {
  const [ventana, setVentana] = useState<"enviar" | "aceptar" | "rechazar">();
  const [bajando, setBajando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function bajar() {
    setBajando(true);
    setFalla(undefined);
    try {
      await descargar(`/cotizaciones/${c.id}/pdf`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setBajando(false);
    }
  }
  const cerrar = () => setVentana(undefined);
  const terminar = (mensaje: string) => { cerrar(); avisar(mensaje); recargar(); };
  const deVentana = { c, alCerrar: cerrar, alTerminar: terminar };
  const respondida = c.estado === "ACEPTADA" || c.estado === "RECHAZADA";

  return (
    <>
      <EncabezadoDeFicha
        icono={FileText}
        nombre={nombreDe(c)}
        detalle={`${c.cliente} · ${soles(c.total)} con IGV`}
        estado={<Etiqueta ajustar tono={estadoDe(c).tono}>{estadoDe(c).nombre}</Etiqueta>}
        acciones={<>
          <Boton tono="linea" tamano="chico" cargando={bajando && "Preparando…"} onClick={bajar}>Descargar PDF</Boton>
          <EnlaceBoton tono="linea" tamano="chico" href={`${RUTA}/nueva?desde=${c.id}`}>Duplicar</EnlaceBoton>
          <Boton tono={c.envios.length ? "linea" : "principal"} tamano="chico" disabled={Boolean(c.impide_enviar)} title={c.impide_enviar ?? undefined} onClick={() => setVentana("enviar")}>{c.envios.length ? "Reenviar" : "Enviar por correo"}</Boton>
          {!respondida && <>
            <Boton tono="linea" tamano="chico" disabled={Boolean(c.impide_rechazar)} title={c.impide_rechazar ?? undefined} onClick={() => setVentana("rechazar")}>Rechazada</Boton>
            <Boton tono="linea" tamano="chico" disabled={Boolean(c.impide_aceptar)} title={c.impide_aceptar ?? undefined} onClick={() => setVentana("aceptar")}>Aceptada</Boton>
          </>}
        </>}
      />
      {falla && <AvisoDeError error={falla} />}
      {c.estado === "VENCIDA" && <Aviso tono="alerta" titulo={`Venció el ${diaDe(c.valida_hasta)}`}>Ya no se puede enviar ni aceptar con este precio. Duplíquela para cotizar con los precios de hoy.</Aviso>}
      {c.estado === "ACEPTADA" && (
        <Tarjeta className="flex flex-wrap items-center justify-between gap-3 p-4">
          <div className="min-w-0 flex-[1_1_16rem]">
            <h3 className="font-bold text-azul">El cliente aceptó</h3>
            <p className="text-sm text-gris">Próximamente se podrá crear la solicitud de flete con estos datos. Llega con el módulo Viajes.</p>
          </div>
          <Boton tamano="chico" disabled title="Llega con el módulo Viajes.">Crear solicitud de flete</Boton>
        </Tarjeta>
      )}

      <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="grid grid-cols-1 gap-5">
          <TarjetaDeDatos grupos={[
            { titulo: "Servicio", filas: [
              ["Cliente", c.cliente],
              ["Atención", c.atencion ?? "Sin contacto registrado"],
              ["Ruta", `${c.ruta} (${c.km.toLocaleString("es-PE")} km)`],
              ["Unidad", c.unidad],
              ["Carga", `${c.carga}${c.peso_kg ? `, ${enToneladas(c.peso_kg)} ${c.peso_kg === 1000 ? "tonelada" : "toneladas"}` : ""}`],
              ["Detalle", c.detalle_carga ?? "Sin detalle"],
              ["Válida hasta", diaDe(c.valida_hasta)],
              ["Sucursal", c.sucursal ?? "Toda la empresa"],
            ] },
          ]} />
          <Tarjeta className="p-4">
            <h3 className="font-bold text-azul">Condiciones</h3>
            <p className={`mt-2 leading-relaxed whitespace-pre-line wrap-anywhere ${c.condiciones ? "" : "text-gris"}`}>{c.condiciones ?? "Sin condiciones."}</p>
          </Tarjeta>
          <Historial c={c} />
        </div>

        <div className="grid grid-cols-1 gap-5">
          <Tarjeta>
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-linea px-4 py-3">
              <h3 className="font-bold text-azul">Precio ofrecido</h3>
              {c.fuera_de_tarifario && <Etiqueta tono="alerta">Fuera de tarifario</Etiqueta>}
            </div>
            <dl className="px-4 py-1">
              {c.lineas.map((l) => <Renglon key={l.concepto} nombre={l.concepto} detalle={l.detalle} valor={soles(l.monto)} />)}
              <Renglon fuerte nombre="Subtotal sin IGV" valor={soles(c.subtotal)} />
              <Renglon nombre={`IGV (${c.porcentaje_igv} %)`} valor={soles(c.igv)} />
              <Renglon grande nombre="Total" valor={soles(c.total)} />
            </dl>
          </Tarjeta>
          {(c.costo || c.bajo_costo) && (
            <Tarjeta>
              <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Solo para su empresa</h3>
              {c.costo && (
                <dl className="px-4 py-1">
                  <Renglon nombre="Costo estimado al emitir" detalle={c.vuelve_vacio ? "Con el regreso vacío" : "Solo la ida"} valor={soles(c.costo.monto)} />
                  <Renglon grande nombre="Margen estimado" detalle={`${c.costo.porcentaje} % del subtotal`} valor={soles(c.costo.margen)} />
                </dl>
              )}
              {c.bajo_costo && <Aviso tono="alerta" className="m-4" titulo="Se ofreció por debajo del costo estimado">Motivo: {c.motivo_bajo_costo}</Aviso>}
              <p className="border-t border-linea px-4 py-3 text-sm text-gris">No sale en el PDF ni en el correo.</p>
            </Tarjeta>
          )}
        </div>
      </div>

      {ventana === "enviar" && <EnvioPorCorreo {...deVentana} />}
      {(ventana === "aceptar" || ventana === "rechazar") && <RespuestaDelCliente {...deVentana} acepta={ventana === "aceptar"} />}
    </>
  );
}

const ENVIOS: Record<Envio["estado"], { que: string; tono?: "alerta" | "critico"; aviso?: string }> = {
  ENVIADO: { que: "Enviada a" },
  EN_COLA: { que: "Por enviar a", tono: "alerta", aviso: "En camino" },
  FALLIDO: { que: "No se pudo enviar a", tono: "critico", aviso: "Revise el correo y reenvíela" },
};

function Historial({ c }: { c: FichaCotizacion }) {
  const pasos = [
    ...(c.emitida ? [{ clave: "emitida", fecha: c.emitida, que: `Emitida por ${c.emisor}`, tono: undefined, aviso: undefined }] : []),
    ...c.envios.map((e) => ({ clave: e.id, fecha: e.fecha, que: `${ENVIOS[e.estado].que} ${e.para}${e.copia ? `, con copia a ${e.copia}` : ""}, por ${e.autor}`, tono: ENVIOS[e.estado].tono, aviso: ENVIOS[e.estado].aviso })),
    ...(c.respondida ? [{ clave: "respondida", fecha: c.respondida, que: `Marcada como ${c.estado === "ACEPTADA" ? "aceptada" : `rechazada (${c.motivo?.toLowerCase()})`} por ${c.respondio}`, tono: undefined, aviso: undefined }] : []),
  ].sort((a, b) => a.fecha.localeCompare(b.fecha));
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Historial</h3>
      <ol className="divide-y divide-linea px-4">
        {pasos.map((p) => (
          <li key={p.clave} className="flex flex-wrap items-baseline gap-x-4 gap-y-1 py-3">
            <span className="w-44 shrink-0 text-sm text-gris tabular-nums">{fechaCompleta(p.fecha)}</span>
            <span className="min-w-0 flex-[1_1_14rem] wrap-anywhere">{p.que} {p.aviso && <Etiqueta ajustar tono={p.tono}>{p.aviso}</Etiqueta>}</span>
          </li>
        ))}
      </ol>
    </Tarjeta>
  );
}
