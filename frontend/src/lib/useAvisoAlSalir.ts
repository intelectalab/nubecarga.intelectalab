import { useEffect } from "react";

/** Con cambios sin guardar, el navegador pregunta antes de cerrar o recargar la página. */
export function useAvisoAlSalir(sinGuardar: boolean) {
  useEffect(() => {
    if (!sinGuardar) return;
    const avisarAlSalir = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener("beforeunload", avisarAlSalir);
    return () => window.removeEventListener("beforeunload", avisarAlSalir);
  }, [sinGuardar]);
}
