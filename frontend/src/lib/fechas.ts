const RELATIVO = new Intl.RelativeTimeFormat("es-PE", { numeric: "auto" });
const COMPLETA = new Intl.DateTimeFormat("es-PE", { dateStyle: "medium", timeStyle: "short", timeZone: "America/Lima" });

/** «hace 4 minutos», «ayer». Usa la hora del navegador: solo para datos ya cargados en pantalla. */
export function haceCuanto(fecha: string): string {
  const minutos = Math.round((new Date(fecha).getTime() - Date.now()) / 60_000);
  if (minutos >= 0) return "hace un momento";
  if (minutos > -60) return RELATIVO.format(minutos, "minute");
  if (minutos > -1440) return RELATIVO.format(Math.round(minutos / 60), "hour");
  return RELATIVO.format(Math.round(minutos / 1440), "day");
}

export function fechaCompleta(fecha: string): string {
  return COMPLETA.format(new Date(fecha));
}
