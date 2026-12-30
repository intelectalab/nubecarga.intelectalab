"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Campo, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { useLista } from "@/lib/useLista";
import { PanelDeTarifa } from "./PanelDeTarifa";
import { SinPermiso } from "./SinPermiso";
import { cargaDe, estadoDe, MODELOS, precioDe, rutaDe, vigenciaDe, type Opciones, type Tarifa } from "./tipos";

type Resumen = { generales: number; convenios: number; vencen: number; programadas: number; rutas: number; rutas_sin_tarifa: number };

const SIN_FILTROS = { para: "", unidad: "", modelo: "", estado: "", fecha: "" };
const cuantos = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`;

export function PantallaTarifas() {
  return useSesion().puede("VER_TARIFAS") ? <Contenido /> : <SinPermiso />;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const lista = useLista<Tarifa, typeof SIN_FILTROS>({
    ruta: "/tarifas",
    memoria: `nubecarga:tarifas:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "ruta", direccion: "asc" },
  });
  const [datos, setDatos] = useState<{ resumen: Resumen; opciones: Opciones }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [registrando, setRegistrando] = useState(false);
  const puedeCambiar = puede("CAMBIAR_TARIFA");

  useEffect(() => {
    let vigente = true;
    Promise.all([pedir<Resumen>("/tarifas/resumen"), pedir<Opciones>("/tarifas/opciones")])
      .then(([resumen, opciones]) => { if (vigente) { setDatos({ resumen, opciones }); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  const [r, o] = [datos?.resumen, datos?.opciones];
  const columnas: Columna<Tarifa>[] = [
    { clave: "ruta", titulo: "Ruta", ordenable: true, celda: (t) => <Link href={`/panel/tarifario/${t.id}`} className="font-semibold text-azul hover:underline">{rutaDe(t)}</Link> },
    { clave: "modelo", titulo: "Modelo", ordenable: true, celda: (t) => MODELOS[t.modelo].nombre },
    { clave: "unidad", titulo: "Unidad", ordenable: true, celda: (t) => <>{t.unidad}<span className="block text-gris">{cargaDe(t)}</span></> },
    { clave: "precio", titulo: "Precio sin IGV", ordenable: true, celda: (t) => <span className="font-semibold tabular-nums">{precioDe(t)}</span> },
    { clave: "desde", titulo: "Vigencia", ordenable: true, celda: (t) => vigenciaDe(t) },
    { clave: "cliente", titulo: "Convenio", ordenable: true, celda: (t) => t.cliente?.nombre ?? <span className="text-gris">Todos los clientes</span> },
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (t) => <span className="flex flex-wrap gap-1"><Etiqueta tono={estadoDe(t).tono}>{estadoDe(t).nombre}</Etiqueta>{t.bajo_costo && <Etiqueta tono="alerta">Bajo costo estimado</Etiqueta>}</span> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (t) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/panel/tarifario/${t.id}`} aria-label={`Ver la ficha de la tarifa de ${rutaDe(t)}, ${t.unidad}`}>Ver ficha</EnlaceBoton> },
  ];

  return (
    <div className="grid grid-cols-1 gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Tarifas vigentes" valor={r ? r.generales + r.convenios : "…"} detalle={r ? `${cuantos(r.generales, "general", "generales")} y ${cuantos(r.convenios, "convenio", "convenios")}` : ""} />
        <Indicador titulo="Vencen en 30 días" valor={r?.vencen ?? "…"} detalle="sin otra que siga" tono={r?.vencen ? "alerta" : "azul"} />
        <Indicador titulo="Rutas sin tarifa" valor={r?.rutas_sin_tarifa ?? "…"} detalle={r ? `de ${cuantos(r.rutas, "activa", "activas")}` : ""} tono={r?.rutas_sin_tarifa ? "alerta" : "azul"} />
        <Indicador titulo="Programadas" valor={r?.programadas ?? "…"} detalle="rigen más adelante" />
      </dl>
      <Listado
        titulo="Tarifas de la empresa"
        lista={lista}
        columnas={columnas}
        claveDe={(t) => t.id}
        cosa={["tarifa", "tarifas"]}
        buscador="Ruta o cliente"
        exportacion="/tarifas/exportacion"
        vacio={lista.hayFiltros ? "Ninguna tarifa coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : `No hay tarifas vigentes ni programadas.${puedeCambiar ? " Registre la primera con su ruta y su precio." : ""}`}
        acciones={puedeCambiar && <Boton tamano="chico" disabled={!o} onClick={() => setRegistrando(true)}>Nueva tarifa</Boton>}
        nota="Una tarifa no se edita: se cierra y se crea otra. Así una cotización anterior siempre se puede explicar."
        filtros={<>
          <Selector etiqueta="Para quién" etiquetaOculta className="max-sm:w-full" value={lista.filtros.para} onChange={(e) => lista.filtrar({ para: e.target.value })}>
            <option value="">Generales y convenios</option>
            <option value="GENERAL">Solo generales</option>
            <option value="CONVENIO">Solo convenios</option>
            {o?.con_convenio.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Unidad" etiquetaOculta className="max-sm:w-full" value={lista.filtros.unidad} onChange={(e) => lista.filtrar({ unidad: e.target.value })}>
            <option value="">Todas las unidades</option>
            {o?.unidades.map((u) => <option key={u} value={u}>{u}</option>)}
          </Selector>
          <Selector etiqueta="Modelo" etiquetaOculta className="max-sm:w-full" value={lista.filtros.modelo} onChange={(e) => lista.filtrar({ modelo: e.target.value })}>
            <option value="">Todos los modelos</option>
            {Object.entries(MODELOS).map(([codigo, m]) => <option key={codigo} value={codigo}>{m.nombre}</option>)}
          </Selector>
          {/* Un día elegido muestra lo que regía entonces: el estado de hoy ya no cuenta. */}
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value, fecha: "" })}>
            <option value="">Vigentes y programadas</option>
            <option value="VIGENTE">Vigentes</option>
            <option value="PROGRAMADA">Programadas</option>
            <option value="CERRADA">Cerradas</option>
            <option value="ANULADA">Anuladas</option>
            <option value="TODAS">Todas</option>
          </Selector>
          <Campo compacto etiqueta="Que regían el" type="date" className="max-sm:w-full" value={lista.filtros.fecha} onChange={(e) => lista.filtrar({ fecha: e.target.value, estado: "" })} />
        </>}
      >
        {registrando && o && <PanelDeTarifa opciones={o} alCerrar={() => setRegistrando(false)} alTerminar={(mensaje) => { setRegistrando(false); avisar(mensaje); setVuelta((v) => v + 1); lista.recargar(); }} />}
      </Listado>
    </div>
  );
}
