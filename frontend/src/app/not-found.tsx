import type { Metadata } from "next";
import { EnlaceBoton } from "@/components/ui";

export const metadata: Metadata = { title: "Página no encontrada | NubeCarga" };

export default function NoEncontrada() {
  return (
    <main className="grid min-h-dvh place-content-center justify-items-center gap-4 px-5 text-center">
      <h1 className="text-2xl font-extrabold text-azul">No encontramos esta página</h1>
      <p className="max-w-[45ch] text-gris">Puede que la dirección tenga un error o que la página ya no exista.</p>
      <EnlaceBoton href="/">Ir a la portada</EnlaceBoton>
    </main>
  );
}
