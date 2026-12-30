# Conductores, con licencia y SCTR

**Qué se pidió:** conductores con su licencia y su SCTR. Los avisos por correo quedan para después.

## Qué cambió
- **Lista** (Gestión > Conductores): buscador, filtros por estado y categoría, orden, paginación y Excel. Arriba, cuántos están habilitados, cuántos tienen SCTR vigente y cuántas licencias vencen en 30 días.
- **Registro:** nombres, apellidos, DNI o carné de extranjería, y teléfono. El documento no se repite en la empresa, tampoco si el otro está inactivo.
- **Ficha:** licencia (con categoría) y SCTR, que se suben, corrigen, renuevan y retiran como los documentos de las unidades, con historial.
- **Habilitado o no:** solo está habilitado quien tiene licencia y SCTR vigentes, sin excepción. La ficha dice qué falta. El día que vencen todavía valen.
- **Matriz de vencimientos:** suma los documentos de los conductores activos, con RR. HH. como responsable.
- **Permiso nuevo:** «Ver y gestionar conductores» (Administrador y Operaciones). Taller sigue viendo la matriz, sin los conductores.
- **Auditoría:** además de los cambios, registra quién consulta la lista o una ficha (una vez cada 15 minutos por persona) y quién abre un archivo, como pide el doc 04.

## Qué no se tocó
Clientes, usuarios y sucursales. Los documentos de las unidades funcionan igual; ahora usan el mismo componente que los conductores.

## Diferencias con los documentos y el prototipo
- La licencia no se repite en la tabla `conductor`, como pone el doc 05: su número, categoría y vencimiento viven en el documento subido. Tampoco se creó `legajo_documento` (doc 45): se usa `documento_adjunto`, que el doc 05 también prevé para la licencia.
- El prototipo separa «Conductores y personal» y «Legajo». Aquí es una sola pantalla, solo de conductores.
- MATPEL, examen médico, antecedentes, papeletas, órdenes, kilómetros y bonos figuran como «Aún no disponible».
- El prototipo dice que el bloqueo es configurable y que el examen médico también bloquea. Se siguió el doc 45 y lo decidido por la dueña: bloquean la licencia y el SCTR.

## Base de datos
Tabla nueva `conductor`, separada por empresa con las dos barreras. `documento_adjunto` gana la categoría y el enlace con el conductor. La base no acepta una licencia en una unidad ni un SOAT en un conductor. Ya está en la base local; no se borró nada. Deshacer esta migración borra los registros de documentos de conductores.

## Cómo se probó
- 164 pruebas del servidor en la base de pruebas: permisos, separación entre empresas, datos inválidos, repetidos, habilitación en los días límite, matriz, Excel y auditoría.
- Deshacer y rehacer la migración, en la base de pruebas.
- Lint, tipos y compilación.
- En Edge, con la versión compilada, sesión real y el almacén local, a 1366, 768 y 375 px. Carga, vacío, error y falta de permisos, con respuestas simuladas.
- El Excel, abierto en Excel.

## Pendiente
- **Qué categoría sirve para cada configuración vehicular.** El doc 45 da solo ejemplos y las fuentes consultadas se contradicen; la página oficial no se pudo leer. Hay que tomarlo de la norma antes de asignar conductores a viajes.
- El bloqueo al asignar, que llega con los viajes.
- El SCTR suele ser una póliza de todo el personal que se renueva cada mes (así figura en el prototipo). Resuelto el mismo día: ver `2026-12-29_sctr-para-varios.md`.
- Avisos por correo.
- Probar en un celular real y en Safari.
