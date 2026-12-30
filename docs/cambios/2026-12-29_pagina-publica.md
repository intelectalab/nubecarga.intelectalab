# Página pública y formulario de demostración

**Qué se pidió:** hacer primero la landing (doc 25), con su formulario. El superadmin y el Tarifario quedan para después.

## Qué cambió
- La dirección principal muestra la página pública. Antes mostraba el estado de los servicios de esta computadora.
- **Formulario:** guarda la solicitud con su consentimiento (texto, fecha y conexión) y avisa por correo al equipo comercial.
- **Chat:** respuestas preparadas; dice que son automáticas y deriva al formulario o a WhatsApp.
- **Pie:** el estado del servicio es real y se consulta como mucho una vez por minuto.
- Componente compartido nuevo: `AreaDeTexto`. `Boton` tiene un tono rojo, solo para la página pública.

## Diferencias con el prototipo
- Cada función que no existe dice «Próximamente». Al terminar un módulo se quita su marca en `sitio/contenido.ts`.
- Sin las cifras «+70 empresas», «4,180 GRE», «99.8 %» ni «4.8, 37 opiniones». Logos y testimonios llevan «Ejemplo».
- Planes sin montos, como pide el doc 25. «El más contratado» pasó a «Para flota con despacho».
- Los enlaces a la demostración pública no están: esa demostración no existe. El video tampoco; se dice.
- El consentimiento es una casilla que la persona marca, no un texto bajo el botón.
- Se quitaron frases sobre la competencia que no se pueden demostrar.
- Tema claro único, como el prototipo; el doc 25 menciona también uno oscuro.

## Base de datos
Tabla nueva `solicitud_demo`, ya en la base local. **No lleva `tenant_id`:** son contactos de NubeCarga, no de un cliente. El doc 25 habla de un `tenant_id` interno; se cambió por una barrera más fuerte: el sistema solo puede agregar solicitudes, no leerlas. Las leerá el superadmin con su propio acceso. Hasta entonces se ven por el correo de aviso.

La auditoría es la propia solicitud, que no se puede cambiar. `log_auditoria` exige una empresa.

## Configuración
**Desde el 30/12/2026 ambos datos se llenan en el superadmin, en «Datos del negocio», y estas variables ya no se usan.**
- `SOLICITUDES_CORREO` (backend): quién recibe el aviso. Vacío, la solicitud se guarda y nadie se entera.
- `WHATSAPP_NUMERO` (frontend): vacío, no se muestra WhatsApp. Debe ser el mismo al compilar y al encender.

## Seguridad
Límite de 10 envíos por hora por conexión y 300 en total, trampa para robots, y nada de lo escrito se ejecuta en la página ni en el correo.

## Cómo se probó
- 207 pruebas del servidor, 17 nuevas. Lint, tipos y compilación.
- En el navegador, a 375, 768 y 1366 px: enlaces, menú, chat, errores del formulario, envío real y envío sin internet.
- El plazo del 28/02/2027 se contrastó con la página de SUNAT.

## Pendiente
- Número de WhatsApp y correo comercial.
- **No publicar todavía:** faltan libro de reclamaciones, privacidad y términos, revisados por un abogado.
- Entradas del blog, ícono de la pestaña, celular real y Safari.
- Después del 28/02/2027, cambiar el aviso rojo, la primera pregunta y el título del formulario.
- En la base local quedó una solicitud de prueba.
