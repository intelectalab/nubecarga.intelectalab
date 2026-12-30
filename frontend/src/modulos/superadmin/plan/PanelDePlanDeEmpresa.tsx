"use client";

import { useState, type FormEvent } from "react";
import { AreaDeTexto, Aviso, Boton, Campo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos } from "@/lib/dinero";
import { fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { MODALIDADES, type Modalidad, type Plan } from "../pagina/tipos";
import { useDatos } from "../useDatos";
import { hoy, precioDelPlan, type PlanRegistrado } from "./tipos";

type Empresa = { id: string; razon_social: string };
type Props = { empresa: Empresa; alCerrar: () => void; alTerminar: (mensaje: string) => void };
type Ficha = { planes: PlanRegistrado[] };

/** Pone un plan a la empresa o le cambia el que tiene. */
export function PanelDePlanDeEmpresa({ empresa, alCerrar, alTerminar }: Props) {
  const planes = useDatos<Plan[]>("/superadmin/planes");
  const ficha = useDatos<Ficha>(`/superadmin/empresas/${empresa.id}`);
  const [guardando, setGuardando] = useState(false);
  const listo = planes.datos && ficha.datos;

  return (
    <Dialogo titulo={ficha.datos?.planes.some((p) => p.estado === "VIGENTE") ? "Cambiar plan" : "Asignar plan"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      <p className="mb-5 font-semibold">{empresa.razon_social}</p>
      {listo
        ? <Formulario empresa={empresa} planes={planes.datos!} registrados={ficha.datos!.planes} guardando={guardando} alGuardar={setGuardando} alCerrar={alCerrar} alTerminar={alTerminar} />
        : <EstadoDeCarga falla={planes.falla ?? ficha.falla} alReintentar={() => { planes.recargar(); ficha.recargar(); }} />}
    </Dialogo>
  );
}

const enTexto = (centimos: number) => (centimos / 100).toFixed(centimos % 100 ? 2 : 0);

function Formulario({ empresa, planes, registrados, guardando, alGuardar, alCerrar, alTerminar }: Props & { planes: Plan[]; registrados: PlanRegistrado[]; guardando: boolean; alGuardar: (si: boolean) => void }) {
  const actual = registrados.find((p) => p.estado === "VIGENTE");
  const [plan, setPlan] = useState(actual?.codigo ?? "");
  const [precio, setPrecio] = useState(actual ? enTexto(actual.precio.centimos) : "");
  const [modalidad, setModalidad] = useState<Modalidad>(actual?.modalidad ?? "MES");
  const [desde, setDesde] = useState(hoy);
  const [nota, setNota] = useState("");
  const [errores, setErrores] = useState<{ plan?: string; precio?: string; desde?: string; nota?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const elegido = planes.find((p) => p.codigo === plan);
  const reemplazados = registrados.filter((p) => p.estado === "PROGRAMADO" && desde && p.desde >= desde);

  /** Propone el precio de la página; se puede cambiar por el acordado. */
  function elegir(codigo: string) {
    setPlan(codigo);
    setErrores({});
    const p = planes.find((x) => x.codigo === codigo);
    if (!p) return;
    setModalidad(p.modalidad);
    setPrecio(p.precio ? enTexto(p.precio.centimos) : "");
  }

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const centimos = aCentimos(precio);
    const nuevos = {
      plan: plan ? undefined : "Elija el plan.",
      precio: centimos === null ? "Escriba solo el monto, por ejemplo 220 o 42.50." : undefined,
      desde: desde ? undefined : "Elija desde cuándo rige.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    alGuardar(true);
    try {
      await pedir(`/superadmin/empresas/${empresa.id}/planes`, { metodo: "POST", datos: { plan, precio_centimos: centimos, modalidad, desde, nota: nota.trim() || null } });
      alTerminar(`${empresa.razon_social} ${desde > hoy() ? "tendrá" : "tiene"} el plan ${elegido?.nombre} desde el ${fechaCorta(desde)}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      const clave = nueva.campo === "precio_centimos" ? "precio" : nueva.campo;
      if (clave && ["plan", "precio", "desde", "nota"].includes(clave)) setErrores({ [clave]: nueva.message });
      else setFalla(nueva);
      alGuardar(false);
    }
  }

  return (
    <form noValidate onSubmit={guardar} className="grid gap-5">
      {falla && <AvisoDeError error={falla} />}
      {actual && <Aviso titulo={`Hoy tiene ${actual.nombre}`}>{precioDelPlan(actual)}, desde el {fechaCorta(actual.desde)}.</Aviso>}
      <Selector etiqueta="Plan" value={plan} onChange={(e) => elegir(e.target.value)} error={errores.plan} ayuda={elegido?.nota ?? undefined}>
        <option value="">Elija un plan</option>
        {planes.map((p) => <option key={p.codigo} value={p.codigo}>{p.nombre}</option>)}
      </Selector>
      <Campo etiqueta="Precio acordado en soles" inputMode="decimal" maxLength={12} autoComplete="off" value={precio} onChange={(e) => setPrecio(e.target.value)} error={errores.precio} ayuda={`${elegido?.precio ? `En la página cuesta ${precioDelPlan({ precio: elegido.precio, modalidad: elegido.modalidad })}. ` : ""}El precio acordado no cambia aunque después suba el de la página.`} />
      <Selector etiqueta="Forma de cobro" value={modalidad} onChange={(e) => setModalidad(e.target.value as Modalidad)}>
        {MODALIDADES.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
      </Selector>
      <Campo etiqueta="Rige desde" type="date" value={desde} onChange={(e) => setDesde(e.target.value)} error={errores.desde} ayuda="Con una fecha futura, el cambio queda programado." />
      {reemplazados.length > 0 && <Aviso tono="alerta" titulo="Reemplaza un cambio programado">{reemplazados.map((p) => `${p.nombre}, previsto desde el ${fechaCorta(p.desde)}`).join("; ")}. Quedará anulado.</Aviso>}
      <AreaDeTexto etiqueta="Nota (opcional)" rows={2} maxLength={300} value={nota} onChange={(e) => setNota(e.target.value)} error={errores.nota} ayuda="Por ejemplo, por qué se acordó otro precio." />
      <div className="flex flex-wrap justify-end gap-3">
        <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
        <Boton type="submit" cargando={guardando && "Guardando…"}>Guardar plan</Boton>
      </div>
    </form>
  );
}
