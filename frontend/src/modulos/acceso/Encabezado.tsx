import type { ReactNode } from "react";

export function Encabezado({ titulo, children }: { titulo: string; children?: ReactNode }) {
  return (
    <header className="mb-7">
      <h1 className="text-[1.75rem] leading-tight font-extrabold tracking-tight text-azul">{titulo}</h1>
      {children && <p className="mt-2 leading-relaxed text-gris">{children}</p>}
    </header>
  );
}
