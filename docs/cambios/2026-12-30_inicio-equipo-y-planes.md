# Inicio, usuarios del equipo y plan de cada empresa

**Qué se pidió:** la última tanda del superadmin que no depende de tener clientes o cobros. Durante el trabajo se reportó además un aviso de desarrollo en la portada.

## Qué cambió
- **Inicio:** es lo primero que se ve al entrar. Muestra reclamos por responder, solicitudes sin responder, invitaciones sin aceptar, empresas sin plan y lo que falta completar en la página. Solo aparecen los grupos con algo pendiente, de lo más urgente a lo menos.
- **Usuarios del equipo:** invitar por correo, reenviar, restablecer el acceso de quien perdió el celular o la contraseña, cerrar sesiones, cambiar el rol, retirar y volver a invitar. Con filtros y Excel.
- **Dos roles:** el administrador gestiona al equipo; el colaborador usa todo lo demás. Las cuentas que ya existían quedaron como administradoras.
- **Plan de cada empresa:** plan, precio acordado, fecha de inicio, vehículos activos y estimado al mes. Un cambio puede quedar programado. También se ve y se cambia en la ficha de la empresa, con su historial.
- **Portada y blog:** se corrigió la causa del aviso «URL data outside of Suspense». El contenido se sigue actualizando cada minuto en el servidor; quien ya navega el sitio puede ver hasta 5 minutos el anterior.

## Qué no se tocó
El panel de las empresas y su base de permisos. `superadmin:crear` sigue sirviendo para la primera cuenta o si no queda ningún administrador.

## Diferencias con el prototipo
El prototipo no trae estas pantallas. Los roles son una propuesta.

## Base de datos
Ya aplicado en la base local; solo agrega. Rol y estado «retirado» en `superadmin_usuario`, y la tabla `empresa_plan`. Usa `empresa_id` y no `tenant_id` porque es un dato de NubeCarga sobre la empresa: el sistema de las empresas no tiene permiso para leerla.

## Reglas
- Nadie cambia su propio acceso: así siempre queda un administrador.
- El precio acordado no cambia aunque suba el de la página.
- Un plan registrado no se corrige: se anula y se agrega otro. No se puede cambiar lo que rigió antes del plan actual.
- Vehículo activo: tracto o camión en servicio. Las carretas no cuentan. **Es un supuesto por confirmar.**

## Seguridad
- Retirar o restablecer cierra las sesiones al momento y anula contraseña, segundo factor y enlaces. Volver a invitar no revive nada anterior.
- El enlace de invitación vence en 24 horas, sirve una vez y no queda guardado en la cola de correos.
- El rol se comprueba en el servidor en cada pedido. Los intentos sin permiso quedan en la auditoría.
- El superadmin puede leer si un vehículo está activo, pero no su placa ni sus demás datos.

## Cómo se probó
- Servidor: 315 pruebas pasan, 24 nuevas. Tipos, lint y compilación limpios.
- Navegador a 375, 768 y 1366 px contra la base de pruebas: invitar, activar desde el correo, entrar como colaborador, cambiar rol, retirar; asignar, programar, anular y corregir planes.
- **Sin probar:** correos en Gmail u Outlook reales.

## Pendiente
- Confirmar si las carretas cuentan y si los precios incluyen IGV.
- El estimado usa los vehículos de hoy. Para cobrar habrá que guardar cuántos hubo cada mes.
- `/terminos` y `/privacidad` responden «no encontrada» hasta publicar esos documentos.
