"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Confirmacion, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "../AvisoDeError";

export type Sucursal = { id: string; nombre: string; direccion: string | null; personas: number };

export function VentanaDeSucursal({ sucursal, alCerrar, alTerminar }: { sucursal?: Sucursal; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [nombre, setNombre] = useState(sucursal?.nombre ?? "");
  const [direccion, setDireccion] = useState(sucursal?.direccion ?? "");
  const [quitando, setQuitando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function hacer(accion: () => Promise<unknown>, mensaje: string) {
    setEnviando(true);
    setFalla(undefined);
    try {
      await accion();
      alTerminar(mensaje);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo === "nombre") setError(nueva.message);
      else setFalla(nueva);
      setEnviando(false);
    }
  }

  function guardar(evento: FormEvent) {
    evento.preventDefault();
    const datos = { nombre: nombre.trim(), direccion: direccion.trim() || null };
    setError(datos.nombre ? undefined : "Escriba el nombre de la sucursal.");
    if (!datos.nombre) return;
    void hacer(
      () => pedir(sucursal ? `/sucursales/${sucursal.id}` : "/sucursales", { metodo: sucursal ? "PUT" : "POST", datos }),
      sucursal ? `Se guardaron los cambios de ${datos.nombre}.` : `Se creó la sucursal ${datos.nombre}.`,
    );
  }

  const enUso = (sucursal?.personas ?? 0) > 0;
  return (
    <Dialogo titulo={sucursal?.nombre ?? "Crear sucursal"} alCerrar={alCerrar} bloqueado={enviando}>
      {falla && <AvisoDeError error={falla} />}
      {sucursal && quitando ? (
        <Confirmacion peligro accion="Quitar" enCurso="Quitando…" procesando={enviando} alCancelar={() => { setQuitando(false); setFalla(undefined); }}
          alConfirmar={() => hacer(() => pedir(`/sucursales/${sucursal.id}`, { metodo: "DELETE" }), `Se quitó la sucursal ${sucursal.nombre}.`)}>
          <p className="font-semibold">¿Quitar la sucursal {sucursal.nombre}?</p>
          <p>Ya no se podrá elegir para personas nuevas. Su historial se conserva en la auditoría.</p>
        </Confirmacion>
      ) : (
        <form noValidate onSubmit={guardar} className="grid gap-5">
          <Campo autoFocus etiqueta="Nombre" maxLength={120} autoComplete="off" value={nombre} onChange={(e) => setNombre(e.target.value)} error={error} />
          <Campo etiqueta="Dirección (opcional)" maxLength={250} autoComplete="off" value={direccion} onChange={(e) => setDireccion(e.target.value)} ayuda="El distrito se elegirá de una lista cuando exista el catálogo de ubicaciones." />
          <div className="flex flex-wrap items-center justify-between gap-3">
            {sucursal ? <Boton tono="linea" disabled={enUso} onClick={() => setQuitando(true)}>Quitar</Boton> : <span />}
            <Boton type="submit" cargando={enviando && "Guardando…"}>{sucursal ? "Guardar cambios" : "Crear sucursal"}</Boton>
          </div>
          {sucursal && enUso && (
            <p className="text-sm text-gris">
              No se puede quitar porque tiene {sucursal.personas === 1 ? "1 persona asignada" : `${sucursal.personas} personas asignadas`}. Cámbielas de sucursal primero en «Usuarios y roles».
            </p>
          )}
        </form>
      )}
    </Dialogo>
  );
}
