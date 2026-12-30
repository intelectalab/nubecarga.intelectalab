const RELATIVO = new Intl.RelativeTimeFormat("es-PE", { numeric: "auto" });
const COMPLETA = new Intl.DateTimeFormat("es-PE", { dateStyle: "medium", timeStyle: "short", timeZone: "America/Lima" });
const DIA = new Intl.DateTimeFormat("es-PE", { day: "numeric", month: "short", year: "numeric", timeZone: "UTC" });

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

/** «10 ene 2027», para fechas sin hora («2027-01-10»). No depende de la zona horaria. */
export function fechaCorta(fecha: string): string {
  return DIA.format(new Date(`${fecha}T00:00:00Z`));
}

/** El día de hoy en el Perú, como «2027-01-10». */
export const hoy = () => new Intl.DateTimeFormat("en-CA", { timeZone: "America/Lima" }).format(new Date());
