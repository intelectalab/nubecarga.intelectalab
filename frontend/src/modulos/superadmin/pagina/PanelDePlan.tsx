"use client";

import { useState, type FormEvent } from "react";
import { AreaDeTexto, Boton, Campo, Casilla, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { aCentimos } from "@/lib/dinero";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { MODALIDADES, type Modalidad, type Plan } from "./tipos";

type Textos = "nombre" | "para" | "nota" | "incluye" | "no_incluye" | "etiqueta" | "precio";

export function PanelDePlan({ plan, alCerrar, alTerminar }: { plan: Plan; alCerrar: () => void; alTerminar: (nombre: string) => void }) {
  const [datos, setDatos] = useState<Record<Textos, string>>({
    nombre: plan.nombre, para: plan.para, nota: plan.nota ?? "", incluye: plan.incluye.join("\n"), no_incluye: plan.no_incluye ?? "", etiqueta: plan.etiqueta ?? "",
    precio: plan.precio ? (plan.precio.centimos / 100).toFixed(plan.precio.centimos % 100 ? 2 : 0) : "",
  });
  const [modalidad, setModalidad] = useState<Modalidad>(plan.modalidad);
  const [visible, setVisible] = useState(plan.precio_visible);
  const [errores, setErrores] = useState<Partial<Record<Textos, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const campo = (clave: Textos) => ({
    value: datos[clave],
    error: errores[clave],
    autoComplete: "off",
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const incluye = datos.incluye.split("\n").map((l) => l.trim()).filter(Boolean);
    const centimos = datos.precio.trim() ? aCentimos(datos.precio) : null;
    const larga = incluye.find((l) => l.length > 120);
    const nuevos = {
      nombre: datos.nombre.trim() ? undefined : "Escriba el nombre del plan.",
      para: datos.para.trim() ? undefined : "Escriba a quién va dirigido.",
      incluye: !incluye.length ? "Escriba al menos una línea." : incluye.length > 12 ? `Son 12 líneas como máximo y escribió ${incluye.length}.` : larga ? `Cada línea puede tener 120 letras. Acorte «${larga.slice(0, 40)}…».` : undefined,
      precio: datos.precio.trim() && !centimos ? "Escriba solo el monto, por ejemplo 220 o 42.50." : visible && !centimos ? "Escriba el precio para poder mostrarlo." : undefined,
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      await pedir(`/superadmin/planes/${plan.codigo}`, { metodo: "PUT", datos: {
        desde: plan.version, nombre: datos.nombre, para: datos.para, nota: datos.nota.trim() || null, incluye, no_incluye: datos.no_incluye.trim() || null,
        etiqueta: datos.etiqueta.trim() || null, precio_centimos: centimos, modalidad, precio_visible: visible,
      } });
      alTerminar(datos.nombre.trim());
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      const clave = nueva.campo?.startsWith("incluye") ? "incluye" : nueva.campo === "precio_centimos" ? "precio" : nueva.campo;
      if (clave && clave in datos) setErrores({ [clave]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo={`Cambiar el plan ${plan.nombre}`} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid gap-5">
        <Campo autoFocus etiqueta="Nombre" maxLength={40} {...campo("nombre")} />
        <AreaDeTexto etiqueta="A quién va dirigido" rows={2} maxLength={200} {...campo("para")} />
        <AreaDeTexto etiqueta="Qué incluye" rows={7} {...campo("incluye")} ayuda="Una línea por cada punto, 12 como máximo." />
        <Campo etiqueta="Qué no incluye (opcional)" maxLength={120} {...campo("no_incluye")} />
        <Campo etiqueta="Nota bajo el precio (opcional)" maxLength={120} {...campo("nota")} />
        <Campo etiqueta="Etiqueta para destacarlo (opcional)" maxLength={40} {...campo("etiqueta")} ayuda="Con etiqueta, el plan se ve resaltado en la página." />
        <fieldset className="grid gap-5 border-t border-linea pt-5">
          <legend className="sr-only">Precio</legend>
          <div className="grid gap-5 sm:grid-cols-2">
            <Campo etiqueta="Precio en soles" inputMode="decimal" maxLength={12} {...campo("precio")} />
            <Selector etiqueta="Forma de cobro" className="min-w-0" value={modalidad} onChange={(e) => setModalidad(e.target.value as Modalidad)}>
              {MODALIDADES.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
            </Selector>
          </div>
          <Casilla checked={visible} onChange={(e) => setVisible(e.target.checked)}>Mostrar el precio en la página</Casilla>
          {!visible && <p className="-mt-3 text-sm text-gris">Mientras esté oculto, la página dirá «Precio según su flota».</p>}
        </fieldset>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Publicando…"}>Publicar cambio</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
