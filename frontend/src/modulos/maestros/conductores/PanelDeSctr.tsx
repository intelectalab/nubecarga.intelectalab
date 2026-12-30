"use client";

import { useEffect, useState, type FormEvent } from "react";
import { Aviso, Boton, Campo, CampoDeArchivo, Dialogo, ListaParaMarcar } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCorta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { cuantoFalta } from "@/modulos/documentos/tipos";

const MAXIMO_MB = 10;

type Activo = { id: string; nombre: string; numero_documento: string; sctr: { vence: string; dias: number } | null };
type Clave = "numero" | "fecha_emision" | "fecha_vencimiento" | "archivo" | "conductores";

const conductores = (n: number) => `${n} ${n === 1 ? "conductor" : "conductores"}`;

/** Una sola póliza de SCTR para los conductores que se marquen. */
export function PanelDeSctr({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [activos, setActivos] = useState<Activo[]>();
  const [marcados, setMarcados] = useState<ReadonlySet<string>>(new Set());
  const [datos, setDatos] = useState({ numero: "", fecha_emision: "", fecha_vencimiento: "" });
  const [archivo, setArchivo] = useState<File>();
  const [errores, setErrores] = useState<Partial<Record<Clave, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<Activo[]>("/conductores/activos")
      .then((r) => { if (vigente) setActivos(r); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const campo = (clave: keyof typeof datos) => ({
    value: datos[clave],
    error: errores[clave],
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });
  const renuevan = activos?.filter((a) => a.sctr && marcados.has(a.id)).length ?? 0;

  async function guardar(evento: FormEvent) {
    evento.preventDefault();
    const nuevos: Partial<Record<Clave, string>> = {
      numero: datos.numero.trim() ? undefined : "Escriba el número de la póliza.",
      fecha_emision: datos.fecha_emision ? undefined : "Elija la fecha de emisión.",
      fecha_vencimiento: !datos.fecha_vencimiento ? "Elija la fecha de vencimiento." : datos.fecha_emision && datos.fecha_vencimiento <= datos.fecha_emision ? "El vencimiento debe ser después de la emisión." : undefined,
      archivo: !archivo ? "Elija el archivo." : archivo.size > MAXIMO_MB * 1024 * 1024 ? `El archivo pesa ${(archivo.size / 1024 / 1024).toFixed(1)} MB y el máximo es ${MAXIMO_MB} MB.` : undefined,
      conductores: marcados.size ? undefined : "Marque al menos un conductor.",
    };
    setErrores(nuevos);
    setFalla(undefined);
    if (!archivo || Object.values(nuevos).some(Boolean)) return;

    setGuardando(true);
    try {
      const formulario = new FormData();
      for (const [clave, valor] of Object.entries(datos)) formulario.set(clave, valor);
      for (const id of marcados) formulario.append("conductores[]", id);
      formulario.set("archivo", archivo);
      const { conductores: n } = await pedir<{ conductores: number }>("/conductores/sctr", { metodo: "POST", datos: formulario });
      alTerminar(`Se subió el SCTR de ${conductores(n)}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      const clave = nueva.campo?.split(".")[0];
      if (clave && (clave in datos || clave === "archivo" || clave === "conductores")) setErrores({ [clave]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Dialogo titulo="Subir SCTR" lateral alCerrar={alCerrar} bloqueado={guardando}>
      {falla && <AvisoDeError error={falla} />}
      {!activos && !falla && <p role="status" className="py-10 text-center text-gris">Cargando…</p>}
      {activos?.length === 0 && <Aviso tono="alerta" titulo="No hay conductores activos">Registre o active a un conductor para poder subir su SCTR.</Aviso>}
      {activos && activos.length > 0 && (
        <form noValidate onSubmit={guardar} className="grid gap-5">
          <p className="text-sm text-gris">Suba la póliza una vez y marque a quiénes cubre.</p>
          <Campo autoFocus etiqueta="Número de póliza" autoComplete="off" maxLength={60} {...campo("numero")} />
          <div className="grid items-start gap-5 sm:grid-cols-2">
            <Campo etiqueta="Emisión" type="date" {...campo("fecha_emision")} />
            <Campo etiqueta="Vencimiento" type="date" {...campo("fecha_vencimiento")} />
          </div>
          <CampoDeArchivo etiqueta="Archivo" acepta=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" archivo={archivo} alCambiar={(nuevo) => { setArchivo(nuevo); setErrores((antes) => ({ ...antes, archivo: undefined })); }} error={errores.archivo} disabled={guardando} ayuda={`PDF, JPG o PNG de hasta ${MAXIMO_MB} MB.`} />
          <ListaParaMarcar
            etiqueta="¿A quiénes cubre?"
            buscador="Nombre o documento"
            opciones={activos}
            claveDe={(a) => a.id}
            textoDe={(a) => `${a.nombre} ${a.numero_documento}`}
            marcados={marcados}
            alCambiar={(nuevos) => { setMarcados(nuevos); setErrores((antes) => ({ ...antes, conductores: undefined })); }}
            error={errores.conductores}
            disabled={guardando}
            detalle={(a) => (
              <>
                <span className="font-medium">{a.nombre}</span>
                <span className="block text-gris">{a.numero_documento}. {a.sctr ? `SCTR hasta el ${fechaCorta(a.sctr.vence)} (${cuantoFalta(a.sctr.dias).toLowerCase()})` : "Sin SCTR"}</span>
              </>
            )}
          />
          {renuevan > 0 && <p className="text-sm text-gris">{renuevan === 1 ? "1 conductor marcado ya tiene SCTR: el actual pasa" : `${renuevan} conductores marcados ya tienen SCTR: el actual de cada uno pasa`} al historial.</p>}
          <div className="flex flex-wrap justify-end gap-3">
            <Boton tono="linea" disabled={guardando} onClick={alCerrar}>Cancelar</Boton>
            <Boton type="submit" cargando={guardando && "Subiendo…"}>{marcados.size ? `Subir para ${conductores(marcados.size)}` : "Subir"}</Boton>
          </div>
        </form>
      )}
    </Dialogo>
  );
}
