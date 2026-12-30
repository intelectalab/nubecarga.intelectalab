"use client";

import Link from "next/link";
import { Coins, Gauge } from "lucide-react";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, EncabezadoDeFicha, Etiqueta, Tabla, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta, fechaCorta, hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { CLASES, ESTADOS, FORMAS, rigeDe, valorDe, type Clase, type EnHistorial, type FichaConcepto } from "./conceptos";
import { Cambio } from "./Cambio";
import { PanelDeConcepto } from "./PanelDeConcepto";
import { SinPermiso } from "./SinPermiso";
import { Anulacion, CierreDeVigencia } from "./VentanasDeVigencia";

/** Un recargo o el costo de una unidad: lo que rige hoy y todo lo que rigió antes. */
export function FichaDeConcepto({ clase, codigo }: { clase: Clase; codigo: string }) {
  return useSesion().puede(CLASES[clase].ver) ? <Contenido clase={clase} codigo={codigo} /> : <SinPermiso />;
}

function Contenido({ clase, codigo }: { clase: Clase; codigo: string }) {
  const { puede } = useSesion();
  const c = CLASES[clase];
  const [ficha, setFicha] = useState<FichaConcepto>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"nuevo" | { accion: "cerrar" | "anular"; registro: EnHistorial }>();
  const recargar = () => setVuelta((v) => v + 1);
  const puedeCambiar = puede(c.cambiar);

  useEffect(() => {
    let vigente = true;
    pedir<FichaConcepto>(`${CLASES[clase].api}/${encodeURIComponent(codigo)}`)
      .then((f) => { if (vigente) { setFicha(f); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [clase, codigo, vuelta]);

  function terminar(mensaje: string) {
    setVentana(undefined);
    avisar(mensaje);
    recargar();
  }

  const nombre = ficha && c.nombre(ficha);
  const actual = ficha?.actual;
  const deVentana = typeof ventana === "object" && ficha ? { api: `${c.api}/${ventana.registro.id}`, nombre: `${clase === "recargos" ? "el recargo" : "el costo de"} ${ficha.nombre}`, alCerrar: () => setVentana(undefined), alTerminar: terminar } : undefined;

  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href="/panel/tarifario/recargos" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a {puede("VER_MARGENES") ? "recargos y costos" : "recargos"}</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={recargar}>Volver a intentar</Boton>}
        </div>
      )}
      {!ficha && !falla && <p role="status" className="text-gris">Cargando la ficha…</p>}
      {ficha && nombre && (
        <>
          <EncabezadoDeFicha
            icono={clase === "recargos" ? Coins : Gauge}
            nombre={nombre}
            detalle={actual ? valorDe(actual) : `Todavía no tiene ${c.que}`}
            estado={<Etiqueta tono={ESTADOS[ficha.estado].tono}>{ESTADOS[ficha.estado].nombre}</Etiqueta>}
            acciones={puedeCambiar && <Boton tamano="chico" onClick={() => setVentana("nuevo")}>{actual ? "Cambiar" : "Poner"} {c.que}</Boton>}
          />

          {actual && (
            <TarjetaDeDatos grupos={[{ titulo: clase === "recargos" ? "Precio y vigencia" : "Costo y vigencia", filas: [
              [c.valor, <span key="valor" className="font-titulo text-xl font-extrabold text-azul">{valorDe(actual)}</span>],
              ...(clase === "recargos" ? [["Cómo se cobra", FORMAS[actual.forma].nombre] as [string, string]] : []),
              ["Vigencia", rigeDe(actual)],
              ...(ficha.proximo_desde ? [["Cambia el", fechaCorta(ficha.proximo_desde)] as [string, string]] : []),
              ["Registrado por", `${actual.autor}, ${fechaCompleta(actual.registrado)}`],
            ], nota: c.nota }]} />
          )}

          <Tarjeta>
            <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Historial</h3>
            <Tabla
              descripcion="Historial"
              filas={ficha.historial}
              claveDe={(r) => r.id}
              vacio={`Todavía no se registró ningún ${c.que}.`}
              columnas={[
                { clave: "vigencia", titulo: "Rigió", celda: rigeDe },
                { clave: "valor", titulo: c.valor, celda: (r) => <span className="font-semibold tabular-nums">{valorDe(r)}</span> },
                { clave: "cambio", titulo: "Cambio", celda: (r) => <Cambio valor={r.cambio} /> },
                { clave: "autor", titulo: "Registrado por", celda: (r) => r.autor },
                { clave: "estado", titulo: "Estado", celda: (r) => <Etiqueta tono={ESTADOS[r.estado].tono}>{ESTADOS[r.estado].nombre}</Etiqueta> },
                ...(puedeCambiar ? [{ clave: "acciones", titulo: "Acciones", acciones: true, celda: (r: EnHistorial) => (r.estado === "VIGENTE" || r.estado === "PROGRAMADA") && (
                  <span className="flex flex-wrap justify-end gap-2">
                    {r.se_puede_anular && <Boton tono="linea" tamano="chico" aria-label={`Anular ${valorDe(r)}`} onClick={() => setVentana({ accion: "anular", registro: r })}>Anular</Boton>}
                    <Boton tono="linea" tamano="chico" className="whitespace-nowrap" disabled={r.vigencia_hasta === hoy()} title={r.vigencia_hasta === hoy() ? "Hoy es su último día." : undefined} aria-label={`Cerrar vigencia de ${valorDe(r)}`} onClick={() => setVentana({ accion: "cerrar", registro: r })}>Cerrar vigencia</Boton>
                  </span>
                ) }] : []),
              ]}
            />
          </Tarjeta>

          {ventana === "nuevo" && <PanelDeConcepto clase={clase} actual={ficha} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
          {deVentana && typeof ventana === "object" && (ventana.accion === "cerrar" ? (
            <CierreDeVigencia {...deVentana} desde={ventana.registro.vigencia_desde} hasta={ventana.registro.vigencia_hasta}>
              {clase === "recargos" ? "Después de ese día no se podrá cobrar este recargo hasta que registre otro precio." : `Después de ese día no se podrá saber si un flete con ${ficha.nombre} alcanza, hasta que registre otro costo.`} La fecha no se podrá extender.
            </CierreDeVigencia>
          ) : (
            <Anulacion {...deVentana} titulo={`Anular ${c.que}`}>
              <p className="font-semibold">¿Anular el {c.que} de {valorDe(ventana.registro)}?</p>
              <p>Sirve para corregir un error antes de que se use. Si había cerrado otro, ese vuelve a regir como estaba. Queda en el historial y no se puede deshacer.</p>
            </Anulacion>
          ))}
        </>
      )}
    </div>
  );
}
