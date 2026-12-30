/** Secciones que aún no existen: qué habrá en cada una y de qué dependen. Al construir una, se quita de aquí y se crea su página. */
export type Proxima = { nombre: string; idea: string; tendra: string[]; cuando: string };

const SIGUE = "Es parte de lo siguiente que se construye.";
const CON_CLIENTES = "Cuando haya empresas usando el sistema a diario.";
const CON_PAGOS = "Cuando haya empresas pagando y se defina cómo se cobra.";
const EN_SERVIDOR = "Cuando el sistema esté instalado en su servidor definitivo.";

export const PROXIMAS: Record<string, Proxima> = {
  inicio: { nombre: "Inicio", idea: "Lo primero que se ve al entrar: qué hay que atender hoy.", tendra: ["Solicitudes sin responder y cuántos días llevan", "Empresas nuevas, activas y suspendidas", "Invitaciones que nadie aceptó", "Reclamos por vencer", "Documentos legales sin publicar"], cuando: SIGUE },
  "plan-por-empresa": { nombre: "Plan de cada empresa", idea: "Qué plan contrató cada empresa, desde cuándo y a qué precio.", tendra: ["Asignar un plan a una empresa y cambiarlo", "El precio acordado, aunque después suba el de la página", "Vehículos activos del mes, para saber cuánto corresponde", "Historial de cambios de plan"], cuando: SIGUE },
  facturacion: { nombre: "Facturación", idea: "Los comprobantes que NubeCarga emite a sus clientes por el servicio.", tendra: ["Comprobantes por emitir cada mes según el plan", "Estado de cada uno ante SUNAT", "Descarga y envío por correo"], cuando: CON_PAGOS },
  cobros: { nombre: "Cobros", idea: "Quién pagó, cuánto y por qué medio.", tendra: ["Registro de pagos con su constancia", "Conciliar con el banco", "Total cobrado y por cobrar en el mes"], cuando: CON_PAGOS },
  mora: { nombre: "Mora", idea: "Empresas con pagos atrasados y qué se hizo con cada una.", tendra: ["Días de atraso y monto pendiente", "Recordatorios por correo", "Suspender el acceso, siempre con aviso previo"], cuando: CON_PAGOS },
  soporte: { nombre: "Tickets de soporte", idea: "Las consultas y problemas que reportan las empresas.", tendra: ["Bandeja por estado, prioridad y responsable", "Conversación con la empresa y archivos adjuntos", "Tiempo de respuesta"], cuando: CON_CLIENTES },
  anuncios: { nombre: "Anuncios", idea: "Avisos que aparecen dentro del sistema de las empresas.", tendra: ["Mantenimientos, novedades y cambios de norma", "Elegir a qué empresas y entre qué fechas se muestra"], cuando: CON_CLIENTES },
  "acceso-de-soporte": { nombre: "Acceso de soporte", idea: "Entrar a ver el sistema de una empresa para ayudarla, solo si ella lo autoriza.", tendra: ["Pedir permiso indicando el motivo", "Acceso por tiempo limitado, que la empresa puede cortar", "Registro de todo lo que se miró"], cuando: `${CON_CLIENTES} Hoy el equipo no puede ver los datos de operación de ninguna empresa.` },
  salud: { nombre: "Salud del sistema", idea: "Si cada parte de NubeCarga está funcionando.", tendra: ["Base de datos, archivos, correos y tareas pendientes", "Conexión con SUNAT y con GestorPro360", "Historial de caídas"], cuando: EN_SERVIDOR },
  errores: { nombre: "Errores", idea: "Fallas que ocurrieron, aunque nadie las haya reportado.", tendra: ["Qué falló, cuántas veces y a cuántas empresas afectó", "Marcar como resuelto", "Aviso por correo si es grave"], cuando: EN_SERVIDOR },
  respaldos: { nombre: "Respaldos", idea: "Copias de seguridad de toda la información.", tendra: ["Última copia, tamaño y si terminó bien", "Prueba de restauración con su fecha", "Aviso si una copia falla"], cuando: EN_SERVIDOR },
  equipo: { nombre: "Usuarios del equipo", idea: "Quiénes del equipo de NubeCarga pueden entrar aquí.", tendra: ["Invitar y retirar personas sin usar comandos", "Qué puede hacer cada una", "Último ingreso y cierre de sesiones abiertas"], cuando: `${SIGUE} Hoy las cuentas se crean desde el servidor.` },
};
