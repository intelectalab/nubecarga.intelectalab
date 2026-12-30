export type Rol = "ADMINISTRADOR" | "COLABORADOR";

export type Persona = {
  id: string; nombre: string; correo: string; rol: { codigo: Rol; nombre: string }; estado: "INVITADO" | "ACTIVO" | "RETIRADO";
  ultimo_acceso: string | null; sesiones: number; enlace_vencido: boolean; soy_yo: boolean;
};

export const ROLES: [Rol, string, string][] = [
  ["COLABORADOR", "Colaborador", "Usa todo el superadmin, menos esta pantalla."],
  ["ADMINISTRADOR", "Administrador", "Usa todo y además invita, retira y cambia roles."],
];

export const ESTADOS = {
  INVITADO: { nombre: "Invitación pendiente", tono: "alerta" },
  ACTIVO: { nombre: "Activo", tono: "ok" },
  RETIRADO: { nombre: "Retirado", tono: "neutro" },
} as const;
