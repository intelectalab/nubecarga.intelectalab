import { aCantidad } from "../tarifario/Resultado";
import type { CargaGuardada, Opciones } from "./tipos";

/** Lo que se escribe de la carga, igual en la solicitud y en la orden. */
export type DatosDeCarga = {
  cliente_id: string; ruta_id: string; sucursal_id: string; tipo_carga: string; medida: string; cantidad: string; peso: string; descripcion_carga: string;
  origen_ubigeo: string; origen_direccion: string; destino_ubigeo: string; destino_direccion: string;
};
export type ErroresDeCarga = Partial<Record<keyof DatosDeCarga, string>>;

/** Nombre del dato en la API, cuando no es el mismo del formulario. */
export const CAMPOS_DE_CARGA: Record<string, keyof DatosDeCarga> = { cantidad_declarada: "cantidad", unidad_medida: "medida", peso_canonico_kg: "peso" };

/** El cliente y la ruta de lo guardado siguen eligiéndose aunque después se hayan desactivado. */
export function conLoGuardado(opciones: Opciones, g?: CargaGuardada & { cliente: string; ruta: string; km?: number }): Opciones {
  if (!g) return opciones;
  return {
    ...opciones,
    clientes: g.cliente_id === null || opciones.clientes.some((c) => c.id === g.cliente_id) ? opciones.clientes : [...opciones.clientes, { id: g.cliente_id, razon_social: g.cliente }],
    rutas: opciones.rutas.some((r) => r.id === g.ruta_id) ? opciones.rutas
      : [...opciones.rutas, { id: g.ruta_id, nombre: g.ruta, km_reales: g.km ?? 0, origen_ubigeo: g.origen_ubigeo, destino_ubigeo: g.destino_ubigeo, origen: g.origen_distrito, destino: g.destino_distrito }],
  };
}

export function cargaInicial(opciones: Opciones, g?: CargaGuardada): DatosDeCarga {
  const esPeso = opciones.medidas.find((m) => m.codigo === g?.unidad_medida)?.es_peso;
  return {
    cliente_id: g?.cliente_id ?? "", ruta_id: g?.ruta_id ?? "",
    sucursal_id: g?.sucursal_id ?? (opciones.sucursal_obligatoria && opciones.sucursales.length === 1 ? opciones.sucursales[0].id : ""),
    tipo_carga: g?.tipo_carga ?? "GENERAL", medida: g?.unidad_medida ?? "TM", cantidad: g?.cantidad_declarada ? String(g.cantidad_declarada) : "",
    peso: g?.peso_canonico_kg && !esPeso ? String(g.peso_canonico_kg / 1000) : "", descripcion_carga: g?.descripcion_carga ?? "",
    origen_ubigeo: g?.origen_ubigeo ?? "", origen_direccion: g?.origen_direccion ?? "", destino_ubigeo: g?.destino_ubigeo ?? "", destino_direccion: g?.destino_direccion ?? "",
  };
}

const conDecimales = (medida: string) => medida === "TM" || medida === "M3";
export const esDePeso = (opciones: Opciones, medida: string) => Boolean(opciones.medidas.find((m) => m.codigo === medida)?.es_peso);

/** Lo escrito que no es un número válido. */
export function malEscritos(d: DatosDeCarga, opciones: Opciones): ErroresDeCarga {
  const cantidad = d.cantidad.trim() ? aCantidad(d.cantidad, conDecimales(d.medida) ? "TONELADA" : undefined) : undefined;
  const peso = d.peso.trim() && !esDePeso(opciones, d.medida) ? aCantidad(d.peso, "TONELADA") : undefined;
  const pasa = d.medida === "TM" && (cantidad ?? 0) > 100_000;
  return {
    cantidad: cantidad === null || pasa ? (d.medida === "TM" ? "Escriba las toneladas, por ejemplo 28 o 28.5. El máximo es 100." : conDecimales(d.medida) ? "Escriba un número, por ejemplo 12.5." : "Escriba un número entero.") : undefined,
    peso: peso === null || (peso ?? 0) > 100_000 ? "Escriba las toneladas, por ejemplo 18 o 18.5. El máximo es 100." : undefined,
  };
}

/** Lo que falta para guardar aunque sea un borrador. */
export function faltaDeCarga(d: DatosDeCarga, opciones: Opciones, esPropia = false): ErroresDeCarga {
  return {
    ...malEscritos(d, opciones),
    ...(!d.cliente_id && !esPropia && { cliente_id: "Elija el cliente." }),
    ...(!d.ruta_id && { ruta_id: "Elija la ruta." }),
    ...(d.ruta_id && d.origen_ubigeo.length !== 6 && { origen_ubigeo: "Elija el distrito donde se recoge." }),
    ...(d.ruta_id && d.destino_ubigeo.length !== 6 && { destino_ubigeo: "Elija el distrito donde se entrega." }),
    ...(opciones.sucursal_obligatoria && !d.sucursal_id && { sucursal_id: "Elija la sucursal." }),
  };
}

/** Como lo espera la API. La cantidad va como texto: así no pierde decimales. */
export function envioDeCarga(d: DatosDeCarga, opciones: Opciones) {
  const cantidad = d.cantidad.replace(/[\s,]/g, "");
  return {
    cliente_id: d.cliente_id, ruta_id: d.ruta_id, sucursal_id: d.sucursal_id || null, tipo_carga: d.tipo_carga, descripcion_carga: d.descripcion_carga.trim() || null,
    cantidad_declarada: cantidad || null, unidad_medida: cantidad ? d.medida : null,
    peso_canonico_kg: d.peso.trim() && !esDePeso(opciones, d.medida) ? aCantidad(d.peso, "TONELADA") : null,
    origen_ubigeo: d.origen_ubigeo, origen_direccion: d.origen_direccion.trim() || null, destino_ubigeo: d.destino_ubigeo, destino_direccion: d.destino_direccion.trim() || null,
  };
}
