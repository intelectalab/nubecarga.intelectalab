export type AvisoFlotante = { id: number; texto: string };

const MAXIMO = 3;
let avisos: AvisoFlotante[] = [];
let siguiente = 1;
const oyentes = new Set<() => void>();

function cambiar(nuevos: AvisoFlotante[]) {
  avisos = nuevos;
  oyentes.forEach((avisar) => avisar());
}

/** Dice que algo salió bien, por ejemplo «Se registró a Prueba SAC». Los errores van junto a lo que falló, no aquí. */
export function avisar(texto: string) {
  cambiar([...avisos, { id: siguiente++, texto }].slice(-MAXIMO));
}

export const cerrarAviso = (id: number) => cambiar(avisos.filter((a) => a.id !== id));
export const avisosActuales = () => avisos;
export function alCambiarAvisos(oyente: () => void) {
  oyentes.add(oyente);
  return () => { oyentes.delete(oyente); };
}
