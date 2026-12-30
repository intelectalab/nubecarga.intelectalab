import { PestanasDeUsuarios } from "@/modulos/acceso/usuarios/PestanasDeUsuarios";

export default function LayoutUsuarios({ children }: LayoutProps<"/panel/usuarios">) {
  return (
    <>
      <PestanasDeUsuarios />
      {children}
    </>
  );
}
