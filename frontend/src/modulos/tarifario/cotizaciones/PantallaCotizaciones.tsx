"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Campo, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { useLista } from "@/lib/useLista";
import { soles } from "../conceptos";
import { SinPermiso } from "../SinPermiso";
import { PanelDeDatosDelDocumento } from "./PanelDeDatosDelDocumento";
import { diaDe, estadoDe, nombreDe, RUTA, type Cotizacion } from "./tipos";

type Resumen = {
  esperan: { cuantas: number; monto: number };
  por_vencer: number;
  aceptadas: { cuantas: number; monto: number };
  respondidas: number;
  clientes: { id: string; razon_social: string }[];
  unidades: string[];
};

const SIN_FILTROS = { cliente: "", unidad: "", estado: "", desde: "", hasta: "" };

const COLUMNAS: Columna<Cotizacion>[] = [
  { clave: "numero", titulo: "Cotización", ordenable: true, celda: (c) => <Link href={`${RUTA}/${c.id}`} className="font-semibold whitespace-nowrap text-azul hover:underline">{nombreDe(c)}</Link> },
  { clave: "cliente", titulo: "Cliente", ordenable: true, celda: (c) => c.cliente },
  { clave: "ruta", titulo: "Ruta y unidad", ordenable: true, celda: (c) => <>{c.ruta}<span className="block text-gris">{c.unidad}</span></> },
  { clave: "monto", titulo: "Sin IGV", ordenable: true, celda: (c) => <span className="font-semibold tabular-nums">{soles(c.subtotal)}</span> },
  { clave: "emitida", titulo: "Emitida", ordenable: true, celda: (c) => <span className="whitespace-nowrap">{diaDe(c.emitida_el)}</span> },
  { clave: "vence", titulo: "Vence", ordenable: true, celda: (c) => <span className="whitespace-nowrap">{c.numero ? diaDe(c.valida_hasta) : "—"}</span> },
  { clave: "estado", titulo: "Estado", ordenable: true, celda: (c) => <Etiqueta ajustar tono={estadoDe(c).tono}>{estadoDe(c).nombre}</Etiqueta> },
  { clave: "acciones", titulo: "Acciones", acciones: true, celda: (c) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`${RUTA}/${c.id}`} aria-label={c.numero ? `Ver la cotización ${c.numero}` : `Continuar el borrador para ${c.cliente}`}>{c.numero ? "Ver ficha" : "Continuar"}</EnlaceBoton> },
];

export function PantallaCotizaciones() {
  return useSesion().puede("VER_TARIFAS") ? <Contenido /> : <SinPermiso />;
}

function Contenido() {
  const { usuario, esAdministrador } = useSesion();
  const lista = useLista<Cotizacion, typeof SIN_FILTROS>({
    ruta: "/cotizaciones",
    memoria: `nubecarga:cotizaciones:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "reciente", direccion: "desc" },
  });
  const [r, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [configurando, setConfigurando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/cotizaciones/resumen")
      .then((resumen) => { if (vigente) setResumen(resumen); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const { desde, hasta } = lista.filtros;
  return (
    <div className="grid grid-cols-1 gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Esperan respuesta" valor={r?.esperan.cuantas ?? "…"} detalle={r ? `${soles(r.esperan.monto)} sin IGV` : ""} />
        <Indicador titulo="Vencen en 7 días" valor={r?.por_vencer ?? "…"} detalle="sin respuesta" tono={r?.por_vencer ? "alerta" : "azul"} />
        <Indicador titulo="Aceptadas este mes" valor={r?.aceptadas.cuantas ?? "…"} detalle={r ? `${soles(r.aceptadas.monto)} sin IGV` : ""} tono="ok" />
        <Indicador titulo="Tasa de cierre" valor={!r ? "…" : r.respondidas ? `${Math.round(r.aceptadas.cuantas * 100 / r.respondidas)} %` : "—"} detalle={!r ? "" : r.respondidas ? `${r.aceptadas.cuantas} de ${r.respondidas} respondidas este mes` : "sin respuestas este mes"} />
      </dl>
      <Listado
        titulo="Cotizaciones"
        lista={lista}
        columnas={COLUMNAS}
        claveDe={(c) => c.id}
        cosa={["cotización", "cotizaciones"]}
        buscador="Número, cliente o ruta"
        exportacion="/cotizaciones/exportacion"
        vacio={lista.hayFiltros ? "Ninguna cotización coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay cotizaciones. Haga la primera con un cliente y una ruta."}
        acciones={<>
          {esAdministrador && <Boton tono="linea" tamano="chico" onClick={() => setConfigurando(true)}>Datos del documento</Boton>}
          <EnlaceBoton tamano="chico" href={`${RUTA}/nueva`}>Nueva cotización</EnlaceBoton>
        </>}
        nota="Una cotización emitida no se edita y conserva su precio aunque cambie la tarifa. Para corregirla se duplica."
        filtros={<>
          <Selector etiqueta="Cliente" etiquetaOculta className="max-sm:w-full sm:max-w-64" value={lista.filtros.cliente} onChange={(e) => lista.filtrar({ cliente: e.target.value })}>
            <option value="">Todos los clientes</option>
            {r?.clientes.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Unidad" etiquetaOculta className="max-sm:w-full" value={lista.filtros.unidad} onChange={(e) => lista.filtrar({ unidad: e.target.value })}>
            <option value="">Todas las unidades</option>
            {r?.unidades.map((u) => <option key={u} value={u}>{u}</option>)}
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="BORRADOR">Borradores</option>
            <option value="EMITIDA">Emitidas, sin enviar</option>
            <option value="ENVIADA">Enviadas</option>
            <option value="POR_VENCER">Vencen en 7 días</option>
            <option value="VENCIDA">Vencidas</option>
            <option value="ACEPTADA">Aceptadas</option>
            <option value="RECHAZADA">Rechazadas</option>
          </Selector>
          {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
          <Campo compacto etiqueta="Emitida desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
          <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
        </>}
      >
        {configurando && <PanelDeDatosDelDocumento alCerrar={() => setConfigurando(false)} alTerminar={() => { setConfigurando(false); avisar("Se guardaron los datos del documento. Salen en las próximas cotizaciones."); }} />}
      </Listado>
    </div>
  );
}
