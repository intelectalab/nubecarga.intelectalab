"use client";

import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Campo, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";

type Evento = {
  id: string; fecha: string; usuario: string; rol: string | null; accion: string; critica: boolean; alerta: boolean;
  sobre: string; antes: string; despues: string; origen: string;
};

type Resumen = {
  eventos: number; personas: number; criticas: number; sin_permiso: number; desde: string | null;
  grupos: { codigo: string; nombre: string }[];
  usuarios: { id: string; nombre: string }[];
};

const SIN_FILTROS = { usuario: "", grupo: "", desde: "", hasta: "" };

const COLUMNAS: Columna<Evento>[] = [
  { clave: "fecha", titulo: "Fecha y hora", ordenable: true, celda: (e) => <time dateTime={e.fecha} className="tabular-nums">{fechaCompleta(e.fecha)}</time> },
  { clave: "usuario", titulo: "Usuario", ordenable: true, celda: (e) => <span className="font-semibold">{e.usuario}</span> },
  { clave: "rol", titulo: "Rol", celda: (e) => e.rol ?? "—" },
  { clave: "accion", titulo: "Acción", celda: (e) => (e.alerta || e.critica ? <Etiqueta tono={e.alerta ? "critico" : "alerta"} ajustar>{e.accion}</Etiqueta> : e.accion) },
  { clave: "sobre", titulo: "Sobre", celda: (e) => e.sobre },
  { clave: "antes", titulo: "Antes", celda: (e) => e.antes || "—" },
  { clave: "despues", titulo: "Después", celda: (e) => e.despues || "—" },
  { clave: "origen", titulo: "Origen", celda: (e) => <span className="tabular-nums">{e.origen}</span> },
];

export function PantallaAuditoria() {
  const { esAdministrador } = useSesion();
  if (!esAdministrador) return <Aviso tono="alerta" titulo="Solo un administrador puede ver la auditoría">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario } = useSesion();
  const [resumen, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const lista = useLista<Evento, typeof SIN_FILTROS>({
    ruta: "/auditoria",
    memoria: `nubecarga:auditoria:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "fecha", direccion: "desc" },
  });

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/auditoria/resumen")
      .then((r) => { if (vigente) setResumen(r); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const { desde, hasta } = lista.filtros;
  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Eventos hoy" valor={resumen?.eventos ?? "…"} detalle={resumen ? `${resumen.personas} ${resumen.personas === 1 ? "usuario" : "usuarios"}` : ""} />
        <Indicador titulo="Acciones críticas hoy" valor={resumen?.criticas ?? "…"} detalle="auditadas siempre" tono="alerta" />
        <Indicador titulo="Intentos sin permiso hoy" valor={resumen?.sin_permiso ?? "…"} detalle="rechazados" tono={resumen?.sin_permiso ? "critico" : "ok"} />
        <Indicador titulo="Registro completo" valor="Sin borrado" detalle={resumen?.desde ? `desde el ${fechaCompleta(resumen.desde).split(",")[0]}` : ""} />
      </dl>
      <Listado
        titulo="Registro de cambios"
        lista={lista}
        columnas={COLUMNAS}
        claveDe={(e) => e.id}
        cosa={["evento", "eventos"]}
        buscador="Buscar por persona o nombre"
        exportacion="/auditoria/exportacion"
        vacio="Ningún evento coincide con lo que busca. Pruebe con otras fechas o limpie los filtros."
        nota="Muestra quién cambió qué y cuándo, para resolver disputas y fiscalizaciones. Nadie puede modificar ni borrar este registro."
        filtros={<>
          <Selector etiqueta="Usuario" etiquetaOculta className="max-sm:w-full sm:max-w-56" value={lista.filtros.usuario} onChange={(e) => lista.filtrar({ usuario: e.target.value })}>
            <option value="">Todos los usuarios</option>
            {resumen?.usuarios.map((u) => <option key={u.id} value={u.id}>{u.nombre}</option>)}
          </Selector>
          <Selector etiqueta="Acción" etiquetaOculta className="max-sm:w-full" value={lista.filtros.grupo} onChange={(e) => lista.filtrar({ grupo: e.target.value })}>
            <option value="">Todas las acciones</option>
            {resumen?.grupos.map((g) => <option key={g.codigo} value={g.codigo}>{g.nombre}</option>)}
          </Selector>
          {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
          <Campo compacto etiqueta="Desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
          <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
        </>}
      />
    </div>
  );
}
