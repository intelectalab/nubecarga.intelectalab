# Cotizaciones con PDF y correo (tanda 3 del Tarifario)

## Qué se pidió
Cotizaciones con PDF y envío por correo, según el boceto y las ocho reglas aprobadas.

## Qué cambió
- **Cotizaciones** (pestaña del Tarifario): lo que espera respuesta, lo que vence en 7 días, lo aceptado en el mes y la tasa de cierre. Lista con buscador, filtros, orden, páginas y Excel.
- **Nueva cotización:** calcula el precio mientras se llena, con la misma cuenta del simulador, y muestra costo y margen. Se guarda como borrador, se ve en PDF o se emite.
- **Ficha:** precio, condiciones e historial. Permite descargar el PDF, enviarlo, reenviarlo, duplicar y marcar la respuesta del cliente.
- **Datos del documento:** logo, dirección, teléfono, correo y condiciones habituales. Solo el Administrador.
- **«Crear cotización»** en el simulador ya funciona y pasa los datos.
- Emitir, descartar, enviar, aceptar, rechazar y cambiar los datos del documento quedan en Auditoría.
- En celular, una lista que abre con un orden sin columna propia dice «Orden original» en vez de «Sin elegir» (tabla compartida).

## Reglas
1. Una cotización emitida no se edita y conserva su precio. Se corrige duplicándola.
2. El número (COT-0001) es propio de cada empresa, se da al emitir y no se repite.
3. Vale 30 días, editable. Vencida ya no se envía ni se acepta: se duplica con el precio del día.
4. Un precio menor al costo avisa y pide motivo, sin bloquear.
5. Costo, margen y motivo nunca salen en el PDF ni en el correo.
6. La respuesta la marca el equipo, una sola vez. El rechazo lleva motivo de una lista.
7. Cotizan Administrador y Operaciones. Cada quien ve las de sus sucursales.
8. El correo sale desde NubeCarga y la respuesta del cliente llega a quien cotizó. Si esa persona ya no está activa, llega a quien lo envió.

## Qué no se tocó
Clientes, unidades, conductores, documentos, Rutas, superadmin y página pública.

## Diferencias con el prototipo y el boceto
- Se agregó el campo «Sucursal», necesario para la regla 7. Solo aparece si la empresa tiene sucursales para elegir.
- «Ver PDF» descarga el archivo en vez de abrirlo en otra pestaña.
- «Crear solicitud de flete» se ve deshabilitado: llega con Viajes.
- Se agregó «Descartar borrador», a pedido de la dueña. Pide confirmación, no gasta número y queda en Auditoría. No se borra de la base, pero no se puede recuperar desde la pantalla. Una emitida no se descarta.

## Base de datos
Migración `2026_12_30_200000_cotizacion`: tablas `cotizacion`, `cotizacion_envio` y `datos_documento`. Aplicada en la base local: solo agrega. Es reversible; la vuelta atrás borra las cotizaciones que haya.

Librería nueva: `dompdf` 3.1.6, sin avisos de seguridad conocidos.

## Seguridad
- Las dos barreras entre empresas en cada tabla nueva. La base impide cambiar o borrar una cotización emitida.
- El total lo calcula el servidor. Si la tarifa cambió mientras se llenaba, no se emite y se avisa.
- El PDF no abre internet ni ejecuta código, y lo escrito por usuarios sale como texto.
- El logo se revisa y se vuelve a dibujar antes de guardarlo en privado.
- Tope de correos: 30 por hora por persona y 120 por empresa.
- **Límite conocido:** quien no ve márgenes puede acercarse al costo probando precios, igual que en el simulador.

## Cómo se probó
- 411 pruebas del servidor (20 nuevas), tipos, estilo y compilación sin errores.
- Recorrido en navegador como Administrador, Operaciones y Contabilidad, en 375, 768 y 1366 px.
- El correo llegó al buzón local con su PDF. Se revisaron PDF con logo y sin logo.
- Migración deshecha y rehecha en una copia temporal: quedó idéntica.

## Pendiente
- Sin probar: correos en Gmail u Outlook reales, el Excel abierto con Excel y Operaciones con «Ver márgenes» en el navegador.
- En local, los correos salen solo con `php artisan queue:listen` en marcha.
