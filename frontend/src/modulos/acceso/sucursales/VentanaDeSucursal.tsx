"use client";

import { useState, type FormEvent } from "react";
import { Boton, Campo, Confirmacion, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "../AvisoDeError";

export type Sucursal = { id: string; nombre: string; direccion: string | null; /** Del establecimiento, en la ficha RUC. */ codigo_sunat: string | null; personas: number };

export function VentanaDeSucursal({ sucursal, alCerrar, alTerminar }: { sucursal?: Sucursal; alCerrar: () => void; alTerminar: (mensaje: string) => void }) {
  const [nombre, setNombre] = useState(sucursal?.nombre ?? "");
  const [direccion, setDireccion] = useState(sucursal?.direccion ?? "");
  const [codigo, setCodigo] = useState(sucursal?.codigo_sunat ?? "");
  const [quitando, setQuitando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState<{ nombre?: string; codigo_sunat?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function hacer(accion: () => Promise<unknown>, mensaje: string) {
    setEnviando(true);
    setFalla(undefined);
    try {
      await accion();
      alTerminar(mensaje);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo === "nombre" || nueva.campo === "codigo_sunat") setError({ [nueva.campo]: nueva.message });
      else setFalla(nueva);
      setEnviando(false);
    }
  }

  function guardar(evento: FormEvent) {
    evento.preventDefault();
    const datos = { nombre: nombre.trim(), direccion: direccion.trim() || null, codigo_sunat: codigo.trim() || null };
    const mal = { nombre: datos.nombre ? undefined : "Escriba el nombre de la sucursal.", codigo_sunat: !datos.codigo_sunat || /^\d{4}$/.test(datos.codigo_sunat) ? undefined : "Escriba los 4 números del código, por ejemplo 0001." };
    setError(mal);
    if (mal.nombre || mal.codigo_sunat) return;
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
          <Campo autoFocus etiqueta="Nombre" maxLength={120} autoComplete="off" value={nombre} onChange={(e) => setNombre(e.target.value)} error={error.nombre} />
          <Campo etiqueta="Dirección (opcional)" maxLength={250} autoComplete="off" value={direccion} onChange={(e) => setDireccion(e.target.value)} ayuda="El distrito se elegirá de una lista cuando exista el catálogo de ubicaciones." />
          <Campo etiqueta="Código de SUNAT (opcional)" inputMode="numeric" maxLength={4} autoComplete="off" placeholder="0001" value={codigo} onChange={(e) => setCodigo(e.target.value)} error={error.codigo_sunat} ayuda="El del establecimiento en su ficha RUC; 0000 es el domicilio fiscal. Hace falta para trasladar carga propia entre locales." />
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
