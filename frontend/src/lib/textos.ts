/** Sin tildes ni mayúsculas, para comparar: «ancash» encuentra «Áncash». */
export const llano = (texto: string) => texto.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
