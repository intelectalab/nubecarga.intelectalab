"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Dialogo, SelectorDeDistrito } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { saleDeLima, SelectorDeTramo, useTablaOficial } from "./SelectorDeTramo";
import type { Ruta } from "./tipos";

type Datos = { nombre: string; origen_ubigeo: string; destino_ubigeo: string; km_reales: string; tramo_anexo_ii_id: string };

/** Registra una ruta o cambia sus datos. */
export function PanelDeRuta({ ruta, alCerrar, alTerminar }: { ruta?: Ruta; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [datos, setDatos] = useState<Datos>(() => ({
    nombre: ruta?.nombre ?? "",
    origen_ubigeo: ruta?.origen_ubigeo ?? "",
    destino_ubigeo: ruta?.destino_ubigeo ?? "",
    km_reales: ruta ? String(ruta.km_reales) : "",
    tramo_anexo_ii_id: ruta?.tramo?.id ?? "",
  }));
  const [errores, setErrores] = useState<Partial<Record<keyof Datos, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);

  const oficial = useTablaOficial();

  const cambiar = (cambio: Partial<Datos>) => setDatos((antes) => ({ ...antes, ...cambio }));
  const campo = (clave: "nombre" | "km_reales") => ({
    value: datos[clave],
    error: errores[clave],
    autoComplete: "off",
    onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value }),
  });
  const mismoDistrito = datos.origen_ubigeo.length === 6 && datos.origen_ubigeo === datos.destino_ubigeo;

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    // «1,012» y «1 012» son mil doce; «10.5» no se redondea sin avisar.
    const km = datos.km_reales.trim().replace(/^(\d{1,3})[,\s](\d{3})$/, "$1$2");
    const nuevos: typeof errores = {
      nombre: datos.nombre.trim() ? undefined : "Escriba el nombre de la ruta.",
      origen_ubigeo: datos.origen_ubigeo.length === 6 ? undefined : "Elija el departamento, la provincia y el distrito de origen.",
      destino_ubigeo: datos.destino_ubigeo.length === 6 ? undefined : "Elija el departamento, la provincia y el distrito de destino.",
      km_reales: !km ? "Escriba los kilómetros reales." : /^\d+$/.test(km) && Number(km) >= 1 && Number(km) <= 5000 ? undefined : "Escriba un número sin decimales, entre 1 y 5,000.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const nombre = datos.nombre.trim();
      // Sin la tabla a la vista no se manda nada, y el tramo queda como estaba.
      const tramo = !oficial.tabla ? undefined : saleDeLima(oficial.tabla, datos.origen_ubigeo) ? datos.tramo_anexo_ii_id || null : null;
      await pedir(ruta ? `/rutas/${ruta.id}` : "/rutas", { metodo: ruta ? "PUT" : "POST", datos: { ...datos, km_reales: Number(km), tramo_anexo_ii_id: tramo } });
      alTerminar(ruta ? `Se guardaron los cambios de ${nombre}.` : `Se registró la ruta ${nombre}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && nueva.campo in datos) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo={ruta ? "Editar ruta" : "Registrar ruta"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid gap-5">
        <Campo autoFocus etiqueta="Nombre" maxLength={120} {...campo("nombre")} ayuda="Como la llaman en su empresa. La ida y la vuelta son dos rutas distintas." />
        <fieldset className="border-t border-linea pt-4">
          <legend className="float-left mb-3 w-full font-titulo font-bold text-azul">Origen</legend>
          <div className="clear-both"><SelectorDeDistrito valor={datos.origen_ubigeo} alCambiar={(origen_ubigeo) => cambiar({ origen_ubigeo })} error={errores.origen_ubigeo} /></div>
        </fieldset>
        <fieldset className="border-t border-linea pt-4">
          <legend className="float-left mb-3 w-full font-titulo font-bold text-azul">Destino</legend>
          <div className="clear-both"><SelectorDeDistrito valor={datos.destino_ubigeo} alCambiar={(destino_ubigeo) => cambiar({ destino_ubigeo })} error={errores.destino_ubigeo} /></div>
          {mismoDistrito && <p className="mt-2 text-sm text-alerta">El origen y el destino son el mismo distrito. Déjelo así solo si es un traslado local.</p>}
        </fieldset>
        <div className="border-t border-linea pt-5">
          <Campo etiqueta="Kilómetros reales" inputMode="numeric" maxLength={7} className="max-w-60" {...campo("km_reales")} ayuda="Distancia de carretera, solo de ida." />
        </div>
        <fieldset className="border-t border-linea pt-4">
          <legend className="float-left mb-3 w-full font-titulo font-bold text-azul">Tabla del MTC</legend>
          <div className="clear-both grid"><SelectorDeTramo {...oficial} origen={datos.origen_ubigeo} valor={datos.tramo_anexo_ii_id} alCambiar={(tramo_anexo_ii_id) => cambiar({ tramo_anexo_ii_id })} retirado={ruta?.tramo_retirado} error={errores.tramo_anexo_ii_id} /></div>
        </fieldset>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && "Guardando…"}>{ruta ? "Guardar cambios" : "Registrar ruta"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
