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

type Opciones = { metodo?: "GET" | "POST" | "DELETE"; datos?: unknown };

async function enviar<T>(ruta: string, { metodo = "GET", datos }: Opciones): Promise<T> {
  let respuesta: Response;
  try {
    respuesta = await fetch(`/api/v1${ruta}`, {
      method: metodo,
      headers: { Accept: "application/json", ...(datos !== undefined && { "Content-Type": "application/json" }) },
      body: datos === undefined ? undefined : JSON.stringify(datos),
      cache: "no-store",
    });
  } catch {
    throw new ErrorDeApi("SIN_CONEXION", SIN_CONEXION);
  }

  const cuerpo = await respuesta.json().catch(() => null);
  if (respuesta.ok && cuerpo) return cuerpo.data as T;
  if (cuerpo?.error) throw new ErrorDeApi(cuerpo.error.codigo, cuerpo.error.mensaje, cuerpo.error.campo);
  throw new ErrorDeApi("SIN_CONEXION", SIN_CONEXION);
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

/** Para pantallas con sesión: si venció el acceso corto, la renueva y repite la petición una vez. */
export async function pedir<T>(ruta: string, opciones: Opciones = {}): Promise<T> {
  try {
    return await enviar<T>(ruta, opciones);
  } catch (error) {
    if (!(error instanceof ErrorDeApi && error.codigo === "SESION_REQUERIDA")) throw error;
    await renovarSesion();
    return enviar<T>(ruta, opciones);
  }
}

export function comoErrorDeApi(error: unknown): ErrorDeApi {
  return error instanceof ErrorDeApi ? error : new ErrorDeApi("ERROR_INTERNO", "Ocurrió un error en la pantalla. Recárguela y vuelva a intentar.");
}
