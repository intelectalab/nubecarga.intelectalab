# Documentos de cada unidad y matriz de vencimientos

**Qué se pidió:** subir los documentos en la ficha de cada unidad y ver en un solo lugar todo lo que vence.

## Qué cambió
- **Documentos en la ficha de la unidad:** tracto y camión llevan SOAT, revisión técnica (CITV), habilitación MTC, tarjeta de propiedad y póliza; la carreta, solo revisión técnica, habilitación y tarjeta de propiedad (doc 06). Se pueden subir, ver, corregir, renovar y retirar.
- **Historial:** al renovar o retirar, el anterior se archiva con su archivo. Nada se borra. No se puede renovar con una fecha anterior a la que está en uso.
- **Matriz** (Cumplimiento > Matriz de vencimientos): buscador, filtros por unidad, documento, plazo (30, 60 y 90 días) y estado, orden, paginación y Excel.
- **Estados:** próximo de 30 a 8 días, crítico con 7 o menos, vencido desde el día siguiente. Los días se cuentan con la fecha de Lima.
- **Permisos:** quien ve las unidades ve sus documentos; quien las gestiona, los sube. No hay permisos nuevos.
- **Auditoría:** subir, renovar, corregir, retirar y exportar, en palabras y con su propio filtro. Ver un archivo no se registra.
- **Componentes compartidos:** campo para elegir archivo, y fechas sin hora en el Excel.

## Seguridad
- Solo PDF, JPG y PNG de hasta 10 MB. El tipo se comprueba por el contenido, no por el nombre.
- Archivos privados, con nombre interno al azar en la carpeta de cada empresa. Se abren con un enlace firmado que dura 2 minutos.
- La protección contra envíos desde otras páginas no cubría los formularios con archivos. Ahora exige una cabecera propia (`SoloMismoSitio`).
- Si el archivo no se guarda, no se registra nada; si falla el registro, el archivo se descarta.

## Qué no se tocó
Clientes, usuarios y sucursales. Un documento vencido todavía no bloquea nada.

## Diferencias con el prototipo
- El doc 41 y el prototipo se contradicen: la tabla pone crítico con 7 días o menos, y el ejemplo marca crítico un SOAT a 9 días. Se usó 7.
- «Alertas enviadas hoy», conductores y empresa figuran como «Aún no disponible».
- No se hizo la pantalla «Documentos» con el repositorio por cliente.
- El plazo del filtro no incluye lo ya vencido, que se ve en su indicador y con el filtro de estado.

## Base de datos
Una tabla nueva, `documento_adjunto`, separada por empresa con las dos barreras. Ya está en la base local; no se borró nada.

La matriz se calcula con una consulta sobre esa tabla. La vista `vencimiento` del doc 41 se verá cuando existan conductores y empresa. `alerta` y `regla_alerta_vencimiento` no se crearon.

## Cómo se probó
- 145 pruebas del servidor en la base de pruebas: permisos, separación entre empresas, archivos falsos, dañados o grandes, renovación, días límite, cambio de día en Lima, Excel y auditoría.
- Lint, tipos y compilación.
- En Edge, con la versión compilada, sesión real y el almacén local, a 1366, 768 y 375 px. Carga, vacío, error y falta de permisos, con respuestas simuladas.
- El enlace sin firma o con la firma alterada no abre el archivo.
- El Excel, abierto en Excel.

## Pendiente
- Avisos por correo a los 30, 15 y 3 días.
- Licencia y SCTR, con Conductores; documentos de la empresa.
- Los archivos no pasan por un antivirus.
- Producción: el servidor debe aceptar envíos de más de 10 MB.
- Probar en un celular real y en Safari.
