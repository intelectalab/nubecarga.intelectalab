"use client";

import { useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, CampoDeArchivo, Dialogo, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { CATEGORIAS, type Casillero } from "./tipos";

const MAXIMO_MB = 10;

type Clave = "numero" | "categoria" | "fecha_emision" | "fecha_vencimiento" | "archivo";

/** Sube el primero, lo renueva con otro archivo, o corrige los datos del que está en uso. */
export function PanelDeDocumento({ modo, ruta, titular, casillero, alCerrar, alTerminar }: {
  modo: "subir" | "corregir";
  ruta: string;
  titular: string;
  casillero: Casillero;
  alCerrar: () => void;
  alTerminar: (mensaje: string) => void;
}) {
  const { en_uso: actual, nombre, vence } = casillero;
  const corrige = modo === "corregir";
  const esLicencia = casillero.tipo === "LICENCIA";
  const renueva = !corrige && actual !== null;
  const [datos, setDatos] = useState({
    numero: corrige ? actual?.numero ?? "" : "",
    // Al renovar suele seguir siendo la misma: se propone la actual.
    categoria: actual?.categoria ?? "",
    fecha_emision: corrige ? actual?.fecha_emision ?? "" : "",
    fecha_vencimiento: corrige ? actual?.fecha_vencimiento ?? "" : "",
  });
  const [archivo, setArchivo] = useState<File>();
  const [errores, setErrores] = useState<Partial<Record<Clave, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);

  const campo = (clave: keyof typeof datos) => ({
    value: datos[clave],
    error: errores[clave],
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos: Partial<Record<Clave, string>> = {
      numero: datos.numero.trim() ? undefined : "Escriba el número del documento.",
      categoria: !esLicencia || datos.categoria ? undefined : "Elija la categoría.",
      fecha_emision: !vence || datos.fecha_emision ? undefined : "Elija la fecha de emisión.",
      fecha_vencimiento: !vence ? undefined : !datos.fecha_vencimiento ? "Elija la fecha de vencimiento." : datos.fecha_emision && datos.fecha_vencimiento <= datos.fecha_emision ? "El vencimiento debe ser después de la emisión." : undefined,
      archivo: corrige ? undefined : !archivo ? "Elija el archivo." : archivo.size > MAXIMO_MB * 1024 * 1024 ? `El archivo pesa ${(archivo.size / 1024 / 1024).toFixed(1)} MB y el máximo es ${MAXIMO_MB} MB.` : undefined,
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      if (corrige && actual) {
        await pedir(`/documentos/${actual.id}`, { metodo: "PUT", datos: { numero: datos.numero, ...(esLicencia && { categoria: datos.categoria }), fecha_emision: datos.fecha_emision || null, ...(vence && { fecha_vencimiento: datos.fecha_vencimiento }) } });
      } else if (archivo) {
        const formulario = new FormData();
        formulario.set("tipo", casillero.tipo);
        formulario.set("numero", datos.numero);
        if (esLicencia) formulario.set("categoria", datos.categoria);
        if (datos.fecha_emision) formulario.set("fecha_emision", datos.fecha_emision);
        if (vence) formulario.set("fecha_vencimiento", datos.fecha_vencimiento);
        formulario.set("archivo", archivo);
        await pedir(`${ruta}/documentos`, { metodo: "POST", datos: formulario });
      }
      alTerminar(corrige ? `Se corrigieron los datos: ${nombre}.` : renueva ? `Se renovó: ${nombre}. El anterior quedó en el historial.` : `Se subió: ${nombre}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo && (nueva.campo in datos || nueva.campo === "archivo")) setErrores({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo={corrige ? "Corregir datos" : renueva ? "Renovar documento" : "Subir documento"} lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      <p className="mb-5"><strong>{nombre}</strong> de {titular}</p>
      <form noValidate onSubmit={guardar} className="grid gap-5">
        <Campo autoFocus etiqueta="Número" autoComplete="off" maxLength={60} {...campo("numero")} />
        {esLicencia && (
          <Selector etiqueta="Categoría" {...campo("categoria")}>
            <option value="">Elija la categoría</option>
            {CATEGORIAS.map((c) => <option key={c} value={c}>{c}</option>)}
          </Selector>
        )}
        <div className="grid items-start gap-5 sm:grid-cols-2">
          <Campo etiqueta={vence ? "Emisión" : "Emisión (opcional)"} type="date" {...campo("fecha_emision")} />
          {vence && <Campo etiqueta="Vencimiento" type="date" {...campo("fecha_vencimiento")} />}
        </div>
        {!corrige && <CampoDeArchivo etiqueta="Archivo" acepta=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" archivo={archivo} alCambiar={(nuevo) => { setArchivo(nuevo); setErrores((antes) => ({ ...antes, archivo: undefined })); }} error={errores.archivo} disabled={guardando} ayuda={`PDF, JPG o PNG de hasta ${MAXIMO_MB} MB.`} />}
        {actual && actual.cubre > 1 && <Aviso tono="alerta">{corrige ? `Esta póliza cubre a ${actual.cubre} conductores: el cambio se aplica a todos.` : `Esta póliza cubre a ${actual.cubre} conductores y aquí solo renueva la de ${titular}. Para renovarla a varios, use «Subir SCTR» en la lista de conductores.`}</Aviso>}
        {renueva && <p className="text-sm text-gris">El documento actual pasa al historial y este toma su lugar.</p>}
        {corrige && <p className="text-sm text-gris">Para cambiar el archivo, use «Renovar».</p>}
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando && (corrige ? "Guardando…" : "Subiendo…")}>{corrige ? "Guardar cambios" : renueva ? "Renovar" : "Subir"}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
