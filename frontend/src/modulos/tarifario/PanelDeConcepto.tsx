"use client";

import { useEffect, useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos } from "@/lib/dinero";
import { fechaCorta, hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { CLASES, FORMAS, soles, valorDe, type Clase, type Concepto, type Forma, type Valor } from "./conceptos";

type Datos = { codigo: string; forma: Forma; valor: string; vigencia_desde: string; vigencia_hasta: string };
type Revision = { ejemplo: { cantidad: number; monto: number }; reemplaza: (Valor & { termina: string }) | null; impedimento: string | null };

/** Registra un recargo o un costo. Con «actual» ya se sabe de cuál es. */
export function PanelDeConcepto({ clase, opciones = [], actual, alCerrar, alTerminar }: {
  clase: Clase;
  opciones?: { codigo: string; nombre: string }[];
  actual?: Concepto;
  alCerrar: () => void;
  alTerminar: (mensaje: string) => void;
}) {
  const c = CLASES[clase];
  const [datos, setDatos] = useState<Datos>({ codigo: actual?.codigo ?? "", forma: actual?.actual?.forma ?? c.formas[0], valor: "", vigencia_desde: hoy(), vigencia_hasta: "" });
  const [errores, setErrores] = useState<Partial<Record<keyof Datos, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const [revisado, setRevisado] = useState<{ pedido: string; revision: Revision }>();

  const enPorcentaje = datos.forma === "PORCENTAJE";
  // «15.5» son 1550 centésimas: se lee igual que un importe con dos decimales.
  const valor = aCentimos(datos.valor.replace("%", ""));
  const envio = {
    [c.clave]: datos.codigo, ...(clase === "recargos" && { forma: datos.forma }), [enPorcentaje ? "porcentaje_centesimos" : "precio_centimos"]: valor,
    vigencia_desde: datos.vigencia_desde, vigencia_hasta: datos.vigencia_hasta || null,
  };
  const completo = datos.codigo && valor && datos.vigencia_desde >= hoy() && (!datos.vigencia_hasta || datos.vigencia_hasta >= datos.vigencia_desde);
  const pedido = completo ? JSON.stringify(envio) : "";
  const revision = pedido && revisado?.pedido === pedido ? revisado.revision : undefined;

  // El ejemplo y lo que reemplaza los calcula el servidor, con las mismas reglas con que guarda.
  useEffect(() => {
    if (!pedido) return;
    let vigente = true;
    const espera = setTimeout(() => {
      pedir<Revision>(`${CLASES[clase].api}/revision`, { metodo: "POST", datos: JSON.parse(pedido) })
        .then((nueva) => { if (vigente) setRevisado({ pedido, revision: nueva }); })
        .catch(() => {}); // Es solo una ayuda: si falla, al guardar se dirá qué pasó.
    }, 350);
    return () => { vigente = false; clearTimeout(espera); };
  }, [pedido, clase]);

  const cambiar = (cambio: Partial<Datos>) => { setDatos((antes) => ({ ...antes, ...cambio })); setErrores((antes) => ({ ...antes, ...Object.fromEntries(Object.keys(cambio).map((x) => [x, undefined])) })); };
  const campo = (clave: keyof Datos) => ({ value: datos[clave], error: errores[clave], disabled: guardando, onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }) });
  const nombre = c.nombre(actual ?? opciones.find((o) => o.codigo === datos.codigo) ?? { nombre: "" });

  async function guardar(e: FormEvent) {
    e.preventDefault();
    const nuevos: typeof errores = {
      codigo: datos.codigo ? undefined : clase === "recargos" ? "Elija el recargo." : "Elija el tipo de unidad.",
      valor: valor ? undefined : enPorcentaje ? "Escriba el porcentaje, por ejemplo 15 o 12.5." : `Escriba el ${c.que} en soles, por ejemplo ${clase === "recargos" ? "60 o 120.50" : "4.38"}.`,
      vigencia_desde: !datos.vigencia_desde ? "Elija desde cuándo rige." : datos.vigencia_desde < hoy() ? "Empieza hoy o más adelante, nunca en una fecha pasada." : undefined,
      vigencia_hasta: datos.vigencia_hasta && datos.vigencia_hasta < datos.vigencia_desde ? "La fecha final no puede ser antes de la fecha de inicio." : undefined,
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      await pedir(c.api, { metodo: "POST", datos: envio });
      alTerminar(`Se registró: ${nombre}, ${valorDe({ forma: datos.forma, valor: valor! })}. Rige desde el ${fechaCorta(datos.vigencia_desde)}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      const suyo = { [c.clave]: "codigo", precio_centimos: "valor", porcentaje_centesimos: "valor", forma: "forma", vigencia_desde: "vigencia_desde", vigencia_hasta: "vigencia_hasta" }[nueva.campo ?? ""];
      if (suyo) setErrores({ [suyo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  const ejemplo = revision && {
    FIJO: <>Cada viaje con este recargo sumaría </>,
    HORA: <>Ejemplo: por {revision.ejemplo.cantidad} horas se sumarían </>,
    PORCENTAJE: <>Ejemplo: a un flete de {soles(revision.ejemplo.cantidad)} se le sumarían </>,
    KILOMETRO: <>Ejemplo: recorrer {revision.ejemplo.cantidad} km costaría </>,
  }[datos.forma];

  return (
    <Dialogo titulo={!actual ? c.nuevo : actual.actual ? `Cambiar ${c.que}` : `Poner ${c.que}`} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid grid-cols-1 gap-5">
        {actual ? (
          <div className="rounded border border-linea bg-papel px-4 py-3 text-sm leading-relaxed">
            <strong className="block text-base text-azul">{nombre}</strong>
            <span className="text-gris">{actual.actual ? `${actual.estado === "VIGENTE" ? "Hoy" : ESTADO_ANTERIOR[actual.estado]}: ${valorDe(actual.actual)}` : `Todavía no tiene ${c.que}`}</span>
          </div>
        ) : (
          <Selector etiqueta={clase === "recargos" ? "Recargo" : "Tipo de unidad"} {...campo("codigo")}>
            <option value="" disabled>{clase === "recargos" ? "Elija el recargo" : "Elija la unidad"}</option>
            {opciones.map((o) => <option key={o.codigo} value={o.codigo}>{o.nombre}</option>)}
          </Selector>
        )}
        <div className="grid items-start gap-5 sm:grid-cols-2">
          {c.formas.length > 1 && (
            <Selector etiqueta="Cómo se cobra" {...campo("forma")}>
              {c.formas.map((f) => <option key={f} value={f}>{FORMAS[f].nombre}</option>)}
            </Selector>
          )}
          <Campo etiqueta={FORMAS[datos.forma].campo} inputMode="decimal" maxLength={13} placeholder={enPorcentaje ? "0 %" : "S/ 0.00"} autoComplete="off" autoFocus={Boolean(actual)} {...campo("valor")} ayuda={enPorcentaje ? "Solo sobre el flete, no sobre otros recargos." : clase === "recargos" ? "En soles, sin IGV." : "En soles, con todo incluido."} />
        </div>
        <div className="grid items-start gap-5 sm:grid-cols-2">
          <Campo etiqueta="Vigente desde" type="date" min={hoy()} {...campo("vigencia_desde")} />
          <Campo etiqueta="Hasta (opcional)" type="date" min={datos.vigencia_desde} {...campo("vigencia_hasta")} ayuda="Vacío: rige hasta que registre otro." />
        </div>
        {clase === "costos" && <p className="text-sm text-gris">{c.nota}</p>}

        <div aria-live="polite" className="grid gap-3">
          {revision && <Aviso>{ejemplo}<strong>{soles(revision.ejemplo.monto)}</strong>{clase === "recargos" ? " más IGV" : ""}.</Aviso>}
          {revision?.reemplaza && (
            <Aviso tono="alerta" titulo={`Ya hay un ${c.que} de ${valorDe(revision.reemplaza)}`}>
              Se cerrará el {fechaCorta(revision.reemplaza.termina)} y el nuevo regirá desde el {fechaCorta(datos.vigencia_desde)}. El anterior queda en el historial.
            </Aviso>
          )}
          {revision?.impedimento && <Aviso tono="critico" titulo="Con esa fecha no se puede registrar">{revision.impedimento}</Aviso>}
        </div>

        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>Guardar {c.que}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}

const ESTADO_ANTERIOR = { PROGRAMADA: "Programado", CERRADA: "Último que rigió", SIN_PRECIO: "" };
