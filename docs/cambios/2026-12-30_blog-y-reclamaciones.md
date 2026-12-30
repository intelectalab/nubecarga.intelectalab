# Blog y libro de reclamaciones

**Qué se pidió:** el blog y el libro de reclamaciones, con su gestión en el superadmin y sus páginas públicas. Durante el trabajo se pidió además mostrar los precios y el WhatsApp en la página, aunque el número sea de prueba.

## Qué cambió
- **Blog en el superadmin:** lista con filtros y Excel, editor con vista previa, imagen de portada, publicar ahora o en una fecha, quitar de la página, archivar y restaurar.
- **Blog en la página:** `/blog`, una dirección por artículo y los tres últimos en la portada. Mientras no haya ninguno publicado, la portada sigue mostrando los temas con «Próximamente».
- **Libro de reclamaciones en la página:** `/libro-de-reclamaciones`, con aviso visible en el pie. Al registrar da el número, muestra la hoja para imprimir y envía una copia al correo de la persona.
- **Libro en el superadmin:** hojas por responder, fuera de plazo y respondidas, con los días hábiles que quedan. La respuesta sale por correo y no se puede cambiar.
- **Precios visibles** en la página: S/ 220 al mes, S/ 42 y S/ 62 por vehículo activo al mes.
- Los textos publicados admiten negrita y frases destacadas.

## Qué no se tocó
Empresas, solicitudes, planes y documentos legales funcionan igual. La auditoría suma el filtro «Libro de reclamaciones».

## Diferencias con el prototipo
- Los tres artículos completos del prototipo entraron como **borradores**. Las otras tres tarjetas no se cargaron: el prototipo solo tiene su título.
- El cierre de cada artículo no dice que NubeCarga ya calcula la detracción o emite guías, porque eso está en construcción.

## Base de datos
Ya aplicado en la base local; solo agrega. Tablas `blog_articulo`, `reclamacion` y `reclamacion_contador`, y una versión nueva de cada plan con el precio visible. Sin `tenant_id`: son de NubeCarga. En la base local se puso el WhatsApp de prueba 51 900 000 000.

## Seguridad
- La base no deja que la página lea el libro ni un artículo sin publicar. Tampoco deja cambiar o borrar una hoja.
- Las imágenes se vuelven a dibujar: pierden sus datos ocultos, como el lugar donde se tomaron.
- La auditoría guarda el número de la hoja, no los datos de la persona.
- Los dos formularios públicos tienen límite de envíos y trampa para robots.

## La norma
Se leyeron el D.S. 011-2011-PCM y sus cambios de 2014 (006-2014-PCM) y 2022 (101-2022-PCM): datos de la hoja, numeración, código, copia por correo, aviso en la página de inicio y 15 días hábiles para reclamos y quejas.
**No se pudieron leer** el formato de la hoja de 2022 (Anexo I) ni el del aviso para páginas web (Anexo III): están como imagen. Tampoco se buscaron cambios posteriores a 2022.
El plazo no descuenta feriados: la fecha puede caer antes de la legal, nunca después.

## Cómo se probó
- Servidor: 291 pruebas pasan, 30 nuevas. Tipos, lint y compilación limpios.
- Navegador a 375, 768 y 1366 px, contra la base de pruebas: escribir, programar, publicar, quitar y archivar un artículo con imagen; registrar una hoja, imprimirla y responderla. Los correos llegaron al buzón local.
- **Sin probar:** correos en Gmail u Outlook reales.

## Pendiente
- Un abogado debe comparar la hoja y el aviso con los anexos oficiales.
- Revisar los tres artículos antes de publicarlos: citan normas y montos que no se comprobaron.
- Cambiar el WhatsApp de prueba por el real, y completar la dirección, el correo público y el correo de avisos. **Sin correo de avisos nadie se entera de que llegó un reclamo**, salvo que entre al superadmin.
- Si hay un local de atención, la norma pide además un libro físico de respaldo.
- Siguiente: inicio, usuarios del equipo y plan de cada empresa.
