"use client";

import { useState } from "react";
import { AreaDeTexto, Campo, CampoDeArchivo, Selector } from "@/components/ui";
import { aCentimos } from "@/lib/dinero";
import type { FichaViaje } from "../tipos";
import { RESPONSABLES, TIPOS_DE_EVIDENCIA, TIPOS_DE_INCIDENCIA, type Incidencia } from "./tipos";
import { useVentana, Ventana, type DeVentana } from "./Ventana";
import { ahora } from "./VentanasDelViaje";

const MAXIMO_MB = 10;

export function VentanaDeIncidencia({ v, alCerrar, alTerminar }: DeVentana & { v: FichaViaje }) {
  const descargado = v.estado === "DESCARGADO";
  const f = useVentana(() => ({ tipo: "", fecha: ahora(), ubicacion: "", descripcion: "", situacion: "", retomo: "" }));
  const { datos } = f;
  return (
    <Ventana titulo="Registrar incidencia" accion="Registrar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({
        ruta: `/viajes/${v.id}/incidencias`,
        faltan: {
          tipo: !datos.tipo && "Elija qué pasó.", fecha: !datos.fecha && "Elija el día y la hora en que ocurrió.", descripcion: !datos.descripcion.trim() && "Cuente qué pasó.",
          situacion: !datos.situacion && "Elija cómo está la unidad.", retomo: datos.situacion === "RETOMO" && !datos.retomo && "Elija cuándo retomó el viaje.",
        },
        envio: { tipo: datos.tipo, fecha: datos.fecha, ubicacion: datos.ubicacion.trim() || null, descripcion: datos.descripcion.trim(), detuvo: datos.situacion !== "SIGUIO", retomo: datos.situacion === "RETOMO" ? datos.retomo : null },
        alTerminar: () => alTerminar("Se registró la incidencia."),
      })}>
      <Selector etiqueta="Qué pasó" {...f.campo("tipo")}>
        <option value="">Elija una opción</option>
        {TIPOS_DE_INCIDENCIA.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
      </Selector>
      <Campo type="datetime-local" etiqueta="Cuándo ocurrió" {...f.campo("fecha")} />
      <Campo etiqueta="Lugar (opcional)" placeholder="Km 145 de la Panamericana Sur" maxLength={200} autoComplete="off" {...f.campo("ubicacion")} />
      <AreaDeTexto etiqueta="Detalle" rows={3} maxLength={1000} {...f.campo("descripcion")} />
      <Selector etiqueta="Cómo está la unidad" {...f.campo("situacion")}>
        <option value="">Elija una opción</option>
        {!descargado && <option value="DETENIDA">Sigue detenida</option>}
        <option value="RETOMO">Se detuvo y ya retomó el viaje</option>
        <option value="SIGUIO">No se detuvo</option>
      </Selector>
      {datos.situacion === "RETOMO" && <Campo type="datetime-local" etiqueta="Cuándo retomó el viaje" {...f.campo("retomo")} />}
      <p className="text-sm text-gris">{["ACCIDENTE", "ROBO"].includes(datos.tipo) ? "Después de registrarla, suba al menos una foto: sin ella no se podrá cerrar. Si hay denuncia policial, súbala también." : "Después de registrarla puede subir fotos o documentos."}</p>
    </Ventana>
  );
}

export function VentanaDeRetorno({ i, alCerrar, alTerminar }: DeVentana & { i: Incidencia }) {
  const f = useVentana(() => ({ fecha: ahora() }));
  return (
    <Ventana titulo="Retomó el viaje" accion="Registrar" enCurso="Guardando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: `/incidencias/${i.id}/retorno`, envio: f.datos, faltan: { fecha: !f.datos.fecha && "Elija el día y la hora." }, alTerminar: () => alTerminar("Se registró que la unidad retomó el viaje.") })}>
      <p>{i.nombre}, {i.numero}. Con esta hora se calcula cuánto estuvo detenida la unidad.</p>
      <Campo autoFocus type="datetime-local" etiqueta="Cuándo volvió a moverse" {...f.campo("fecha")} />
    </Ventana>
  );
}

export function VentanaDeCierre({ i, alCerrar, alTerminar }: DeVentana & { i: Incidencia }) {
  const f = useVentana(() => ({ responsable: "", costo: "" }));
  const costo = aCentimos(f.datos.costo);
  return (
    <Ventana titulo={`Cerrar ${i.numero}`} accion="Cerrar incidencia" enCurso="Cerrando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({
        ruta: `/incidencias/${i.id}/cierre`, envio: { responsable: f.datos.responsable, costo_centimos: costo }, propios: { costo_centimos: "costo" },
        faltan: { responsable: !f.datos.responsable && "Elija por causa de quién ocurrió.", costo: costo === null && "Escriba el costo en soles, por ejemplo 1,840. Si no hubo, escriba 0." },
        alTerminar: () => alTerminar(`Se cerró la incidencia ${i.numero}.`),
      })}>
      <p>{i.nombre}: {i.descripcion}</p>
      <Selector etiqueta="Por causa de quién" {...f.campo("responsable")} ayuda={RESPONSABLES.find(([valor]) => valor === f.datos.responsable)?.[2]}>
        <option value="">Elija una opción</option>
        {RESPONSABLES.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
      </Selector>
      <Campo etiqueta="Cuánto costó" inputMode="decimal" placeholder="S/ 0.00" autoComplete="off" {...f.campo("costo")} />
      <p className="text-sm text-gris">Una incidencia cerrada ya no se puede cambiar.</p>
    </Ventana>
  );
}

export function VentanaDeAnularIncidencia({ i, alCerrar, alTerminar }: DeVentana & { i: Incidencia }) {
  const f = useVentana(() => ({ motivo: "" }));
  return (
    <Ventana peligro titulo={`Anular ${i.numero}`} accion="Anular incidencia" enCurso="Anulando…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}
      alEnviar={() => f.enviar({ ruta: `/incidencias/${i.id}/anulacion`, envio: { motivo: f.datos.motivo.trim() }, faltan: { motivo: !f.datos.motivo.trim() && "Escriba por qué se anula." }, alTerminar: () => alTerminar(`Se anuló la incidencia ${i.numero}.`) })}>
      <p>Úselo solo si se registró por error. Seguirá en la ficha como anulada y no se puede deshacer.{i.detenida && " El viaje dejará de figurar detenido por ella."}</p>
      <AreaDeTexto autoFocus etiqueta="Motivo" rows={2} maxLength={300} {...f.campo("motivo")} />
    </Ventana>
  );
}

export function VentanaDeEvidencia({ i, alCerrar, alTerminar }: DeVentana & { i: Incidencia }) {
  const f = useVentana(() => ({ tipo: "FOTO" }));
  const [archivo, setArchivo] = useState<File>();
  const esFoto = f.datos.tipo === "FOTO";

  function enviar() {
    const envio = new FormData();
    envio.set("tipo", f.datos.tipo);
    if (archivo) envio.set("archivo", archivo);
    f.enviar({
      ruta: `/incidencias/${i.id}/evidencias`, envio, propios: { archivo: "archivo" },
      faltan: { archivo: !archivo ? "Elija el archivo." : archivo.size > MAXIMO_MB * 1024 * 1024 && `El archivo pesa ${(archivo.size / 1024 / 1024).toFixed(1)} MB y el máximo es ${MAXIMO_MB} MB.` },
      alTerminar: () => alTerminar(`Se subió el archivo a ${i.numero}.`),
    });
  }

  return (
    <Ventana titulo={`Subir archivo a ${i.numero}`} accion="Subir" enCurso="Subiendo…" alCerrar={alCerrar} falla={f.falla} enviando={f.enviando} alEnviar={enviar}>
      <Selector etiqueta="Qué es" {...f.campo("tipo")}>
        {TIPOS_DE_EVIDENCIA.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
      </Selector>
      <CampoDeArchivo etiqueta="Archivo" acepta={esFoto ? ".jpg,.jpeg,.png,image/jpeg,image/png" : ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"} archivo={archivo} error={f.errores.archivo} disabled={f.enviando}
        ayuda={`${esFoto ? "JPG o PNG" : "PDF, JPG o PNG"} de hasta ${MAXIMO_MB} MB.`} alCambiar={(nuevo) => { setArchivo(nuevo); f.setErrores({}); }} />
      <p className="text-sm text-gris">Una vez subido no se puede quitar: sirve de sustento.</p>
    </Ventana>
  );
}
