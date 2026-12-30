"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { CircleDollarSign } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Campo, Confirmacion, Dialogo, EncabezadoDeFicha, Etiqueta, Tabla, Tarjeta, TarjetaDeDatos } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta, fechaCorta, hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { PanelDeTarifa } from "./PanelDeTarifa";
import { SinPermiso } from "./SinPermiso";
import { cargaDe, estadoDe, MODELOS, precioDe, vigenciaDe, type FichaTarifa, type Opciones, type Tarifa } from "./tipos";

const SIN_DATO = <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">Sin comparación</span></span>;
const enlace = (t: Tarifa, texto: string) => <Link href={`/panel/tarifario/${t.id}`} className="font-semibold text-azul hover:underline">{texto}</Link>;
const etiqueta = (t: Tarifa) => <Etiqueta tono={estadoDe(t).tono}>{estadoDe(t).nombre}</Etiqueta>;

export function FichaDeTarifa({ id }: { id: string }) {
  return useSesion().puede("VER_TARIFAS") ? <Contenido id={id} /> : <SinPermiso />;
}

function Contenido({ id }: { id: string }) {
  const { puede } = useSesion();
  const router = useRouter();
  const [tarifa, setTarifa] = useState<FichaTarifa>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [ventana, setVentana] = useState<"cerrar" | "anular" | Opciones>();
  const [abriendo, setAbriendo] = useState(false);
  const recargar = () => setVuelta((v) => v + 1);

  useEffect(() => {
    let vigente = true;
    pedir<FichaTarifa>(`/tarifas/${encodeURIComponent(id)}`)
      .then((t) => { if (vigente) { setTarifa(t); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [id, vuelta]);

  async function cambiarPrecio() {
    setAbriendo(true);
    try {
      setVentana(await pedir<Opciones>("/tarifas/opciones"));
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setAbriendo(false);
    }
  }
  function terminar(mensaje: string) {
    setVentana(undefined);
    avisar(mensaje);
    recargar();
  }

  const sigue = tarifa?.estado === "VIGENTE" || tarifa?.estado === "PROGRAMADA";
  // Lo que impide usar un botón se dice; no se oculta.
  const impedimento = !tarifa ? undefined
    : tarifa.ruta.estado !== "ACTIVO" ? "La ruta está inactiva: no se le puede registrar otro precio."
      : tarifa.cliente && tarifa.cliente.estado !== "ACTIVO" ? "El cliente está inactivo: no se le puede registrar otro precio." : undefined;
  const yaTermina = tarifa?.estado === "VIGENTE" && tarifa.vigencia_hasta === hoy();

  return (
    <div className="grid gap-5">
      <Link href="/panel/tarifario" className="w-fit text-sm font-medium text-azul hover:underline">← Volver a tarifas</Link>
      {falla && (
        <div>
          <AvisoDeError error={falla} />
          {falla.codigo !== "NO_ENCONTRADO" && <Boton tono="linea" tamano="chico" onClick={recargar}>Volver a intentar</Boton>}
        </div>
      )}
      {!tarifa && !falla && <p role="status" className="text-gris">Cargando la ficha…</p>}
      {tarifa && (
        <>
          <EncabezadoDeFicha
            icono={CircleDollarSign}
            nombre={tarifa.ruta.nombre}
            detalle={`${tarifa.cliente ? "Convenio" : "Tarifa general"} · ${MODELOS[tarifa.modelo].nombre} · ${tarifa.unidad} · ${cargaDe(tarifa)}`}
            estado={etiqueta(tarifa)}
            acciones={puede("CAMBIAR_TARIFA") && <>
              {tarifa.se_puede_anular && <Boton tono="linea" tamano="chico" onClick={() => setVentana("anular")}>Anular</Boton>}
              {sigue && <Boton tono="linea" tamano="chico" disabled={yaTermina} title={yaTermina ? "Hoy es su último día." : undefined} onClick={() => setVentana("cerrar")}>Cerrar vigencia</Boton>}
              <Boton tamano="chico" disabled={Boolean(impedimento)} title={impedimento} cargando={abriendo && "Abriendo…"} onClick={cambiarPrecio}>Cambiar precio</Boton>
            </>}
          />
          {puede("CAMBIAR_TARIFA") && impedimento && <p className="-mt-2 text-sm text-gris">{impedimento}</p>}

          <TarjetaDeDatos grupos={[{ titulo: "Precio y vigencia", filas: [
            ["Precio sin IGV", <span key="precio" className="font-titulo text-xl font-extrabold text-azul">{precioDe(tarifa)}</span>],
            ["Vigencia", vigenciaDe(tarifa)],
            ["Para", tarifa.cliente?.nombre ?? "Todos los clientes sin convenio"],
            ["Kilómetros de la ruta", `${tarifa.ruta.km.toLocaleString("es-PE")} km`],
            ["Registrada por", `${tarifa.autor}, ${fechaCompleta(tarifa.registrado)}`],
          ], nota: "Una tarifa no se edita: al cambiar el precio, esta se cierra y empieza otra." }]} />

          <Tarjeta>
            <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Otros precios que rigen hoy en esta ruta con {tarifa.unidad}</h3>
            <Tabla
              descripcion="Otros precios que rigen hoy"
              filas={tarifa.otras}
              claveDe={(t) => t.id}
              vacio="No hay otro precio: ningún cliente tiene convenio aquí."
              columnas={[
                { clave: "para", titulo: "Para", celda: (t) => enlace(t, t.cliente?.nombre ?? "Todos los clientes") },
                { clave: "carga", titulo: "Carga", celda: cargaDe },
                { clave: "precio", titulo: "Precio sin IGV", celda: (t) => <span className="font-semibold tabular-nums">{precioDe(t)}</span> },
                { clave: "vigencia", titulo: "Vigencia", celda: vigenciaDe },
              ]}
            />
          </Tarjeta>

          <Tarjeta>
            <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Historial de precios</h3>
            <Tabla
              descripcion="Historial de precios"
              filas={tarifa.historial}
              claveDe={(t) => t.id}
              columnas={[
                { clave: "vigencia", titulo: "Rigió", celda: (t) => t.id === tarifa.id ? <strong>{vigenciaDe(t)}</strong> : enlace(t, vigenciaDe(t)) },
                { clave: "precio", titulo: "Precio sin IGV", celda: (t) => <span className="tabular-nums">{precioDe(t)}</span> },
                { clave: "cambio", titulo: "Cambio", celda: (t) => t.cambio === null ? SIN_DATO : <span className="whitespace-nowrap tabular-nums">{t.cambio > 0 ? "Subió " : t.cambio < 0 ? "Bajó " : ""}{Math.abs(t.cambio)} %</span> },
                { clave: "autor", titulo: "Registrado por", celda: (t) => t.autor },
                { clave: "estado", titulo: "Estado", celda: etiqueta },
              ]}
            />
          </Tarjeta>

          {typeof ventana === "object" && <PanelDeTarifa opciones={ventana} actual={tarifa} alCerrar={() => setVentana(undefined)} alTerminar={(mensaje, nueva) => { setVentana(undefined); avisar(mensaje); router.push(`/panel/tarifario/${nueva}`); }} />}
          {ventana === "cerrar" && <CierreDeVigencia tarifa={tarifa} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
          {ventana === "anular" && <Anulacion tarifa={tarifa} alCerrar={() => setVentana(undefined)} alTerminar={terminar} />}
        </>
      )}
    </div>
  );
}

type Ventana = { tarifa: Tarifa; alCerrar: () => void; alTerminar: (mensaje: string) => void };

function CierreDeVigencia({ tarifa, alCerrar, alTerminar }: Ventana) {
  const primero = tarifa.vigencia_desde > hoy() ? tarifa.vigencia_desde : hoy();
  const [dia, setDia] = useState(primero);
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function guardar(e: FormEvent) {
    e.preventDefault();
    if (!dia) return setError("Elija el último día.");
    setProcesando(true);
    setError(undefined);
    setFalla(undefined);
    try {
      await pedir(`/tarifas/${tarifa.id}/cierre`, { metodo: "POST", datos: { vigencia_hasta: dia } });
      alTerminar(`La tarifa de ${tarifa.ruta.nombre} rige hasta el ${fechaCorta(dia)}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo) setError(nueva.message);
      else setFalla(nueva);
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Cerrar vigencia" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid gap-4">
        <p className="leading-relaxed">Después de ese día este precio ya no se cobra. {tarifa.cliente || tarifa.tipo_carga ? "Si hay una tarifa más general para la misma ruta y unidad, se usará esa; si no, quedará sin precio" : `${tarifa.ruta.nombre} con ${tarifa.unidad} quedará sin tarifa general`} hasta que registre otro. La fecha no se podrá extender.</p>
        <Campo etiqueta="Último día en que rige" type="date" min={primero} max={tarifa.vigencia_hasta ?? undefined} value={dia} error={error} disabled={procesando} onChange={(e) => { setDia(e.target.value); setError(undefined); }} />
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={procesando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" tono="peligro" cargando={procesando && "Cerrando…"}>Cerrar vigencia</Boton>
        </div>
      </form>
    </Dialogo>
  );
}

function Anulacion({ tarifa, alCerrar, alTerminar }: Ventana) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`/tarifas/${tarifa.id}/anulacion`, { metodo: "POST" });
      alTerminar(`Se anuló la tarifa de ${tarifa.ruta.nombre}.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Anular tarifa" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion="Anular tarifa" enCurso="Anulando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>
        <p className="font-semibold">¿Anular el precio de {precioDe(tarifa)}?</p>
        <p>Sirve para corregir un error antes de que se use. Si había cerrado otra tarifa, esa vuelve a regir como estaba. Queda en el historial y no se puede deshacer.</p>
      </Confirmacion>
    </Dialogo>
  );
}
