"use client";

import { useEffect, useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos, dinero, type Dinero } from "@/lib/dinero";
import { fechaCorta, hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { MODELOS, precioDe, rutaDe, type Modelo, type Opciones, type Tarifa } from "./tipos";

type Datos = { cliente_id: string; ruta_id: string; unidad: string; tipo_carga: string; modelo: Modelo; precio_centimos: string; vigencia_desde: string; vigencia_hasta: string };
type Revision = {
  ejemplo: { cantidad: number; flete: Dinero };
  reemplaza: { modelo: Modelo; precio: Dinero; termina: string } | null;
  impedimento: string | null;
};

/** Opción de la lista de rutas: el precio sirve para todas. */
const CUALQUIERA = "CUALQUIERA";

/** Registra una tarifa. Con «actual» es un cambio de precio: la ruta, la unidad, la carga y el cliente ya están decididos. */
export function PanelDeTarifa({ opciones, actual, alCerrar, alTerminar }: { opciones: Opciones; actual?: Tarifa; alCerrar: () => void; alTerminar: (mensaje: string, id: string) => void }) {
  const [datos, setDatos] = useState<Datos>(() => ({
    cliente_id: actual?.cliente?.id ?? "",
    ruta_id: actual ? actual.ruta?.id ?? CUALQUIERA : "",
    unidad: actual?.unidad ?? "",
    tipo_carga: actual?.tipo_carga ?? "",
    modelo: actual?.modelo ?? "VIAJE",
    precio_centimos: "",
    vigencia_desde: hoy(),
    vigencia_hasta: "",
  }));
  const [errores, setErrores] = useState<Partial<Record<keyof Datos, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const [revisado, setRevisado] = useState<{ pedido: string; revision: Revision }>();

  const centimos = aCentimos(datos.precio_centimos);
  const sinRuta = datos.ruta_id === CUALQUIERA;
  const envio = { ...datos, ruta_id: sinRuta ? null : datos.ruta_id, cliente_id: datos.cliente_id || null, tipo_carga: datos.tipo_carga || null, precio_centimos: centimos, vigencia_hasta: datos.vigencia_hasta || null };
  const completo = datos.ruta_id && datos.unidad && centimos && datos.vigencia_desde >= hoy() && (!datos.vigencia_hasta || datos.vigencia_hasta >= datos.vigencia_desde);
  const pedido = completo ? JSON.stringify(envio) : "";
  const revision = pedido && revisado?.pedido === pedido ? revisado.revision : undefined;

  // El ejemplo y la tarifa que reemplaza los calcula el servidor, con las mismas reglas con que guarda.
  useEffect(() => {
    if (!pedido) return;
    let vigente = true;
    const espera = setTimeout(() => {
      pedir<Revision>("/tarifas/revision", { metodo: "POST", datos: JSON.parse(pedido) })
        .then((nueva) => { if (vigente) setRevisado({ pedido, revision: nueva }); })
        .catch(() => {}); // Es solo una ayuda: si falla, al guardar se dirá qué pasó.
    }, 350);
    return () => { vigente = false; clearTimeout(espera); };
  }, [pedido]);

  const cambiar = (cambio: Partial<Datos>) => { setDatos((antes) => ({ ...antes, ...cambio })); setErrores((antes) => ({ ...antes, ...Object.fromEntries(Object.keys(cambio).map((c) => [c, undefined])) })); };
  const campo = (clave: keyof Datos) => ({ value: datos[clave], error: errores[clave], disabled: guardando, onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });

  async function guardar(e: FormEvent) {
    e.preventDefault();
    const nuevos: typeof errores = {
      ruta_id: datos.ruta_id ? undefined : "Elija la ruta.",
      unidad: datos.unidad ? undefined : "Elija el tipo de unidad.",
      precio_centimos: centimos ? undefined : "Escriba el precio en soles, por ejemplo 4,800 o 125.50.",
      vigencia_desde: !datos.vigencia_desde ? "Elija desde cuándo rige." : datos.vigencia_desde < hoy() ? "Una tarifa nueva empieza hoy o más adelante, nunca en una fecha pasada." : undefined,
      vigencia_hasta: datos.vigencia_hasta && datos.vigencia_hasta < datos.vigencia_desde ? "La fecha final no puede ser antes de la fecha de inicio." : undefined,
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const { id } = await pedir<{ id: string }>("/tarifas", { metodo: "POST", datos: envio });
      const ruta = sinRuta ? "cualquier ruta" : actual ? rutaDe(actual) : opciones.rutas.find((r) => r.id === datos.ruta_id)?.nombre;
      alTerminar(`Se registró la tarifa de ${ruta}, ${datos.unidad}. Rige desde el ${fechaCorta(datos.vigencia_desde)}.`, id);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  const modelo = MODELOS[datos.modelo];
  return (
    <Dialogo titulo={actual ? "Cambiar precio" : "Nueva tarifa"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid grid-cols-1 gap-5">
        {actual ? (
          <div className="rounded border border-linea bg-papel px-4 py-3 text-sm leading-relaxed">
            <strong className="block text-base text-azul">{rutaDe(actual)}</strong>
            {actual.cliente ? `Convenio con ${actual.cliente.nombre}` : "Tarifa general"} · {actual.unidad} · {actual.carga ?? "Cualquier carga"}
            <span className="block text-gris">Precio actual: {precioDe(actual)}, sin IGV</span>
          </div>
        ) : <>
          <Selector etiqueta="Para quién" {...campo("cliente_id")} ayuda={datos.cliente_id ? "Es un convenio: ese cliente paga este precio y no el general." : "Es una tarifa general. Elija un cliente para hacer un convenio."}>
            <option value="">Todos los clientes</option>
            {opciones.clientes.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Ruta" {...campo("ruta_id")} onChange={(e) => cambiar({ ruta_id: e.target.value, ...(e.target.value === CUALQUIERA && { modelo: "KILOMETRO" }) })} ayuda={sinRuta ? "Se usa solo si la ruta no tiene convenio ni tarifa general con esa unidad." : opciones.rutas.some((r) => r.estado === "ACTIVO") ? undefined : "Todavía no hay rutas activas. Regístrelas en la pestaña «Rutas»."}>
            <option value="" disabled>Elija la ruta</option>
            <option value={CUALQUIERA}>Cualquier ruta, por kilómetro</option>
            {opciones.rutas.filter((r) => r.estado === "ACTIVO").map((r) => <option key={r.id} value={r.id}>{`${r.nombre} (${r.km_reales.toLocaleString("es-PE")} km)`}</option>)}
          </Selector>
          <div className="grid gap-5 sm:grid-cols-2">
            <Selector etiqueta="Tipo de unidad" {...campo("unidad")}>
              <option value="" disabled>Elija la unidad</option>
              {opciones.unidades.map((u) => <option key={u} value={u}>{u}</option>)}
            </Selector>
            <Selector etiqueta="Tipo de carga" {...campo("tipo_carga")}>
              <option value="">Cualquier carga</option>
              {opciones.cargas.map((c) => <option key={c.codigo} value={c.codigo}>{c.nombre}</option>)}
            </Selector>
          </div>
          {datos.tipo_carga && <p className="-mt-3 text-sm text-gris">Un precio para una carga específica se usa antes que el de cualquier carga.</p>}
        </>}
        <div className="grid items-start gap-5 border-t border-linea pt-5 sm:grid-cols-2">
          <Selector etiqueta="Cómo se cobra" {...campo("modelo")} disabled={guardando || sinRuta} ayuda={sinRuta ? "Sin una ruta fija solo se cobra por kilómetro." : undefined}>
            {Object.entries(MODELOS).map(([codigo, m]) => <option key={codigo} value={codigo}>{m.nombre}</option>)}
          </Selector>
          <Campo etiqueta={modelo.precio} inputMode="decimal" maxLength={13} placeholder="S/ 0.00" autoComplete="off" autoFocus={Boolean(actual)} {...campo("precio_centimos")} ayuda="En soles, sin IGV." />
          <Campo etiqueta="Vigente desde" type="date" min={hoy()} {...campo("vigencia_desde")} />
          <Campo etiqueta="Hasta (opcional)" type="date" min={datos.vigencia_desde} {...campo("vigencia_hasta")} ayuda="Vacío: rige hasta que registre otra." />
        </div>

        <div aria-live="polite" className="grid gap-3">
          {revision && (
            <Aviso>
              {datos.modelo === "VIAJE" ? "Cada viaje se cobraría " : `Ejemplo: con ${revision.ejemplo.cantidad.toLocaleString("es-PE")} ${modelo.unidades}, el flete sería `}
              <strong>{dinero(revision.ejemplo.flete)}</strong> más IGV.
            </Aviso>
          )}
          {revision?.reemplaza && (
            <Aviso tono="alerta" titulo={`Ya hay una tarifa de ${precioDe(revision.reemplaza)}`}>
              Se cerrará el {fechaCorta(revision.reemplaza.termina)} y la nueva regirá desde el {fechaCorta(datos.vigencia_desde)}. Lo ya cotizado no cambia.
            </Aviso>
          )}
          {revision?.impedimento && <Aviso tono="critico" titulo="Con esa fecha no se puede registrar">{revision.impedimento}</Aviso>}
        </div>

        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>{actual ? "Guardar precio nuevo" : "Registrar tarifa"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
