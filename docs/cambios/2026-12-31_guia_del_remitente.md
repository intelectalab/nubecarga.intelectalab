# Guías: carga propia y guía del remitente (tanda 4)

## Qué se pidió

Que la empresa pueda trasladar su propia carga y emitir la guía del remitente, en la rama local `base/guias`. Con esto termina Guías, salvo la conexión con GestorPro360.

## Qué cambió

**Orden de carga propia.** Al crear una orden se elige de quién es la carga: de un cliente o de su empresa. La propia no lleva cliente ni flete. Unidad, conductor, documentos, permisos y programación funcionan igual.

**Motivo del traslado.** Venta, compra, entre locales de la empresa y otros. Cada uno pide lo suyo:
- venta: quién compró;
- compra: a quién se le compró; la empresa figura como quien recibe;
- entre locales: de cuál sale y a cuál llega, con su código de SUNAT; las direcciones se proponen solas;
- otros: cuál es el motivo.

**Guía del remitente.** Usa la misma pantalla que la del transportista y se llena desde la orden. Si falta algo que el motivo exige, dice qué y dónde se registra. En venta y compra avisa si no se anotó el comprobante, sin impedir la emisión. No lleva registro ni habilitaciones del MTC, que son del transporte para terceros. Espera, rechazo, reintento, descargas, control de salida, guía por evento y anulación funcionan igual.

**Anulación en camino.** Al cambiar quién recibe también cambia el motivo: se elige venta u otros, y la guía siguiente sale con los datos nuevos.

**Listas.** Guías se filtra por tipo y Órdenes por «Carga propia».

**Sucursales.** Nuevo código de SUNAT de 4 números (0000 es el domicilio fiscal). Es opcional: solo hace falta para emitir la guía de un traslado entre locales.

## Qué no se tocó

Las órdenes de clientes y la guía del transportista. NubeCarga no emite la guía del remitente en nombre de un cliente: se sigue anotando.

## Diferencias con el prototipo y la documentación

- El prototipo de la página pública dice que las dos guías salen «desde el mismo viaje». Con carga propia sale solo la del remitente; con carga de un cliente, solo la del transportista. Conviene precisar ese texto.
- Faltan motivos del catálogo 20 de SUNAT: importación, exportación, consignación, devolución y los demás. «Otros» no los reemplaza.

## Base de datos

`2026_12_31_120000_carga_propia`: agrega columnas a `viaje` y `sucursal`, deja `viaje.cliente_id` opcional solo con carga propia y pone las reglas de cada motivo en la base. Reversible, salvo que ya haya órdenes de carga propia: entonces se detiene.

## Cómo se probó

- 541 pruebas automáticas (una se agregó después de la corrida completa de 540 y se corrió con las de su grupo), tipos, estilo y compilación. Incluyen otra empresa, otra sucursal y personas sin permiso.
- Migración aplicada, revertida y vuelta a aplicar en la base de prueba; con órdenes de carga propia se niega a deshacerse. Aplicada en la base local.
- Navegador con administrador (operaciones y contabilidad solo abrieron la ficha), a 375, 768 y 1366 px sin desborde. Venta y compra se vieron en el formulario; se emitieron una guía entre locales, una de «otros» y una de venta tras la baja en camino. Después se precisó un texto del formulario, sin otro recorrido.

## Qué queda pendiente

- Sin probar: emisión real por GestorPro360.
- Que un contador valide los motivos que usa la empresa y qué documento acompaña a cada uno.
- Carga propia con un transportista contratado.
- Si el conductor cambia mientras la guía sigue en espera, no se crea la tarea de guía por evento (viene de la tanda 3).
