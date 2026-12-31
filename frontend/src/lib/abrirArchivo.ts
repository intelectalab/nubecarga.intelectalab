import { pedir } from "./api";

/** Pide el enlace firmado de un archivo privado y lo abre en otra pestaña. */
export async function abrirArchivo(ruta: string): Promise<void> {
  // La pestaña se abre con el clic: si se espera a la API, el navegador la bloquea.
  const pestana = window.open("", "_blank");
  if (pestana) pestana.opener = null;
  try {
    const { url } = await pedir<{ url: string }>(ruta);
    if (pestana) pestana.location.replace(url);
    else window.location.assign(url);
  } catch (causa) {
    pestana?.close();
    throw causa;
  }
}
