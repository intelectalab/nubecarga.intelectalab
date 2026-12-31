/** Error que devuelve la API, o SIN_CONEXION si no respondió. El mensaje ya viene listo para la persona. */
export class ErrorDeApi extends Error {
  constructor(readonly codigo: string, mensaje: string, readonly campo: string | null = null) {
    super(mensaje);
  }

  /** La primera frase dice qué pasó; el resto, qué hacer. */
  get partes(): { titulo: string; detalle: string } {
    const corte = this.message.indexOf(". ");
    return corte < 0
      ? { titulo: this.message, detalle: "" }
      : { titulo: this.message.slice(0, corte), detalle: this.message.slice(corte + 2) };
  }
}

const SIN_CONEXION = "No se pudo conectar con NubeCarga. Revise su internet y vuelva a intentar.";

/** `datos` va como JSON, o como FormData si lleva un archivo. */
type Opciones = { metodo?: "GET" | "POST" | "PUT" | "DELETE"; datos?: unknown; /** Si se repite el envío con la misma, la API no lo hace dos veces. */ clave?: string };

export type Meta = { pagina: number; paginas: number; por_pagina: number; total: number };


async function llamar(ruta: string, { metodo = "GET", datos, clave }: Opciones): Promise<Response> {
  const conArchivo = datos instanceof FormData;
  let respuesta: Response;
  try {
    respuesta = await fetch(`/api/v1${ruta}`, {
      method: metodo,
      headers: { Accept: "application/json", ...(conArchivo ? { "X-NubeCarga": "archivo" } : datos !== undefined && { "Content-Type": "application/json" }), ...(clave && { "Idempotency-Key": clave }) },
      body: datos === undefined || conArchivo ? datos : JSON.stringify(datos),
      cache: "no-store",
    });
  } catch {
    throw new ErrorDeApi("SIN_CONEXION", SIN_CONEXION);
  }

  if (respuesta.ok) return respuesta;
  const cuerpo = await respuesta.json().catch(() => null);
  if (cuerpo?.error) throw new ErrorDeApi(cuerpo.error.codigo, cuerpo.error.mensaje, cuerpo.error.campo);
  throw new ErrorDeApi("SIN_CONEXION", SIN_CONEXION);
}

async function enviarCompleto<T>(ruta: string, opciones: Opciones): Promise<{ data: T; meta: Meta }> {
  const cuerpo = await (await llamar(ruta, opciones)).json().catch(() => null);
  if (!cuerpo) throw new ErrorDeApi("SIN_CONEXION", SIN_CONEXION);
  return cuerpo;
}

async function enviar<T>(ruta: string, opciones: Opciones): Promise<T> {
  return (await enviarCompleto<T>(ruta, opciones)).data;
}

let renovacion: Promise<void> | undefined;

/** Varias peticiones a la vez comparten una sola renovación. */
function renovarSesion(): Promise<void> {
  renovacion ??= enviar<void>("/sesiones/renovacion", { metodo: "POST" })
    .catch((error) => {
      // Otra pestaña acaba de renovar: el navegador ya tiene la sesión nueva.
      if (!(error instanceof ErrorDeApi && error.codigo === "SESION_YA_RENOVADA")) throw error;
    })
    .finally(() => { renovacion = undefined; });
  return renovacion;
}

/** Para pantallas sin sesión, como el ingreso. */
export const pedirSinSesion = enviar;

export const SESION_TERMINADA = "nubecarga:sesion-terminada";

/** Si venció el acceso corto, renueva la sesión y repite una vez. Si ya no hay sesión, avisa al marco para volver al ingreso. */
async function conSesion<R>(ruta: string, accion: () => Promise<R>): Promise<R> {
  try {
    try {
      return await accion();
    } catch (error) {
      // La del superadmin es otra y no se renueva: al vencer, se ingresa de nuevo.
      if (!(error instanceof ErrorDeApi && error.codigo === "SESION_REQUERIDA") || ruta.startsWith("/superadmin/")) throw error;
      await renovarSesion();
      return await accion();
    }
  } catch (error) {
    if (error instanceof ErrorDeApi && error.codigo === "SESION_REQUERIDA") window.dispatchEvent(new Event(SESION_TERMINADA));
    throw error;
  }
}

/** Para pantallas con sesión. */
export function pedir<T>(ruta: string, opciones: Opciones = {}): Promise<T> {
  return conSesion(ruta, () => enviar<T>(ruta, opciones));
}

/** Una página de una lista, con su total. */
export function pedirLista<T>(ruta: string): Promise<{ data: T[]; meta: Meta }> {
  return conSesion(ruta, () => enviarCompleto<T[]>(ruta, {}));
}

/** Guarda en el equipo un archivo generado por la API. */
export async function descargar(ruta: string, opciones: Opciones = {}): Promise<void> {
  const respuesta = await conSesion(ruta, () => llamar(ruta, opciones));
  const nombre = /filename="?([^";]+)/.exec(respuesta.headers.get("Content-Disposition") ?? "")?.[1] ?? "nubecarga.xlsx";
  const direccion = URL.createObjectURL(await respuesta.blob());
  const enlace = Object.assign(document.createElement("a"), { href: direccion, download: nombre });
  enlace.click();
  setTimeout(() => URL.revokeObjectURL(direccion), 1000);
}

export function comoErrorDeApi(error: unknown): ErrorDeApi {
  return error instanceof ErrorDeApi ? error : new ErrorDeApi("ERROR_INTERNO", "Ocurrió un error en la pantalla. Recárguela y vuelva a intentar.");
}
