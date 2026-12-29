export type Estado = "INVITADO" | "ACTIVO" | "SUSPENDIDO";

export type Usuario = {
  id: string;
  nombre: string;
  correo: string;
  rol: { codigo: string; nombre: string };
  todas_las_sucursales: boolean;
  sucursales: { id: string; nombre: string }[];
  ultimo_acceso: string | null;
  segundo_factor: boolean;
  estado: Estado;
  sesiones_abiertas: number;
};

export type UsuarioConExcepciones = Usuario & { excepciones: Record<string, boolean> };

export type Opciones = {
  roles: { codigo: string; nombre: string; permisos: string[]; usa_panel: boolean; puede_darlo: boolean }[];
  sucursales: { id: string; nombre: string }[];
  puede_dar_todas: boolean;
  permisos: { codigo: string; nombre: string; critico: boolean; puede_darlo: boolean }[];
};

export type Resumen = {
  activos: number;
  roles: number;
  administradores: number;
  ultimo_acceso: { nombre: string; fecha: string } | null;
  fallidos_24h: number;
  sesiones_abiertas: number;
};

export type Alcance = "SI" | "NO" | "CONFIGURABLE" | "PROPIO" | "POR_VALIDAR";

export type FilaDeMatriz = {
  codigo: string;
  nombre: string;
  critico: boolean;
  puede_darlo: boolean;
  roles: { rol: string; alcance: Alcance; permitido: boolean }[];
};

export type Matriz = { roles: { codigo: string; nombre: string }[]; permisos: FilaDeMatriz[] };

export const ESTADOS: Record<Estado, { nombre: string; tono: "ok" | "alerta" | "critico" }> = {
  ACTIVO: { nombre: "Activo", tono: "ok" },
  INVITADO: { nombre: "Invitado", tono: "alerta" },
  SUSPENDIDO: { nombre: "Suspendido", tono: "critico" },
};
