"use client";

import { useEffect, useMemo, useState, type FormEvent } from "react";
import { AreaDeTexto, Boton, Campo, CampoDeArchivo, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";

type Guardados = { direccion: string | null; telefono: string | null; correo: string | null; condiciones: string | null; /** Imagen incrustada. */ logo: string | null; empresa: string; ruc: string };
type Textos = { direccion: string; telefono: string; correo: string; condiciones: string };

/** Logo, dirección y condiciones que salen en el PDF de las cotizaciones. */
export function PanelDeDatosDelDocumento({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: () => void }) {
  const [guardados, setGuardados] = useState<Guardados>();
  const [datos, setDatos] = useState<Textos>({ direccion: "", telefono: "", correo: "", condiciones: "" });
  const [logo, setLogo] = useState<File>();
  const [sinLogo, setSinLogo] = useState(false);
  const [error, setError] = useState<{ campo: string; mensaje: string }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<Guardados>("/datos-documento")
      .then((g) => { if (vigente) { setGuardados(g); setDatos({ direccion: g.direccion ?? "", telefono: g.telefono ?? "", correo: g.correo ?? "", condiciones: g.condiciones ?? "" }); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const elegido = useMemo(() => logo && URL.createObjectURL(logo), [logo]);
  useEffect(() => () => { if (elegido) URL.revokeObjectURL(elegido); }, [elegido]);
  const imagen = elegido ?? (sinLogo ? null : guardados?.logo);
  const de = (campo: string) => error?.campo === campo ? error.mensaje : undefined;
  const campo = (clave: keyof Textos) => ({ value: datos[clave], error: de(clave), disabled: guardando, onChange: (e: { target: { value: string } }) => { setDatos((antes) => ({ ...antes, [clave]: e.target.value })); setError(undefined); } });

  async function guardar(e: FormEvent) {
    e.preventDefault();
    setGuardando(true);
    setFalla(undefined);
    setError(undefined);
    const envio = new FormData();
    for (const [clave, valor] of Object.entries(datos)) envio.set(clave, valor);
    if (logo) envio.set("logo", logo);
    else if (sinLogo) envio.set("quitar_logo", "1");
    try {
      await pedir("/datos-documento", { metodo: "POST", datos: envio });
      alTerminar();
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo) setError({ campo: nueva.campo, mensaje: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo="Datos del documento" lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      {!guardados ? !falla && <p role="status" className="text-gris">Cargando…</p> : (
        <form noValidate onSubmit={guardar} className="grid grid-cols-1 gap-5">
          <p className="leading-relaxed">Salen en las cotizaciones que emita desde ahora, junto con {guardados.empresa} y su RUC {guardados.ruc}. Las ya emitidas no cambian.</p>
          <div className="grid gap-3">
            {imagen && (
              <div className="grid justify-items-start gap-2">
                {/* eslint-disable-next-line @next/next/no-img-element -- imagen privada, ya incrustada */}
                <img src={imagen} alt="Logo de la empresa" className="max-h-24 max-w-full rounded border border-linea bg-superficie p-2" />
                <Boton tono="linea" tamano="chico" disabled={guardando} onClick={() => { setLogo(undefined); setSinLogo(true); setError(undefined); }}>Quitar logo</Boton>
              </div>
            )}
            <CampoDeArchivo etiqueta="Logo" archivo={logo} acepta="image/png,image/jpeg" disabled={guardando} error={de("logo")} ayuda="PNG o JPG, hasta 2 MB. Mejor si es más ancho que alto." alCambiar={(nuevo) => { setLogo(nuevo); setSinLogo(false); setError(undefined); }} />
          </div>
          <Campo etiqueta="Dirección" maxLength={250} autoComplete="off" {...campo("direccion")} />
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Campo etiqueta="Teléfono" type="tel" maxLength={40} autoComplete="off" {...campo("telefono")} />
            <Campo etiqueta="Correo" type="email" maxLength={254} autoComplete="off" {...campo("correo")} />
          </div>
          <AreaDeTexto etiqueta="Condiciones habituales" rows={6} maxLength={2000} {...campo("condiciones")} ayuda="Se proponen en cada cotización nueva y ahí se pueden cambiar." />
          <div className="flex flex-wrap justify-end gap-3">
            <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
            <Boton type="submit" cargando={guardando && "Guardando…"}>Guardar datos</Boton>
          </div>
        </form>
      )}
    </Dialogo>
  );
}
