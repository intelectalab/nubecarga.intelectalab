# Planes, documentos legales y datos del negocio en el superadmin

**Qué se pidió:** el superadmin se quedaba corto frente a `erp-saas` y `DonGuandoCarniceria`: faltaban planes, legales y blog. Se aprobó empezar por esta tanda y mostrar lo demás como «Próximamente», con la idea de qué habrá.

## Qué cambió
- **Planes:** nombre, a quién va dirigido, qué incluye, nota, etiqueta y precio. El precio se puede mostrar u ocultar. Cada cambio es una versión nueva y las anteriores quedan a la vista.
- **Documentos legales:** términos y privacidad. Se prepara un borrador con vista previa, se publica y ya no se puede modificar; para corregir se prepara otra versión. Queda anotado si lo revisó un abogado.
- **Datos del negocio:** razón social, RUC, dirección, correo, WhatsApp y el correo que recibe las solicitudes.
- **Página pública:** lee todo eso y se actualiza en uno o dos minutos. Páginas nuevas `/terminos` y `/privacidad`; mientras no se publiquen, el pie dice «Próximamente». El formulario enlaza la política cuando existe.
- **Menú por grupos.** Con aviso «Pronto» y su explicación: Inicio, Plan de cada empresa, Blog, Libro de reclamaciones, Facturación, Cobros, Mora, Tickets de soporte, Anuncios, Acceso de soporte, Salud del sistema, Errores, Respaldos y Usuarios del equipo.
- Una dirección que no existe muestra un aviso en español; antes salía en inglés.

## Qué no se tocó
Empresas, solicitudes y auditoría funcionan igual. La auditoría suma el filtro «Página web».

## Diferencias con el prototipo
- El prototipo publica precios (S/ 220, S/ 42 y S/ 62). Se cargaron **ocultos**, porque el doc 25 pide no publicar todavía una lista cerrada. Un precio oculto no sale del servidor.
- El valor mensual estimado de las solicitudes sigue con los montos del CRM del prototipo; no sale de estos planes.

## Base de datos
Ya aplicado en la base local; solo agrega. Tablas `plan_version`, `documento_legal` y `dato_negocio`. Sin `tenant_id`: son de NubeCarga.

## Configuración
`SOLICITUDES_CORREO` y `WHATSAPP_NUMERO` ya no se usan: se llenan en «Datos del negocio».

## Seguridad
- La base misma impide cambiar un documento publicado, corregir una versión de un plan o que la página lea un borrador.
- Los textos no interpretan HTML: lo que se escriba se ve como texto.
- Si dos personas cambian el mismo plan, la segunda recibe un aviso y no pisa a la primera.
- Cada cambio de un plan, documento publicado o descartado y dato del negocio queda en la auditoría.

## Cómo se probó
- Servidor: 261 pruebas pasan, 26 nuevas. Tipos, lint y compilación limpios.
- Navegador a 375, 768 y 1366 px, contra la base de pruebas: cambiar un plan, publicar y descartar un documento, y ver el resultado en la página.

## Pendiente
- **Los textos legales son un borrador base.** Un abogado debe revisarlos y hay datos por completar («[COMPLETAR…»); con ellos pendientes el sistema no deja publicar.
- La política dice que se eliminan los datos de quien lo pida. Falta definir y construir cómo (Ley 29733).
- **No publicar la página todavía:** falta el libro de reclamaciones.
- Siguiente: blog y libro de reclamaciones; después, inicio, usuarios del equipo y plan de cada empresa.
