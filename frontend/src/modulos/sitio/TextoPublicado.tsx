import type { ReactNode } from "react";

/** «**importante**» sale en negrita. */
const conNegritas = (texto: string) => texto.split(/\*\*(.+?)\*\*/).map((parte, i) => (i % 2 ? <strong key={i} className="font-semibold">{parte}</strong> : parte));

/** Muestra un documento o un artículo: «## » es un título, «- » una lista, «> » una frase destacada y lo demás, párrafos. No interpreta HTML. */
export function TextoPublicado({ texto }: { texto: string }) {
  const bloques: ReactNode[] = [];
  for (const [i, bloque] of texto.split(/\n\s*\n/).entries()) {
    const lineas = bloque.split("\n").map((l) => l.trim()).filter(Boolean);
    let tipo: "parrafo" | "lista" | "cita" = "parrafo";
    let grupo: string[] = [];
    const cerrar = () => {
      const key = `${i}-${bloques.length}`;
      if (grupo.length && tipo === "parrafo") bloques.push(<p key={key}>{conNegritas(grupo.join(" "))}</p>);
      if (grupo.length && tipo === "lista") bloques.push(<ul key={key} className="grid list-disc gap-1.5 pl-5">{grupo.map((punto, n) => <li key={n}>{conNegritas(punto)}</li>)}</ul>);
      if (grupo.length && tipo === "cita") bloques.push(<blockquote key={key} className="my-2 rounded bg-azul-tinte px-5 py-4 font-medium text-azul">{conNegritas(grupo.join(" "))}</blockquote>);
      grupo = [];
    };
    const agregar = (nuevo: typeof tipo, linea: string) => {
      if (nuevo !== tipo) cerrar();
      tipo = nuevo;
      grupo.push(linea);
    };
    for (const linea of lineas) {
      if (linea.startsWith("## ")) {
        cerrar();
        bloques.push(<h2 key={`${i}-${bloques.length}`} className="mt-4 font-titulo text-lg font-bold text-azul">{linea.slice(3)}</h2>);
      } else if (linea.startsWith("- ")) agregar("lista", linea.slice(2));
      else if (linea.startsWith("> ")) agregar("cita", linea.slice(2));
      else agregar("parrafo", linea);
    }
    cerrar();
  }
  return <div className="grid gap-3 leading-relaxed wrap-anywhere">{bloques}</div>;
}
