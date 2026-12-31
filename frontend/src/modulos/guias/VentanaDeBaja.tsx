"use client";

import { AreaDeTexto, Campo, Selector, SelectorDeDistrito } from "@/components/ui";
import { ahora } from "../viajes/seguimiento/VentanasDelViaje";
import { useVentana, Ventana, type DeVentana } from "../viajes/seguimiento/Ventana";
import { MOTIVO } from "../viajes/tipos";
import type { Destino, Guia } from "./tipos";

/** La baja se hace en SUNAT con Clave SOL; aquí se anota. En camino, además, se indica quién recibe ahora. */
export function VentanaDeBaja({ g, causa, destino, esPropia, alCerrar, alTerminar }: DeVentana & { g: Guia; /** Es la del remitente: al cambiar quién recibe, cambia también el motivo del traslado. */ esPropia: boolean; causa: "ANTES_DE_SALIR" | "CAMBIO_DESTINATARIO"; destino: Destino }) {
  const f = useVentana(() => ({
    motivo: "", fecha: ahora(), motivo_traslado: destino.motivo_traslado === MOTIVO.venta ? MOTIVO.venta as string : "", motivo_detalle: "", destinatario: destino.destinatario === "OTRO" ? "" : "OTRO", destinatario_tipo_documento: "RUC", destinatario_numero_documento: "", destinatario_nombre: "",
    destino_ubigeo: destino.destino_ubigeo, destino_direccion: destino.destino_direccion ?? "",
  }));
  const { datos } = f;
  const enCamino = causa === "CAMBIO_DESTINATARIO";
  const otro = enCamino && datos.destinatario === "OTRO";
  const largo = datos.destinatario_tipo_documento === "RUC" ? 11 : 8;

  const enviar = () => f.enviar({
    ruta: `/guias/${g.id}/anulacion`,
    faltan: {
      motivo: !datos.motivo.trim() && "Escriba por qué se da de baja.", fecha: !datos.fecha && "Elija el día y la hora de la baja.",
      motivo_traslado: enCamino && esPropia && !datos.motivo_traslado && "Elija por qué se traslada ahora.", motivo_detalle: enCamino && esPropia && datos.motivo_traslado === MOTIVO.otros && !datos.motivo_detalle.trim() && "Escriba cuál es el motivo.",
      destinatario: enCamino && !datos.destinatario && "Elija quién la recibe ahora.",
      destinatario_numero_documento: otro && !new RegExp(`^\\d{${largo}}$`).test(datos.destinatario_numero_documento.trim()) && `Escriba los ${largo} números.`,
      destinatario_nombre: otro && !datos.destinatario_nombre.trim() && "Escriba el nombre o la razón social.",
      destino_ubigeo: enCamino && datos.destino_ubigeo.length !== 6 && "Elija el distrito.", destino_direccion: enCamino && !datos.destino_direccion.trim() && "Escriba la dirección donde se entrega.",
    },
    envio: {
      motivo: datos.motivo.trim(), fecha: datos.fecha,
      ...(enCamino && {
        destinatario: datos.destinatario, destino_ubigeo: datos.destino_ubigeo, destino_direccion: datos.destino_direccion.trim(),
        ...(esPropia && { motivo_traslado: datos.motivo_traslado, motivo_detalle: datos.motivo_traslado === MOTIVO.otros ? datos.motivo_detalle.trim() : null }),
        ...(otro && { destinatario_tipo_documento: datos.destinatario_tipo_documento, destinatario_numero_documento: datos.destinatario_numero_documento.trim(), destinatario_nombre: datos.destinatario_nombre.trim() }),
      }),
    },
    alTerminar: () => alTerminar("Se anuló la guía."),
  });

  return (
    <Ventana peligro titulo="Anular guía" accion="Anular guía" enCurso="Guardando…" alEnviar={enviar} alCerrar={alCerrar} falla={f.falla} enviando={f.enviando}>
      {g.prueba
        ? <p>La guía {g.numero ?? "en espera"} es de prueba: no hay nada que hacer en SUNAT.</p>
        : <p>Primero dé de baja la guía <strong className="tabular-nums">{g.numero}</strong> en SUNAT con su Clave SOL. NubeCarga no la da de baja por usted: aquí solo queda anotado.</p>}
      <p>{enCamino ? "Como la carga ya va en camino, solo procede si cambia quién la recibe. Después tendrá que emitir otra guía para seguir." : "La orden se podrá cambiar o anular, y necesitará otra guía para salir."} No se puede deshacer.</p>
      {enCamino && esPropia && <>
        <Selector etiqueta="Por qué se traslada ahora" {...f.campo("motivo_traslado")} onChange={(e) => f.cambiar({ motivo_traslado: e.target.value, ...(e.target.value === MOTIVO.venta && { destinatario: "OTRO" }) })}>
          <option value="">Elija el motivo</option>
          <option value={MOTIVO.venta}>Venta</option>
          <option value={MOTIVO.otros}>Otros</option>
        </Selector>
        {datos.motivo_traslado === MOTIVO.otros && <Campo etiqueta="Cuál es el motivo" maxLength={100} autoComplete="off" {...f.campo("motivo_detalle")} />}
      </>}
      {enCamino && <>
        <Selector etiqueta="Quién la recibe ahora" {...f.campo("destinatario")}>
          <option value="">Elija una opción</option>
          {!esPropia && destino.destinatario !== "CLIENTE" && <option value="CLIENTE">El cliente</option>}
          {esPropia && destino.destinatario !== "EMPRESA" && datos.motivo_traslado !== MOTIVO.venta && <option value="EMPRESA">Su empresa</option>}
          <option value="OTRO">Otra empresa o persona</option>
        </Selector>
        {otro && <>
          <div className="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-3">
            <Selector etiqueta="Documento" {...f.campo("destinatario_tipo_documento")}>
              <option value="RUC">RUC</option>
              <option value="DNI">DNI</option>
            </Selector>
            <Campo etiqueta="Número" inputMode="numeric" maxLength={11} autoComplete="off" {...f.campo("destinatario_numero_documento")} />
          </div>
          <Campo etiqueta="Nombre o razón social" maxLength={200} autoComplete="off" {...f.campo("destinatario_nombre")} />
        </>}
        <SelectorDeDistrito valor={datos.destino_ubigeo} alCambiar={(destino_ubigeo) => f.cambiar({ destino_ubigeo })} error={f.errores.destino_ubigeo} />
        <Campo etiqueta="Dirección donde se entrega" maxLength={250} autoComplete="off" {...f.campo("destino_direccion")} ayuda="Corríjala si también cambia." />
      </>}
      {g.estado === "ACEPTADA" && <Campo type="datetime-local" etiqueta={g.prueba ? "Cuándo se da de baja" : "Cuándo la dio de baja en SUNAT"} {...f.campo("fecha")} />}
      <AreaDeTexto etiqueta="Motivo de la baja" rows={2} maxLength={300} {...f.campo("motivo")} />
    </Ventana>
  );
}
