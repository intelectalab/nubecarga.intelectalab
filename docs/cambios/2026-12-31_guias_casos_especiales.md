# Guías: documentos de la carga, guías por evento y bajas (tanda 3)

## Qué se pidió

Anotar los documentos que sustentan la carga, atender la guía por evento cuando algo cambia en camino y registrar la anulación de una guía real. Sin boceto, en la rama local `base/guias`.

## Qué cambió

**Documentos de la carga.** En la ficha de la orden y en la página de la guía se anotan las guías del remitente (una o varias), factura, boleta, declaración de aduanas, cita del puerto y otros del catálogo de SUNAT. Sin la guía del remitente no se emite; la salida es marcar «el remitente no está obligado» y anotar el comprobante que sustenta la carga. La cita del puerto o el manifiesto no bastan. Al emitir quedan congelados en la guía.

**Datos del transportista.** El registro del MTC se escribe una vez para toda la empresa. La habilitación de unidad y carreta se lee de sus documentos. Si faltan, avisa y deja emitir, porque depende del tipo de vehículo. Quién paga el flete se deduce: el cliente, cuando el remitente es otro.

**Guía por evento.** Al cambiar de conductor en un viaje con guía aceptada se crea sola la tarea pendiente, con los datos listos para copiar en SUNAT. El cambio de unidad o de punto de llegada se registra a mano y no modifica la orden. La alerta sigue en la ficha y en «Por atender» hasta anotar el número o indicar por qué no corresponde. El número se puede corregir.

**Anulación.** NubeCarga dice si procede y guarda fecha y motivo de la baja hecha en SUNAT:
- antes de salir: sí, y la orden queda libre;
- en camino: solo si cambia quién recibe. La orden toma el nuevo destinatario y dirección, y pide otra guía para seguir;
- con una guía por evento emitida, o ya descargado: no.

También se corrigió la numeración del emisor de prueba, que tomaba en cuenta el número de las guías por evento.

## Qué no se tocó

La unidad de la orden al hacer un transbordo, el flete al cambiar la dirección de entrega en camino, y la guía del remitente (tanda 4).

## Diferencias con el prototipo y la documentación

- El doc 05 nombra una tabla `guia_documento_relacionado`. Los documentos se guardan en la orden (`viaje.documentos_relacionados`) y se copian en el contenido de la guía al emitir, porque se anotan antes de que la guía exista.
- Evento y baja no se envían desde NubeCarga: SUNAT solo los admite con Clave SOL (R.S. 123-2022 y 108-2026).

## Base de datos

`2026_12_31_100000_guia_casos_especiales`: solo agrega columnas a `viaje`, `datos_documento` y `guia_remision`, un índice y las reglas que impiden reescribir un evento. Reversible, salvo que haya guías por evento reales: entonces se detiene. Aplicada en la base local.

## Cómo se probó

- 523 pruebas automáticas (5861 comprobaciones), tipos, estilo y compilación. Incluyen otra empresa, otra sucursal y personas sin permiso.
- Migración aplicada, revertida y vuelta a aplicar en la base de prueba.
- Navegador con administrador, operaciones y contabilidad; 375, 768 y 1366 px sin desborde. Después de ese recorrido se corrigieron tres detalles (un punto repetido, la fecha de una guía por emitir y la numeración de prueba), comprobados con las pruebas y la compilación, no con otro recorrido.

## Qué queda pendiente

- Sin probar: emisión real por GestorPro360 y un trámite real de evento o baja en SUNAT.
- Que un contador valide: qué comprobantes sustentan la carga, cuándo es obligatorio el registro del MTC, y qué punto de partida lleva la guía nueva tras una baja en camino (hoy conserva el original).
- Si el conductor cambia mientras la guía sigue en espera, no se crea la tarea de guía por evento.
- Tanda 4: guía del remitente.
