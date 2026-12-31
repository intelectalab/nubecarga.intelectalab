import type { ReactNode } from "react";
import { PestanasDeViajes } from "@/modulos/viajes/PestanasDeViajes";

export default function LayoutViajes({ children }: { children: ReactNode }) {
  return (
    <>
      <PestanasDeViajes />
      {children}
    </>
  );
}
