"use client";

import { useEffect, useState } from "react";
import { Boton, Confirmacion, Dialogo, Etiqueta, Tabla, Tarjeta, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "../AvisoDeError";
import type { Alcance, FilaDeMatriz, Matriz } from "./tipos";

type Cambio = { permiso: FilaDeMatriz; rol: { codigo: string; nombre: string }; permitido: boolean };

const TEXTOS: Record<Exclude<Alcance, "CONFIGURABLE" | "NO">, { texto: string; clase: string }> = {
  SI: { texto: "Sí", clase: "font-semibold text-ok" },
  PROPIO: { texto: "Solo suyas", clase: "text-alerta" },
  POR_VALIDAR: { texto: "Por validar", clase: "text-alerta" },
};

export function MatrizDePermisos({ alCambiar }: { alCambiar: () => void }) {
  const [matriz, setMatriz] = useState<Matriz>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [cambio, setCambio] = useState<Cambio>();
  const [fallaCambio, setFallaCambio] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedir<Matriz>("/permisos")
      .then((m) => { if (vigente) { setMatriz(m); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  function cerrar() {
    setCambio(undefined);
    setFallaCambio(undefined);
  }

  async function guardar({ permiso, rol, permitido }: Cambio) {
    setProcesando(true);
    setFallaCambio(undefined);
    try {
      await pedir(`/permisos/${rol.codigo}/${permiso.codigo}`, { metodo: "PUT", datos: { permitido } });
      cerrar();
      setVuelta((v) => v + 1);
      alCambiar();
    } catch (causa) {
      setFallaCambio(comoErrorDeApi(causa));
    } finally {
      setProcesando(false);
    }
  }

  const columnas: Columna<FilaDeMatriz>[] = [
    { clave: "accion", titulo: "Acción", celda: (p) => <>{p.nombre}{p.critico && <span className="text-alerta"> (delicado)</span>}</> },
    ...(matriz?.roles ?? []).map((rol): Columna<FilaDeMatriz> => ({
      clave: rol.codigo,
      titulo: rol.nombre,
      celda: (p) => {
        const celda = p.roles.find((r) => r.rol === rol.codigo);
        if (celda?.alcance === "CONFIGURABLE") {
          return (
            <Boton tono="linea" tamano="chico" className="whitespace-nowrap" disabled={!p.puede_darlo} aria-label={`${p.nombre}, ${rol.nombre}: ${celda.permitido ? "sí" : "no"}. Cambiar`} onClick={() => setCambio({ permiso: p, rol, permitido: !celda.permitido })}>
              {celda.permitido ? "Sí" : "No"}, cambiar
            </Boton>
          );
        }
        if (!celda || celda.alcance === "NO") return <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">No</span></span>;
        return <span className={TEXTOS[celda.alcance].clase}>{TEXTOS[celda.alcance].texto}</span>;
      },
    })),
  ];

  return (
    <Tarjeta>
      <div className="flex items-center justify-between gap-3 border-b border-linea px-4 py-3">
        <h2 className="font-bold">Matriz de permisos</h2>
        {matriz && <Etiqueta tono="info">{matriz.roles.length} roles</Etiqueta>}
      </div>
      {falla ? (
        <div className="p-4">
          <AvisoDeError error={falla} />
          <Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton>
        </div>
      ) : (
        <Tabla descripcion="Matriz de permisos por rol" columnas={columnas} filas={matriz?.permisos} claveDe={(p) => p.codigo} apilar={false} />
      )}
      <p className="border-t border-linea px-4 py-3 text-sm text-gris">
        Las acciones delicadas quedan siempre en la auditoría. Si una persona necesita algo distinto a su rol, agréguele una excepción desde la lista.
      </p>

      {cambio && (
        <Dialogo titulo="Cambiar permiso" alCerrar={cerrar} bloqueado={procesando}>
          {fallaCambio && <AvisoDeError error={fallaCambio} />}
          <Confirmacion accion={cambio.permitido ? "Permitir" : "Quitar"} enCurso="Guardando…" procesando={procesando} alCancelar={cerrar} alConfirmar={() => guardar(cambio)}>
            <p className="font-semibold">¿{cambio.permitido ? "Permitir" : "Quitar"} «{cambio.permiso.nombre}» a {cambio.rol.nombre}?</p>
            <p>El cambio vale al instante para todas las personas con ese rol, salvo las que tengan una excepción. Avisaremos por correo a los demás administradores.</p>
          </Confirmacion>
        </Dialogo>
      )}
    </Tarjeta>
  );
}
