"use client";

import Link from "next/link";
import { useEffect, useState, type ReactNode } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Campo, Casilla, Selector, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos } from "@/lib/dinero";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles, valorDe, type Forma } from "./conceptos";
import { SinPermiso } from "./SinPermiso";
import { MODELOS, type Modelo, type Opciones } from "./tipos";

type RecargoPosible = { tipo: string; nombre: string; /** Se marca solo al elegir esa carga. */ tipo_carga: string | null; /** Null: todavía no tiene precio. */ forma: Forma | null; valor: number | null };
/** Los importes van en céntimos de sol. */
type Simulacion = {
  km: number;
  flete: { origen: "MANUAL" | "RUTA" | "CUALQUIER_RUTA" | null; tarifa_id?: string; convenio?: string | null; modelo?: Modelo; precio?: number; cantidad?: number; monto?: number };
  cuenta: { recargos: { tipo: string; nombre: string; forma: Forma; valor: number; horas: number | null; monto: number }[]; subtotal: number; igv: number; total: number; porcentaje_igv: number } | null;
  alcanza: boolean | null;
  /** Solo para quien puede ver márgenes. */
  costo: { por_km: number; km: number; monto: number; margen: number; porcentaje: number } | null;
};
type Datos = { ruta_id: string; unidad: string; tipo_carga: string; cliente_id: string; cantidad: string; precio: string; costo: string; vacio: boolean; marcados: string[]; horas: string };

const INICIAL: Datos = { ruta_id: "", unidad: "", tipo_carga: "GENERAL", cliente_id: "", cantidad: "", precio: "", costo: "", vacio: false, marcados: [], horas: "1" };
const POR_CANTIDAD: Partial<Record<Modelo, string>> = { TONELADA: "Toneladas que van", PALETA: "Paletas que van", BULTO: "Bultos que van" };
const numero = (n: number) => n.toLocaleString("es-PE");

/** «28.5» toneladas son 28500 kilos, sin pasar por decimales. Lo demás se cuenta entero. Null si no es una cantidad. */
function aCantidad(texto: string, modelo?: Modelo): number | null {
  const partes = /^(\d{1,6})(?:\.(\d{1,3}))?$/.exec(texto.replace(/[\s,]/g, ""));
  if (!partes || (partes[2] && modelo !== "TONELADA")) return null;
  return (modelo === "TONELADA" ? Number(partes[1]) * 1000 + Number((partes[2] ?? "").padEnd(3, "0")) : Number(partes[1])) || null;
}

export function PantallaSimulador() {
  return useSesion().puede("VER_TARIFAS") ? <Contenido /> : <SinPermiso />;
}

function Contenido() {
  const { puede } = useSesion();
  const [listas, setListas] = useState<{ opciones: Opciones; recargos: RecargoPosible[] }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [datos, setDatos] = useState(INICIAL);
  const [respuesta, setRespuesta] = useState<{ pedido: string; simulacion?: Simulacion; error?: ErrorDeApi }>();

  useEffect(() => {
    let vigente = true;
    Promise.all([pedir<Opciones>("/tarifas/opciones"), pedir<RecargoPosible[]>("/simulaciones/recargos")])
      .then(([opciones, recargos]) => { if (vigente) { setListas({ opciones, recargos }); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  const s = respuesta?.simulacion;
  const modelo = s?.flete.modelo;
  const pideCantidad = !datos.precio.trim() && modelo ? POR_CANTIDAD[modelo] : undefined;
  const precio = datos.precio.trim() ? aCentimos(datos.precio) || null : undefined;
  const costo = datos.costo.trim() ? aCentimos(datos.costo) || null : undefined;
  const cantidad = pideCantidad && datos.cantidad.trim() ? aCantidad(datos.cantidad, modelo) : undefined;
  const porHora = listas?.recargos.some((r) => r.forma === "HORA" && datos.marcados.includes(r.tipo));
  const horas = /^[1-9]\d{0,2}$/.test(datos.horas.trim()) ? Number(datos.horas) : null;

  const errores = {
    precio: precio === null ? "Escriba el precio en soles, por ejemplo 4,800." : undefined,
    costo: costo === null ? "Escriba el costo en soles, por ejemplo 4.38." : undefined,
    cantidad: cantidad === null ? (modelo === "TONELADA" ? "Escriba las toneladas, por ejemplo 28 o 28.5." : "Escriba un número entero.") : undefined,
    horas: porHora && horas === null ? "Entre 1 y 999, en números enteros." : undefined,
  };
  const listo = datos.ruta_id && datos.unidad && !Object.values(errores).some(Boolean);
  const pedido = listo ? JSON.stringify({
    ruta_id: datos.ruta_id, unidad: datos.unidad, tipo_carga: datos.tipo_carga, cliente_id: datos.cliente_id || null,
    cantidad: cantidad ?? null, precio_centimos: precio ?? null, costo_km_centimos: costo ?? null, vuelve_vacio: datos.vacio,
    recargos: datos.marcados.map((tipo) => ({ tipo, horas: listas?.recargos.find((r) => r.tipo === tipo)?.forma === "HORA" ? horas : null })),
  }) : "";

  // Todo lo calcula el servidor: aquí solo se muestra.
  useEffect(() => {
    if (!pedido) return;
    let vigente = true;
    const espera = setTimeout(() => {
      pedir<Simulacion>("/simulaciones", { metodo: "POST", datos: JSON.parse(pedido) })
        .then((simulacion) => { if (vigente) setRespuesta({ pedido, simulacion }); })
        .catch((causa) => { if (vigente) setRespuesta({ pedido, error: comoErrorDeApi(causa) }); });
    }, 250);
    return () => { vigente = false; clearTimeout(espera); };
  }, [pedido]);

  const cambiar = (cambio: Partial<Datos>) => setDatos((antes) => ({ ...antes, ...cambio }));
  const campo = (clave: "ruta_id" | "unidad" | "cliente_id" | "cantidad" | "precio" | "costo" | "horas") => ({ value: datos[clave], onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });
  /** Al cambiar de carga se quita el recargo de la anterior y se marca el de la nueva, si tiene precio. */
  function elegirCarga(tipo_carga: string) {
    const de = (carga: string) => listas?.recargos.filter((r) => r.tipo_carga === carga && r.forma).map((r) => r.tipo) ?? [];
    cambiar({ tipo_carga, marcados: [...new Set([...datos.marcados.filter((t) => !de(datos.tipo_carga).includes(t)), ...de(tipo_carga)])] });
  }

  if (falla) return <div><AvisoDeError error={falla} /><Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton></div>;
  if (!listas) return <p role="status" className="text-gris">Cargando el simulador…</p>;

  const { opciones, recargos } = listas;
  const rutas = opciones.rutas.filter((r) => r.estado === "ACTIVO");
  return (
    <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
      <Tarjeta>
        <h2 className="border-b border-linea px-4 py-3 font-bold">Simular un flete</h2>
        <div className="grid grid-cols-1 gap-5 p-4">
          <Selector etiqueta="Ruta" {...campo("ruta_id")} ayuda={rutas.length ? undefined : "Todavía no hay rutas activas. Regístrelas en la pestaña «Rutas»."}>
            <option value="" disabled>Elija la ruta</option>
            {rutas.map((r) => <option key={r.id} value={r.id}>{`${r.nombre} (${numero(r.km_reales)} km)`}</option>)}
          </Selector>
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Selector etiqueta="Tipo de unidad" {...campo("unidad")}>
              <option value="" disabled>Elija la unidad</option>
              {opciones.unidades.map((u) => <option key={u} value={u}>{u}</option>)}
            </Selector>
            <Selector etiqueta="Tipo de carga" value={datos.tipo_carga} onChange={(e) => elegirCarga(e.target.value)}>
              {opciones.cargas.map((c) => <option key={c.codigo} value={c.codigo}>{c.nombre}</option>)}
            </Selector>
          </div>
          <Selector etiqueta="Cliente" {...campo("cliente_id")} ayuda="Aparecen los que tienen convenio. Los demás pagan la tarifa general.">
            <option value="">Cualquier cliente sin convenio</option>
            {opciones.con_convenio.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          {pideCantidad && <Campo etiqueta={pideCantidad} inputMode="decimal" maxLength={10} autoComplete="off" {...campo("cantidad")} error={errores.cantidad} />}
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Campo etiqueta="Probar con otro precio" inputMode="decimal" maxLength={13} autoComplete="off" placeholder="S/ 0.00" {...campo("precio")} error={errores.precio} ayuda="Por todo el flete, sin IGV. Vacío: usa la tarifa." />
            {puede("VER_MARGENES") && <Campo etiqueta="Probar con otro costo por km" inputMode="decimal" maxLength={8} autoComplete="off" placeholder="S/ 0.00" {...campo("costo")} error={errores.costo} ayuda="Vacío: usa el costo registrado." />}
          </div>
          <Casilla checked={datos.vacio} onChange={(e) => cambiar({ vacio: e.target.checked })}>Vuelve vacío: el costo cuenta también los km de regreso</Casilla>
          <fieldset className="border-t border-linea pt-4">
            <legend className="float-left mb-1 text-sm font-semibold">Recargos</legend>
            <div className="clear-both">
              {recargos.map((r) => {
                const marcado = datos.marcados.includes(r.tipo);
                return (
                  <div key={r.tipo} className="flex flex-wrap items-center gap-x-4">
                    <Casilla checked={marcado} disabled={!r.forma} onChange={() => cambiar({ marcados: marcado ? datos.marcados.filter((t) => t !== r.tipo) : [...datos.marcados, r.tipo] })}>
                      {r.nombre} <span className="text-sm text-gris">{r.forma && r.valor !== null ? valorDe({ forma: r.forma, valor: r.valor }) : "sin precio registrado"}</span>
                    </Casilla>
                    {marcado && r.forma === "HORA" && <Campo compacto etiqueta="Horas" inputMode="numeric" maxLength={3} autoComplete="off" className="w-32" {...campo("horas")} error={errores.horas} />}
                  </div>
                );
              })}
            </div>
          </fieldset>
        </div>
      </Tarjeta>

      <Tarjeta className="lg:sticky lg:top-20">
        <h2 className="border-b border-linea px-4 py-3 font-bold">Resultado</h2>
        <div className="grid gap-4 p-4" aria-live="polite" aria-busy={Boolean(pedido) && respuesta?.pedido !== pedido}>
          {!datos.ruta_id || !datos.unidad ? <p className="text-gris">Elija la ruta y el tipo de unidad para ver cuánto cobrar.</p>
            : !listo ? <p className="text-gris">Corrija los datos marcados para volver a calcular.</p>
              : respuesta?.error ? <AvisoDeError error={respuesta.error} />
                : !s ? <p className="text-gris">Calculando…</p>
                  : <Resultado s={s} unidad={datos.unidad} vacio={datos.vacio} />}
        </div>
        <div className="border-t border-linea p-4">
          <Boton disabled title="Las cotizaciones llegan en la siguiente etapa.">Crear cotización</Boton>
          <p className="mt-2 text-sm text-gris">Próximamente. El simulador no guarda nada.</p>
        </div>
      </Tarjeta>
    </div>
  );
}

function Resultado({ s, unidad, vacio }: { s: Simulacion; unidad: string; vacio: boolean }) {
  const { puede } = useSesion();
  const { flete, cuenta, costo } = s;
  if (!flete.origen) return <Aviso tono="alerta" titulo={`No hay precio para esta ruta con ${unidad}`}>Escriba uno en «Probar con otro precio»: contará como fuera de tarifario. También puede registrar la tarifa en la pestaña «Tarifas».</Aviso>;

  const m = flete.modelo && MODELOS[flete.modelo];
  const origen = flete.origen === "MANUAL" ? "Precio escrito a mano: fuera de tarifario" : (
    <>
      <Link href={`/panel/tarifario/${flete.tarifa_id}`} className="font-medium text-azul hover:underline">{flete.convenio ? `Convenio de ${flete.convenio}` : "Tarifa general"}</Link>
      {flete.origen === "CUALQUIER_RUTA" && ", para cualquier ruta"}
      {m && flete.precio !== undefined && <span className="block">{soles(flete.precio)} {m.por}{flete.cantidad !== undefined && flete.modelo !== "VIAJE" && ` × ${numero(flete.modelo === "TONELADA" ? flete.cantidad / 1000 : flete.cantidad)}${flete.modelo === "KILOMETRO" ? " km" : ` ${m.unidades}`}`}</span>}
    </>
  );
  if (!cuenta || flete.monto === undefined) return <Aviso titulo={`Este precio es ${m?.por}`}>{origen} Escriba {flete.modelo === "BULTO" ? "cuántos" : "cuántas"} {m?.unidades} van para calcular el flete.</Aviso>;

  return (
    <>
      <dl>
        <Renglon nombre="Flete" detalle={origen} valor={soles(flete.monto)} />
        {cuenta.recargos.map((r) => <Renglon key={r.tipo} nombre={r.nombre} detalle={<>{valorDe(r)}{r.horas !== null && ` × ${r.horas} ${r.horas === 1 ? "hora" : "horas"}`}</>} valor={soles(r.monto)} />)}
        <Renglon fuerte nombre="Subtotal sin IGV" valor={soles(cuenta.subtotal)} />
        <Renglon nombre={`IGV (${cuenta.porcentaje_igv} %)`} valor={soles(cuenta.igv)} />
        <Renglon grande nombre="Total a cobrar" valor={soles(cuenta.total)} />
      </dl>
      {costo && (
        <dl className="border-t border-linea pt-2">
          <Renglon nombre="Kilómetros a costear" detalle={vacio ? `${numero(s.km)} de ida y ${numero(s.km)} de regreso` : "Solo la ida"} valor={`${numero(costo.km)} km`} />
          <Renglon nombre="Costo estimado" detalle={`${soles(costo.por_km)} por km × ${numero(costo.km)} km`} valor={soles(costo.monto)} />
          <Renglon grande nombre="Margen estimado" detalle={`${costo.porcentaje} % del subtotal`} valor={soles(costo.margen)} />
        </dl>
      )}
      {s.alcanza === null ? (
        <Aviso tono="alerta" titulo={`${unidad} no tiene costo por kilómetro`}>No se puede saber si este precio alcanza. {puede("CAMBIAR_COSTEO") ? "Regístrelo en «Recargos y costos»." : "Pida al administrador que lo registre."}</Aviso>
      ) : s.alcanza ? <Aviso tono="ok" titulo="El precio cubre el costo estimado">{costo ? `Quedan ${soles(costo.margen)} sin IGV.` : "Puede ofrecerlo."}</Aviso>
        : costo ? <Aviso tono="critico" titulo="Este flete pierde plata">Cobra {soles(cuenta.subtotal)} y el costo estimado es {soles(costo.monto)}: faltan {soles(-costo.margen)}, sin IGV.</Aviso>
          : <Aviso tono="critico" titulo="El precio está por debajo del costo estimado">Consulte con el administrador antes de ofrecerlo.</Aviso>}
    </>
  );
}

function Renglon({ nombre, detalle, valor, fuerte = false, grande = false }: { nombre: string; detalle?: ReactNode; valor: string; fuerte?: boolean; grande?: boolean }) {
  return (
    <div className={`flex items-baseline justify-between gap-4 border-b border-linea py-2.5 last:border-b-0 ${fuerte || grande ? "font-semibold" : ""}`}>
      <dt className="min-w-0">{nombre}{detalle && <span className="block text-sm font-normal text-gris">{detalle}</span>}</dt>
      <dd className={`shrink-0 tabular-nums ${grande ? "font-titulo text-xl font-extrabold text-azul" : ""}`}>{valor}</dd>
    </div>
  );
}
