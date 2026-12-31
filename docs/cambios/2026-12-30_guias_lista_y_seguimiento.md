# Guías: lista, seguimiento y descargas (tanda 2)

## Qué se pidió

Una pantalla con todas las guías de remisión, el seguimiento de las que esperan o fueron rechazadas, y la descarga de sus archivos. Sin boceto, en la rama local `base/guias`.

## Qué cambió

- **Pantalla «Guías de remisión»** (`/panel/guias`), en el grupo Cumplimiento del menú, como en el prototipo. La ve quien puede emitir guías.
- **Cuatro cifras:** aceptadas este mes, viajes que salen hoy (o ya debían salir) sin emitir, en espera y rechazadas en los últimos 30 días. Las de prueba y las reales nunca se suman.
- **«Por atender»:** un aviso por viaje, lo más urgente primero. Avisa si va en camino sin guía aceptada, si sale hoy sin ella, si fue rechazada y no se emitió otra, o si lleva más de 10 minutos en espera (`minutos_de_alerta` en `config/guias.php`). Se quita cuando la guía es aceptada.
- **Lista:** buscador, filtros por cliente, unidad, estado y fecha, orden, páginas y Excel.
- **Reintentar ahora:** en la lista y en la guía. No reemplaza al reintento automático ni duplica la guía.
- **Descargas:** PDF, XML y constancia (CDR) de cada guía, y «Descargar XML y CDR» para las aceptadas que muestra la lista, hasta 100 por vez. Una guía sin aceptar no se descarga ni se imprime.
- **Órdenes de viaje:** funciona el filtro de guía, que decía «próximamente», y se quitó la nota que decía que no se podían emitir guías.
- **Auditoría:** queda quién reintentó y quién descargó.
- El emisor de prueba que «no responde» ahora responde al tercer intento, para ver también la recuperación.

## Qué se cuidó

- Cada persona ve solo las guías de los viajes de su empresa y de sus sucursales, también al descargar y reintentar.
- Los archivos se guardan en el almacenamiento privado al aceptarse la guía, una sola vez: la base impide reemplazarlos.
- Una guía de prueba nunca se envía al emisor real, aunque haya quedado en espera al cambiar de emisor.
- Los archivos de prueba dicen «PRUEBA, sin validez» y no imitan el formato de SUNAT.

## Base de datos

`2026_12_30_260000_guia_archivos.php`: agrega `guia_remision.ruta_pdf` y permite anotar los archivos después de aceptada, una vez cada uno. Aplicada en la base local; no borra nada.

## Diferencias con el prototipo

- Se agregan «Por atender», los filtros, el reintento y el PDF.
- Las cifras cuentan solo guías del transportista: la del remitente va en la tanda 3.
- El prototipo dice que el viaje no se bloquea; por decisión de la dueña, en espera solo sale con motivo.

## Qué no se tocó

Preparar y emitir la guía, los precios y el tablero semanal.

## Cómo se probó

- 514 pruebas automáticas del servidor pasaron, cinco nuevas de esta tanda. Tipos, estilo y compilación de la web, bien.
- En el navegador con Administrador, Operaciones y Contabilidad: cifras, avisos, filtros, reintento, bloqueo de descarga y los archivos bajados. Sin desborde en 375 y 768 px.
- El cambio en la base se deshizo y se rehízo en la base de prueba.
- **No se pudo probar:** archivos reales de GestorPro360, la cola funcionando durante horas ni un celular real.

## Pendiente

- Tanda 3: guía del remitente, por evento, documentos relacionados y anulación real.
- Conexión con GestorPro360: qué formato tienen sus archivos (la constancia puede venir comprimida) y cuánto tiempo hay que conservarlos.
- Los avisos se ven en pantalla; por correo todavía no se envían.
