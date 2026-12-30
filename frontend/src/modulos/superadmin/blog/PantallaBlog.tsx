"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Boton, Campo, Dialogo, EnlaceBoton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { useSuperadmin } from "../sesion";
import { TEMAS, TONO_DE_ESTADO, type Articulo } from "./tipos";

const SIN_FILTROS = { estado: "", categoria: "" };

const COLUMNAS: Columna<Articulo>[] = [
  { clave: "titulo", titulo: "Título", ordenable: true, celda: (a) => <Link href={`/superadmin/blog/${a.id}`} className="font-semibold text-azul hover:underline">{a.titulo}</Link> },
  { clave: "categoria", titulo: "Tema", celda: (a) => a.categoria.nombre },
  { clave: "estado", titulo: "Estado", celda: (a) => <Etiqueta tono={TONO_DE_ESTADO[a.estado.codigo]}>{a.estado.nombre}</Etiqueta> },
  { clave: "fecha", titulo: "Publicación", ordenable: true, celda: (a) => (a.publicado && a.estado.codigo !== "BORRADOR" ? <time dateTime={a.publicado} className="whitespace-nowrap tabular-nums">{fechaCompleta(a.publicado)}</time> : "—") },
  { clave: "cambio", titulo: "Último cambio", ordenable: true, celda: (a) => <time dateTime={a.cambio} className="whitespace-nowrap tabular-nums">{fechaCompleta(a.cambio)}</time> },
  { clave: "acciones", titulo: "Acciones", acciones: true, celda: (a) => <EnlaceBoton tono="linea" tamano="chico" href={`/superadmin/blog/${a.id}`} aria-label={`Abrir ${a.titulo}`}>Abrir</EnlaceBoton> },
];

export function PantallaBlog() {
  const { id } = useSuperadmin();
  const [creando, setCreando] = useState(false);
  const lista = useLista<Articulo, typeof SIN_FILTROS>({
    ruta: "/superadmin/blog",
    memoria: `nubecarga:superadmin:blog:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "cambio", direccion: "desc" },
  });
  return (
    <Listado
      titulo="Artículos del blog"
      lista={lista}
      columnas={COLUMNAS}
      claveDe={(a) => a.id}
      cosa={["artículo", "artículos"]}
      buscador="Título o resumen"
      exportacion="/superadmin/blog/exportacion"
      vacio={lista.hayFiltros ? "Ningún artículo coincide con lo que busca. Pruebe con otra palabra o limpie los filtros." : "Todavía no hay artículos. Escriba el primero."}
      acciones={<Boton tamano="chico" onClick={() => setCreando(true)}>Escribir artículo</Boton>}
      nota="Los tres últimos publicados aparecen también en la página de inicio."
      filtros={<>
        <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
          <option value="">Todos los estados</option>
          <option value="BORRADOR">Borradores</option>
          <option value="PROGRAMADO">Programados</option>
          <option value="PUBLICADO">Publicados</option>
          <option value="ARCHIVADO">Archivados</option>
        </Selector>
        <Selector etiqueta="Tema" etiquetaOculta className="max-sm:w-full" value={lista.filtros.categoria} onChange={(e) => lista.filtrar({ categoria: e.target.value })}>
          <option value="">Todos los temas</option>
          {TEMAS.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
        </Selector>
      </>}
    >
      {creando && <ArticuloNuevo alCerrar={() => setCreando(false)} />}
    </Listado>
  );
}

function ArticuloNuevo({ alCerrar }: { alCerrar: () => void }) {
  const router = useRouter();
  const [titulo, setTitulo] = useState("");
  const [categoria, setCategoria] = useState("NORMATIVA");
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [creando, setCreando] = useState(false);

  async function crear(evento: FormEvent) {
    evento.preventDefault();
    setFalla(undefined);
    setError(titulo.trim() ? undefined : "Escriba el título. Después lo puede cambiar.");
    if (!titulo.trim()) return;
    setCreando(true);
    try {
      const { id } = await pedir<{ id: string }>("/superadmin/blog", { metodo: "POST", datos: { titulo, categoria } });
      router.push(`/superadmin/blog/${id}`);
      alCerrar();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setCreando(false);
    }
  }

  return (
    <Dialogo titulo="Escribir artículo" alCerrar={alCerrar} bloqueado={creando}>
      <form onSubmit={crear} noValidate className="grid gap-4">
        {falla && <AvisoDeError error={falla} />}
        <Campo etiqueta="Título" maxLength={140} value={titulo} onChange={(e) => setTitulo(e.target.value)} error={error} />
        <Selector etiqueta="Tema" value={categoria} onChange={(e) => setCategoria(e.target.value)}>
          {TEMAS.map(([valor, nombre]) => <option key={valor} value={valor}>{nombre}</option>)}
        </Selector>
        <p className="text-sm text-gris">Se crea como borrador: nadie lo ve hasta que lo publique.</p>
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" onClick={alCerrar} disabled={creando}>Cancelar</Boton>
          <Boton type="submit" cargando={creando && "Creando…"}>Crear borrador</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
