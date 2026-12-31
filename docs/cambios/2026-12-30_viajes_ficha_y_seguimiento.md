# Ficha y seguimiento del viaje (tanda 2 de Viajes)

## Qué se pidió
Programar directo, sin boceto, la ficha completa del viaje: salida, llegada, incidencias, cambio de conductor, anulación e historial.

## Qué cambió
- **Recorrido:** salida, llegada a la carga, cargado, llegada a la descarga, descargado y, si vuelve vacío, regreso a la base. Cada paso lleva su hora, y opcionalmente lugar, odómetro y observación. Se puede corregir.
- **Salida:** pide el número de la guía emitida fuera de NubeCarga, o el motivo por el que sale sin guía.
- **Incidencias:** demora, avería, accidente, rechazo de carga, robo y bloqueo de vía, con fotos o documentos, tiempo detenido, responsable y costo.
- **Cambio de conductor en ruta**, con motivo y responsable. La lista dice por qué alguien no está disponible.
- **Cambiar hora de término**, si el viaje se alarga.
- **Anular** una orden programada, con motivo.
- **Historial** de la orden: quién hizo qué, con el antes y el ahora.
- La lista y el Excel de órdenes muestran la guía: su número, «Sin guía» o «Sin emitir».

## Reglas
1. No hay pasos en el futuro ni con horas desordenadas. Los intermedios se pueden completar después.
2. Al salir se revisan otra vez licencia, SCTR y que unidad y conductor estén libres.
3. Salir sin guía exige el permiso de emitir guías, además del de programar.
4. Unidad y conductor quedan ocupados según las horas reales. Se liberan al descargar o, si vuelve vacío, al regresar a la base.
5. Un odómetro final que no supera al inicial no se acepta. Si difiere 25 % o más de la ruta, solo avisa.
6. Si la unidad quedó detenida, el viaje pasa a «Con incidencia» y no se puede descargar hasta registrar que lo retomó.
7. Accidente y robo no se cierran sin foto. Para cerrar cualquiera hacen falta responsable y costo.
8. Al cambiar de conductor se avisa evaluar una guía de remisión por evento.
9. Solo se anula una orden que no salió. Conserva su número y libera unidad, conductor y solicitud.
10. Registran Administrador y Operaciones; Contabilidad solo ve.

## Qué no se tocó
Solicitudes, cotizaciones, tarifario, maestros, superadmin y página pública. En documentos de unidades y conductores, el botón «Ver» usa ahora una función común; hace lo mismo.

## Diferencias con los documentos y el prototipo
- Se agregaron el paso «Regreso a la base» y «Cambiar hora de término»: sin ellos la unidad figuraría libre u ocupada cuando no lo está.
- La guía se anota a mano: su emisión electrónica es otro módulo. El filtro por guía sigue como «próximamente».
- La pantalla general de incidencias, las pólizas y siniestros y el cobro de estadía quedan para después.

## Base de datos
Migración `2026_12_30_230000_viaje_seguimiento`: columnas de guía y anulación en `viaje`, y tablas `viaje_hito`, `viaje_tramo`, `incidencia` e `incidencia_evidencia`. Aplicada en la base local: solo agrega. Es reversible; la vuelta atrás borra pasos, incidencias, guías y motivos de anulación. Si para entonces ya hay viajes que salieron o se anularon, no se podrá volver a aplicar sin completar antes esos datos.

## Seguridad
- Las dos barreras entre empresas en cada tabla nueva, y llaves que incluyen la empresa.
- Permisos, sucursal y reglas se comprueban en el servidor.
- La propia base impide un viaje en ruta sin guía ni excepción, y una anulación sin motivo.
- Los archivos son privados, con tipo y tamaño limitados y enlace de corta duración. Abrirlos queda en Auditoría.

## Cómo se probó
- Todas las pruebas del servidor (481), tipos, estilo y compilación.
- Recorrido en navegador: el viaje completo como Administrador en 1366 px; ficha y una ventana también en 375 y 768 px. Con Operaciones y Contabilidad se comprobó qué botones ven.
- Migración deshecha y rehecha en la base de prueba sin viajes. Con viajes que ya salieron se deshace, pero no se rehace (ver «Base de datos»).

## Pendiente
- Tanda 3: programación semanal y viajes tercerizados.
- Una salida registrada por error no se puede deshacer, solo corregir. Una evidencia subida no se puede quitar.
- Al descargar todavía no se abre la liquidación: ese módulo no existe.
- Sin probar: el Excel abierto con Excel, fotos tomadas con un celular real y la salida sin guía en el navegador (sí en el servidor).
