// Ayuda inmediata en pantalla. La validación que manda es la de la API.
export const LARGO_MINIMO = 12;

export function errorDeCorreo(correo: string): string | undefined {
  if (!correo.trim()) return "Escriba su correo.";
  if (!/^\S+@\S+\.\S+$/.test(correo.trim())) return "El correo debe tener la forma nombre@empresa.pe.";
}
