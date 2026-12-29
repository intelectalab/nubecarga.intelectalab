import "server-only";

export type Estado = { api: boolean; base_de_datos: boolean; redis: boolean; almacenamiento: boolean };

/** Pregunta a la API qué servicios responden. Si la API no contesta, ninguno se da por bueno. */
export async function leerEstado(): Promise<Estado> {
  try {
    const respuesta = await fetch(`${process.env.API_URL ?? "http://127.0.0.1:8030"}/api/v1/estado`, {
      cache: "no-store",
      signal: AbortSignal.timeout(8000),
    });
    if (!respuesta.ok) throw new Error(`La API respondió ${respuesta.status}`);
    const { data } = (await respuesta.json()) as { data: Omit<Estado, "api"> };
    return { api: true, ...data };
  } catch (error) {
    console.error("No se pudo leer el estado de la API", error);
    return { api: false, base_de_datos: false, redis: false, almacenamiento: false };
  }
}
