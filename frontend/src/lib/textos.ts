/** Sin tildes ni mayúsculas, para comparar: «ancash» encuentra «Áncash». */
export const llano = (texto: string) => texto.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

/** Primer nombre y primer apellido: «Mariela Rojas» da «MR» y «Ana María Rojas Díaz», «AR». */
export function iniciales(nombre: string): string {
  const palabras = nombre.trim().split(/\s+/).filter((p) => !/^(de|del|la|las|los|y)$/i.test(p));
  const apellido = palabras[palabras.length > 3 ? 2 : 1];
  return [palabras[0], apellido].map((p) => [...(p ?? "")][0] ?? "").join("").toLocaleUpperCase("es");
}
