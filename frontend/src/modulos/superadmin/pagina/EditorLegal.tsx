"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { AreaDeTexto, Aviso, Boton, Campo, Casilla, Confirmacion, Dialogo, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { fechaCompleta } from "@/lib/fechas";
import { useAvisoAlSalir } from "@/lib/useAvisoAlSalir";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { TextoPublicado } from "@/modulos/sitio/TextoPublicado";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { useDatos } from "../useDatos";
import type { DocumentoLegal } from "./tipos";

const VOLVER = <Link href="/superadmin/legales" className="font-medium text-azul underline underline-offset-4">Volver a documentos legales</Link>;

export function EditorLegal({ id }: { id: string }) {
  const { datos, falla, recargar } = useDatos<DocumentoLegal>(`/superadmin/legales/${id}`);
  // Un borrador descartado ya no existe, aunque Next conserve la pantalla.
  if (!datos || falla?.codigo === "NO_ENCONTRADO") return <><p className="mb-5">{VOLVER}</p><EstadoDeCarga falla={falla} alReintentar={recargar} /></>;
  if (datos.estado === "BORRADOR") return <Borrador documento={datos} />;
  return (
    <>
      <p className="mb-5">{VOLVER}</p>
      <Tarjeta className="max-w-3xl p-5 sm:p-7">
        <h2 className="text-2xl font-extrabold text-azul">{datos.titulo}</h2>
        <p className="mt-1 mb-5 text-sm text-gris">Versión {datos.version}, publicada el {fechaCompleta(datos.publicado!)}. {datos.estado === "PUBLICADO" ? "Es la vigente." : "Ya fue reemplazada."}</p>
        <TextoPublicado texto={datos.cuerpo} />
      </Tarjeta>
    </>
  );
}

function Borrador({ documento }: { documento: DocumentoLegal }) {
  const inicial = { titulo: documento.titulo, cuerpo: documento.cuerpo, cambio: documento.cambio ?? "" };
  const [datos, setDatos] = useState(inicial);
  const [guardado, setGuardado] = useState(inicial);
  const [errores, setErrores] = useState<Partial<typeof inicial>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [ventana, setVentana] = useState<"publicar" | "descartar">();
  const [revisado, setRevisado] = useState(false);
  const [ocupado, setOcupado] = useState<"guardar" | "publicar" | "descartar">();
  const router = useRouter();
  const faltan = datos.cuerpo.split("[COMPLETAR").length - 1;
  const sinGuardar = JSON.stringify(datos) !== JSON.stringify(guardado);
  const campo = (clave: keyof typeof inicial) => ({
    value: datos[clave],
    error: errores[clave],
    onChange: (e: { target: { value: string } }) => setDatos((antes) => ({ ...antes, [clave]: e.target.value })),
  });

  useAvisoAlSalir(sinGuardar);

  async function guardar() {
    await pedir(`/superadmin/legales/${documento.id}`, { metodo: "PUT", datos: { ...datos, cambio: datos.cambio.trim() || null } });
    setGuardado(datos);
  }

  async function hacer(que: NonNullable<typeof ocupado>) {
    setErrores({});
    setFalla(undefined);
    setOcupado(que);
    try {
      if (que === "descartar") {
        await pedir(`/superadmin/legales/${documento.id}`, { metodo: "DELETE" });
      } else {
        await guardar();
        if (que === "publicar") await pedir(`/superadmin/legales/${documento.id}/publicacion`, { metodo: "POST", datos: { revisado } });
      }
      avisar(que === "guardar" ? "Se guardó el borrador." : que === "publicar" ? `Se publicó: ${datos.titulo}. En la página se verá en uno o dos minutos.` : "Se descartó el borrador.");
      if (que !== "guardar") router.push("/superadmin/legales");
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      if (error.campo && error.campo in datos) setErrores({ [error.campo]: error.message });
      else setFalla(error);
    }
    setVentana(undefined);
    setOcupado(undefined);
  }

  return (
    <>
      <p className="mb-5">{VOLVER}{sinGuardar && <span className="ml-3 font-medium text-alerta-texto">Tiene cambios sin guardar</span>}</p>
      {falla && <AvisoDeError error={falla} />}
      {faltan > 0 && <Aviso tono="alerta" className="mb-5" titulo={faltan === 1 ? "Queda 1 dato por completar" : `Quedan ${faltan} datos por completar`}>Busque «[COMPLETAR» en el texto y escriba lo que falta. Hasta entonces no se puede publicar.</Aviso>}
      <div className="grid gap-5 xl:grid-cols-2">
        <Tarjeta className="grid content-start gap-5 self-start p-5">
          <h2 className="font-bold text-azul">Borrador de {documento.nombre.toLowerCase()}</h2>
          <Campo etiqueta="Título" maxLength={120} {...campo("titulo")} />
          <AreaDeTexto etiqueta="Texto" rows={24} maxLength={60000} {...campo("cuerpo")} ayuda="Empiece la línea con «## » para un título y con «- » para una lista. Deje una línea vacía entre párrafos." />
          <Campo etiqueta="Qué cambió en esta versión (opcional)" maxLength={300} {...campo("cambio")} ayuda="Solo lo ve el equipo de NubeCarga." />
          <div className="flex flex-wrap gap-3">
            <Boton onClick={() => setVentana("publicar")} disabled={faltan > 0 || Boolean(ocupado)} title={faltan > 0 ? "Complete los datos que faltan para publicar" : undefined}>Publicar</Boton>
            <Boton tono="linea" onClick={() => hacer("guardar")} disabled={!sinGuardar || Boolean(ocupado)} cargando={ocupado === "guardar" && "Guardando…"}>Guardar borrador</Boton>
            <Boton tono="linea" onClick={() => setVentana("descartar")} disabled={Boolean(ocupado)}>Descartar</Boton>
          </div>
        </Tarjeta>
        <Tarjeta className="p-5">
          <p className="mb-4 border-b border-linea pb-3 text-sm text-gris">Así se verá en la página</p>
          <h2 className="mb-4 text-2xl font-extrabold text-azul">{datos.titulo}</h2>
          <TextoPublicado texto={datos.cuerpo} />
        </Tarjeta>
      </div>
      {ventana === "publicar" && (
        <Dialogo titulo="Publicar documento" alCerrar={() => setVentana(undefined)} bloqueado={Boolean(ocupado)}>
          <Confirmacion accion="Publicar" enCurso="Publicando…" procesando={ocupado === "publicar"} alConfirmar={() => hacer("publicar")} alCancelar={() => setVentana(undefined)}>
            <p>«{datos.titulo}» quedará visible para todos y ya no se podrá modificar. Para corregirlo tendrá que preparar otra versión.</p>
            <Casilla checked={revisado} onChange={(e) => setRevisado(e.target.checked)}>Un abogado revisó este texto</Casilla>
            {!revisado && <p className="text-sm text-alerta-texto">Puede publicarlo sin esa revisión, pero quedará anotado.</p>}
          </Confirmacion>
        </Dialogo>
      )}
      {ventana === "descartar" && (
        <Dialogo titulo="Descartar borrador" alCerrar={() => setVentana(undefined)} bloqueado={Boolean(ocupado)}>
          <Confirmacion accion="Descartar" enCurso="Descartando…" peligro procesando={ocupado === "descartar"} alConfirmar={() => hacer("descartar")} alCancelar={() => setVentana(undefined)}>
            <p>Se pierde lo escrito en este borrador y no se podrá recuperar desde aquí. Lo que está publicado no cambia.</p>
          </Confirmacion>
        </Dialogo>
      )}
    </>
  );
}
