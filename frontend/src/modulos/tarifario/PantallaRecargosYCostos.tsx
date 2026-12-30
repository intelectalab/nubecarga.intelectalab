"use client";

import Link from "next/link";
import { useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCorta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { CLASES, ESTADOS, FORMAS, rigeDe, valorDe, type Clase, type Concepto } from "./conceptos";
import { PanelDeConcepto } from "./PanelDeConcepto";
import { SinPermiso } from "./SinPermiso";
import type { Opciones } from "./tipos";

const SIN_DATO = <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">Sin registrar</span></span>;

export function PantallaRecargosYCostos() {
  const { puede } = useSesion();
  if (!puede("VER_TARIFAS")) return <SinPermiso />;
  return (
    <div className="grid grid-cols-1 gap-5">
      <Conceptos clase="recargos" />
      {puede("VER_MARGENES") && <Conceptos clase="costos" />}
    </div>
  );
}

function Conceptos({ clase }: { clase: Clase }) {
  const { usuario, puede } = useSesion();
  const c = CLASES[clase];
  const lista = useLista<Concepto, { estado: string }>({ ruta: c.api, memoria: `nubecarga:${clase}:${usuario.id}`, filtrosIniciales: { estado: "" }, ordenInicial: { clave: "nombre", direccion: "asc" } });
  const [ventana, setVentana] = useState<Concepto | { opciones: { codigo: string; nombre: string }[] }>();
  const [abriendo, setAbriendo] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();
  const puedeCambiar = puede(c.cambiar);

  async function abrirNuevo() {
    setAbriendo(true);
    setFalla(undefined);
    try {
      const opciones = clase === "recargos"
        ? (await pedir<{ tipo: string; nombre: string }[]>("/simulaciones/recargos")).map((r) => ({ codigo: r.tipo, nombre: r.nombre }))
        : (await pedir<Opciones>("/tarifas/opciones")).unidades.map((u) => ({ codigo: u, nombre: u }));
      setVentana({ opciones });
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setAbriendo(false);
    }
  }

  const columnas: Columna<Concepto>[] = [
    { clave: "nombre", titulo: c.columna, ordenable: true, celda: (x) => <Link href={`${c.ruta}/${x.codigo}`} className="font-semibold text-azul hover:underline">{x.nombre}</Link> },
    ...(clase === "recargos" ? [{ clave: "forma", titulo: "Cómo se cobra", celda: (x: Concepto) => x.actual ? FORMAS[x.actual.forma].nombre : SIN_DATO }] : []),
    { clave: "precio", titulo: c.valor, ordenable: true, celda: (x) => x.actual ? <span className="font-semibold tabular-nums">{valorDe(x.actual)}</span> : SIN_DATO },
    { clave: "desde", titulo: "Vigencia", ordenable: true, celda: (x) => x.actual ? <>{rigeDe(x.actual)}{x.proximo_desde && <span className="block text-gris">Cambia el {fechaCorta(x.proximo_desde)}</span>}</> : SIN_DATO },
    ...(clase === "costos" ? [{ clave: "autor", titulo: "Registrado por", celda: (x: Concepto) => x.actual?.autor ?? SIN_DATO }] : []),
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (x) => <Etiqueta tono={ESTADOS[x.estado].tono}>{ESTADOS[x.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (x) => x.estado === "SIN_PRECIO" && puedeCambiar
      ? <Boton tono="linea" tamano="chico" className="whitespace-nowrap" aria-label={`Poner ${c.que} a ${x.nombre}`} onClick={() => setVentana(x)}>Poner {c.que}</Boton>
      : <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`${c.ruta}/${x.codigo}`} aria-label={`Ver la ficha de ${c.nombre(x)}`}>Ver ficha</EnlaceBoton> },
  ];

  return (
    <Listado
      titulo={c.lista}
      lista={lista}
      columnas={columnas}
      claveDe={(x) => x.codigo}
      cosa={[...c.cosa]}
      buscador={c.columna}
      exportacion={`${c.api}/exportacion`}
      vacio={lista.hayFiltros ? "Nada coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : `Todavía no hay costos ni tarifas registradas.${puedeCambiar ? " Registre el costo de su primera unidad." : ""}`}
      acciones={puedeCambiar && <Boton tamano="chico" cargando={abriendo && "Abriendo…"} onClick={abrirNuevo}>{c.nuevo}</Boton>}
      nota={c.nota}
      filtros={
        <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
          <option value="">Todos los estados</option>
          <option value="VIGENTE">Vigentes</option>
          <option value="PROGRAMADA">Programados</option>
          <option value="CERRADA">Cerrados</option>
          <option value="SIN_PRECIO">Sin registrar</option>
        </Selector>
      }
    >
      {falla && <Aviso tono="critico" className="m-4" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      {ventana && <PanelDeConcepto clase={clase} {...("opciones" in ventana ? { opciones: ventana.opciones } : { actual: ventana })} alCerrar={() => setVentana(undefined)} alTerminar={(mensaje) => { setVentana(undefined); avisar(mensaje); lista.recargar(); }} />}
    </Listado>
  );
}
