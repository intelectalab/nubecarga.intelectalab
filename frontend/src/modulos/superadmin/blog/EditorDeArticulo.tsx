"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { AreaDeTexto, Boton, Campo, Confirmacion, Dialogo, EnlaceBoton, Etiqueta, Selector, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { useAvisoAlSalir } from "@/lib/useAvisoAlSalir";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { TextoPublicado } from "@/modulos/sitio/TextoPublicado";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { Historial } from "../Historial";
import { useDatos } from "../useDatos";
import { ImagenDeArticulo } from "./ImagenDeArticulo";
import { TEMAS, TONO_DE_ESTADO, type ArticuloCompleto } from "./tipos";

type Accion = "guardar" | "publicar" | "retirar" | "archivar" | "restaurar";

export function EditorDeArticulo({ id }: { id: string }) {
  const { datos, falla, recargar } = useDatos<ArticuloCompleto>(`/superadmin/blog/${id}`);
  if (!datos || falla?.codigo === "NO_ENCONTRADO") return <><Volver /><EstadoDeCarga falla={falla} alReintentar={recargar} /></>;
  return <Editor articulo={datos} recargar={recargar} />;
}

const Volver = ({ children }: { children?: React.ReactNode }) => <p className="mb-5"><Link href="/superadmin/blog" className="font-medium text-azul underline underline-offset-4">Volver al blog</Link>{children}</p>;

function Editor({ articulo, recargar }: { articulo: ArticuloCompleto; recargar: () => void }) {
  const inicial = { titulo: articulo.titulo, categoria: articulo.categoria.codigo, resumen: articulo.resumen ?? "", cuerpo: articulo.cuerpo };
  const [datos, setDatos] = useState(inicial);
  const [guardado, setGuardado] = useState(inicial);
  const [errores, setErrores] = useState<Partial<Record<keyof typeof inicial | "fecha", string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [ventana, setVentana] = useState<Exclude<Accion, "guardar" | "restaurar">>();
  const [cuando, setCuando] = useState<"ahora" | "fecha">("ahora");
  const [fecha, setFecha] = useState("");
  const [ocupado, setOcupado] = useState<Accion>();
  const router = useRouter();
  const sinGuardar = JSON.stringify(datos) !== JSON.stringify(guardado);
  useAvisoAlSalir(sinGuardar);
  const estado = articulo.estado.codigo;
  const archivado = estado === "ARCHIVADO";
  const enPagina = estado === "PUBLICADO" || estado === "PROGRAMADO";
  const incompleto = !datos.resumen.trim() || !datos.cuerpo.trim();
  const direccion = `/superadmin/blog/${articulo.id}`;
  const campo = (clave: keyof typeof inicial) => ({
    value: datos[clave],
    error: errores[clave],
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  async function guardar() {
    await pedir(direccion, { metodo: "PUT", datos });
    setGuardado(datos);
  }

  async function hacer(que: Accion) {
    setErrores({});
    setFalla(undefined);
    if (que === "publicar" && cuando === "fecha" && !fecha) {
      setErrores({ fecha: "Elija el día y la hora." });
      return;
    }
    setOcupado(que);
    try {
      if (que === "guardar") {
        await guardar();
        avisar(estado === "PUBLICADO" ? "Se guardaron los cambios. En la página se verán en uno o dos minutos." : "Se guardó el artículo.");
      } else if (que === "publicar") {
        if (sinGuardar) await guardar();
        await pedir(`${direccion}/publicacion`, { metodo: "POST", datos: { fecha: cuando === "fecha" ? fecha : null } });
        avisar(cuando === "fecha" ? "El artículo quedó programado." : "Se publicó el artículo. En la página se verá en uno o dos minutos.");
      } else if (que === "retirar") {
        await pedir(`${direccion}/publicacion`, { metodo: "DELETE" });
        avisar("El artículo volvió a ser un borrador.");
      } else {
        await pedir(`${direccion}/archivo`, { metodo: que === "archivar" ? "POST" : "DELETE" });
        avisar(que === "archivar" ? "Se archivó el artículo." : "El artículo volvió a los borradores.");
        if (que === "archivar") router.push("/superadmin/blog");
      }
      setVentana(undefined);
      recargar();
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.campo && (error.campo in datos || error.campo === "fecha")) {
        setErrores({ [error.campo]: error.message });
        if (error.campo !== "fecha") setVentana(undefined);
      } else {
        setFalla(error);
        setVentana(undefined);
      }
    }
    setOcupado(undefined);
  }

  const cerrar = () => setVentana(undefined);
  return (
    <>
      <Volver>{sinGuardar && <span className="ml-3 font-medium text-alerta-texto">Tiene cambios sin guardar</span>}</Volver>
      {falla && <AvisoDeError error={falla} />}
      <div className="grid gap-5 xl:grid-cols-2">
        <div className="grid min-w-0 content-start gap-5">
          <Tarjeta className="grid content-start gap-5 p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="flex flex-wrap items-center gap-2 font-bold text-azul">Artículo <Etiqueta tono={TONO_DE_ESTADO[estado]}>{articulo.estado.nombre}</Etiqueta></h2>
              {estado === "PUBLICADO" && <EnlaceBoton tono="linea" tamano="chico" href={`/blog/${articulo.slug}`} target="_blank">Ver en la página</EnlaceBoton>}
            </div>
            {enPagina && <p className="text-sm text-gris">{estado === "PROGRAMADO" ? "Aparecerá" : "Publicado"} el {fechaCompleta(articulo.publicado!)}</p>}
            {archivado && <p className="text-sm text-gris">Está archivado. Para cambiarlo, restáurelo primero.</p>}
            <fieldset disabled={archivado || Boolean(ocupado)} className="grid min-w-0 gap-5">
              <Campo etiqueta="Título" maxLength={140} {...campo("titulo")} ayuda={articulo.publicado ? `Dirección: /blog/${articulo.slug}. Ya no cambia, para que los enlaces compartidos sigan abriendo.` : undefined} />
              <Selector etiqueta="Tema" {...campo("categoria")}>{TEMAS.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}</Selector>
              <AreaDeTexto etiqueta="Resumen" rows={3} maxLength={300} {...campo("resumen")} ayuda="Una o dos frases. Se ve en las tarjetas y en los buscadores." />
              <AreaDeTexto etiqueta="Texto" rows={22} maxLength={60000} {...campo("cuerpo")} ayuda="Empiece la línea con «## » para un título, «- » para una lista o «> » para una frase destacada. Ponga **negrita** entre dos asteriscos. Deje una línea vacía entre párrafos." />
            </fieldset>
            <div className="flex flex-wrap gap-3">
              {archivado && <Boton onClick={() => hacer("restaurar")} cargando={ocupado === "restaurar" && "Restaurando…"}>Restaurar</Boton>}
              {!archivado && estado !== "PUBLICADO" && <Boton onClick={() => setVentana("publicar")} disabled={incompleto || Boolean(ocupado)} title={incompleto ? "Escriba el resumen y el texto para publicar" : undefined}>{estado === "PROGRAMADO" ? "Cambiar la fecha" : "Publicar"}</Boton>}
              {!archivado && <Boton tono={estado === "PUBLICADO" ? "principal" : "linea"} onClick={() => hacer("guardar")} disabled={!sinGuardar || Boolean(ocupado)} cargando={ocupado === "guardar" && "Guardando…"}>{enPagina ? "Guardar cambios" : "Guardar borrador"}</Boton>}
              {enPagina && <Boton tono="linea" onClick={() => setVentana("retirar")} disabled={Boolean(ocupado)}>Quitar de la página</Boton>}
              {estado === "BORRADOR" && <Boton tono="linea" onClick={() => setVentana("archivar")} disabled={Boolean(ocupado)}>Archivar</Boton>}
            </div>
            {!archivado && !enPagina && incompleto && <p className="text-sm text-gris">Para publicarlo falta escribir el resumen o el texto.</p>}
          </Tarjeta>
          {!archivado && <ImagenDeArticulo key={articulo.imagen} articulo={articulo} alTerminar={recargar} />}
          <Historial hechos={articulo.historial} vacio="Todavía no se ha publicado." />
        </div>
        <Tarjeta className="min-w-0 self-start p-5 sm:p-7">
          <p className="mb-5 border-b border-linea pb-3 text-sm text-gris">Así se verá en la página</p>
          <p className="font-titulo text-sm font-bold text-rojo">{TEMAS.find(([v]) => v === datos.categoria)?.[1]}</p>
          <h2 className="mt-1.5 text-2xl font-extrabold tracking-tight wrap-anywhere text-azul">{datos.titulo}</h2>
          {datos.resumen && <p className="mt-2 text-lg wrap-anywhere text-gris">{datos.resumen}</p>}
          {/* eslint-disable-next-line @next/next/no-img-element -- sale de la API y solo la ve el equipo */}
          {articulo.imagen && <img src={`/api/v1${direccion}/imagen?v=${articulo.imagen}`} alt={articulo.imagen_texto ?? ""} width={1200} height={630} className="mt-5 h-auto w-full rounded-lg" />}
          <div className="mt-5"><TextoPublicado texto={datos.cuerpo} /></div>
        </Tarjeta>
      </div>

      {ventana === "publicar" && (
        <Dialogo titulo="Publicar artículo" alCerrar={cerrar} bloqueado={Boolean(ocupado)}>
          <Confirmacion accion={cuando === "ahora" ? "Publicar" : "Programar"} enCurso="Guardando…" procesando={ocupado === "publicar"} alCancelar={cerrar} alConfirmar={() => hacer("publicar")}>
            <p>«{datos.titulo}» quedará visible para todos. Podrá corregirlo o quitarlo de la página cuando quiera.</p>
            <Selector etiqueta="Cuándo" value={cuando} onChange={(e) => setCuando(e.target.value as typeof cuando)}>
              <option value="ahora">Ahora mismo</option>
              <option value="fecha">En una fecha</option>
            </Selector>
            {cuando === "fecha" && <Campo etiqueta="Día y hora (hora de Lima)" type="datetime-local" value={fecha} onChange={(e) => setFecha(e.target.value)} error={errores.fecha} />}
          </Confirmacion>
        </Dialogo>
      )}
      {ventana === "retirar" && (
        <Dialogo titulo="Quitar de la página" alCerrar={cerrar} bloqueado={Boolean(ocupado)}>
          <Confirmacion accion="Quitar" enCurso="Quitando…" procesando={ocupado === "retirar"} alCancelar={cerrar} alConfirmar={() => hacer("retirar")}>
            <p>Dejará de verse y volverá a ser un borrador. Quien abra su enlace verá que la página no existe.</p>
          </Confirmacion>
        </Dialogo>
      )}
      {ventana === "archivar" && (
        <Dialogo titulo="Archivar artículo" alCerrar={cerrar} bloqueado={Boolean(ocupado)}>
          <Confirmacion accion="Archivar" enCurso="Archivando…" procesando={ocupado === "archivar"} alCancelar={cerrar} alConfirmar={() => hacer("archivar")}>
            <p>Sale de la lista, pero no se borra: lo encuentra con el filtro «Archivados» y puede restaurarlo.{sinGuardar && " Los cambios sin guardar se pierden."}</p>
          </Confirmacion>
        </Dialogo>
      )}
    </>
  );
}
