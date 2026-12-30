import type { ReactNode } from "react";
import { PestanasDeTarifario } from "@/modulos/tarifario/PestanasDeTarifario";

export default function LayoutTarifario({ children }: { children: ReactNode }) {
  return (
    <>
      <PestanasDeTarifario />
      {children}
    </>
  );
}
