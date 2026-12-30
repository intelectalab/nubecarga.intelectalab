"use client";

import { useState } from "react";
import { Boton, Campo, CampoDeArchivo, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import type { ArticuloCompleto } from "./tipos";

export function ImagenDeArticulo({ articulo, alTerminar }: { articulo: ArticuloCompleto; alTerminar: () => void }) {
  const [archivo, setArchivo] = useState<File>();
  const [texto, setTexto] = useState("");
  const [errores, setErrores] = useState<{ imagen?: string; imagen_texto?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [ocupado, setOcupado] = useState<"subir" | "quitar">();

  async function hacer(que: "subir" | "quitar") {
    setFalla(undefined);
    const faltan = que === "subir" ? { imagen: archivo ? undefined : "Elija una imagen.", imagen_texto: texto.trim() ? undefined : "Describa la imagen en pocas palabras." } : {};
    setErrores(faltan);
    if (Object.values(faltan).some(Boolean)) return;
    setOcupado(que);
    try {
      const datos = new FormData();
      if (archivo) datos.set("imagen", archivo);
      datos.set("imagen_texto", texto.trim());
      await pedir(`/superadmin/blog/${articulo.id}/imagen`, que === "subir" ? { metodo: "POST", datos } : { metodo: "DELETE" });
      avisar(que === "subir" ? "Se guardó la imagen." : "Se quitó la imagen.");
      setArchivo(undefined);
      setTexto("");
      alTerminar();
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.campo === "imagen" || error.campo === "imagen_texto") setErrores({ [error.campo]: error.message });
      else setFalla(error);
    }
    setOcupado(undefined);
  }

  return (
    <Tarjeta className="grid gap-4 p-5">
      <h3 className="font-bold text-azul">Imagen (opcional)</h3>
      {falla && <AvisoDeError error={falla} />}
      {articulo.imagen && <p>Tiene una imagen: «{articulo.imagen_texto}».</p>}
      <CampoDeArchivo etiqueta={articulo.imagen ? "Cambiar por otra" : "Imagen de portada"} acepta="image/jpeg,image/png" archivo={archivo} alCambiar={setArchivo} error={errores.imagen} disabled={Boolean(ocupado)} ayuda="JPG o PNG de hasta 8 MB. Se recorta al centro, en horizontal. Use solo fotos suyas o con permiso." />
      {archivo && <Campo etiqueta="Qué se ve en la imagen" maxLength={200} value={texto} onChange={(e) => setTexto(e.target.value)} error={errores.imagen_texto} ayuda="Lo escucha quien no puede verla. Por ejemplo: tracto cargado en la Carretera Central." />}
      <div className="flex flex-wrap gap-3">
        <Boton tamano="chico" onClick={() => hacer("subir")} disabled={!archivo || Boolean(ocupado)} cargando={ocupado === "subir" && "Subiendo…"}>Guardar imagen</Boton>
        {articulo.imagen && <Boton tono="linea" tamano="chico" onClick={() => hacer("quitar")} disabled={Boolean(ocupado)} cargando={ocupado === "quitar" && "Quitando…"}>Quitar imagen</Boton>}
      </div>
    </Tarjeta>
  );
}
