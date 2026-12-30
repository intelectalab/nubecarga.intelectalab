"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Campo, Casilla, Selector, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos } from "@/lib/dinero";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { valorDe } from "./conceptos";
import { aCantidad, numero, POR_CANTIDAD, Resultado, type RecargoPosible, type Simulacion } from "./Resultado";
import { recordarSimulacion } from "./cotizaciones/tipos";
import { SinPermiso } from "./SinPermiso";
import { type Opciones } from "./tipos";

type Datos = { ruta_id: string; unidad: string; tipo_carga: string; cliente_id: string; cantidad: string; precio: string; costo: string; vacio: boolean; marcados: string[]; horas: string };

const INICIAL: Datos = { ruta_id: "", unidad: "", tipo_carga: "GENERAL", cliente_id: "", cantidad: "", precio: "", costo: "", vacio: false, marcados: [], horas: "1" };
export function PantallaSimulador() {
  return useSesion().puede("VER_TARIFAS") ? <Contenido /> : <SinPermiso />;
}

function Contenido() {
  const { puede } = useSesion();
  const router = useRouter();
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

  function cotizar() {
    recordarSimulacion({
      ruta_id: datos.ruta_id, unidad: datos.unidad, tipo_carga: datos.tipo_carga, cliente_id: datos.cliente_id, precio: datos.precio, vacio: datos.vacio, marcados: datos.marcados, horas: datos.horas,
      ...(pideCantidad && { [modelo === "TONELADA" ? "peso" : "cantidad"]: datos.cantidad }),
    });
    router.push("/panel/tarifario/cotizaciones/nueva?desde=simulador");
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
          <Boton disabled={!listo || !s?.cuenta || respuesta?.pedido !== pedido} onClick={cotizar}>Crear cotización</Boton>
          <p className="mt-2 text-sm text-gris">Se abre con estos datos ya llenos. El simulador no guarda nada.{costo !== undefined && " El costo de prueba no pasa a la cotización: ahí se usa el registrado."}</p>
        </div>
      </Tarjeta>
    </div>
  );
}
