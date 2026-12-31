# Programación semanal y viajes con terceros (tanda 3 de Viajes)

## Qué se pidió
Programar la última tanda de Viajes, sin boceto: un tablero con las unidades y los días para reprogramar arrastrando, y los viajes que hace un transportista contratado.

## Qué cambió
- **Programación** (menú Operación, antes de Órdenes de viaje, como en el prototipo): cada unidad con sus viajes por día. Muestra cuántas unidades están libres hoy, qué sale hoy y qué no tiene guía, documentos por vencer de unidades y conductores, y lo que falta programar.
- **Mover una orden:** se arrastra a otro día o unidad, o se usa el botón «Mover», que también sirve en celular. Nada se guarda al soltar: una ventana muestra cómo quedaría, qué lo impide y si cambia el flete.
- **Programar arrastrando:** una solicitud o un borrador se suelta en una unidad y un día, y se abre la orden con esos datos.
- **Transportistas** (pestaña de Órdenes de viaje): RUC, razón social, contacto y estado; lista con buscador, filtro, orden, páginas y Excel. Cuenta sus viajes y los que ya descargaron sin comprobante.
- **Orden de viaje:** «Quién hace el viaje» permite elegir flota propia o un transportista, con el tipo de unidad y cuánto se le paga. La ficha muestra el pago, el margen y el comprobante. La lista filtra por flota propia o terceros.

## Reglas
1. Solo se mueven órdenes programadas que no salieron y van con flota propia. Se conserva la duración.
2. Mover exige lo mismo que programar: unidad y conductor libres, licencia y SCTR vigentes, carga y precio. Si el precio cambió respecto de lo que se vio, no se guarda.
3. Un viaje de tercero no ocupa unidad ni conductor propios, no lleva odómetro ni cambio de conductor, y también necesita guía o motivo para salir.
4. Margen con tercero = flete sin IGV menos lo que se le paga. Si no deja ganancia, avisa pero no bloquea.
5. El pago y el comprobante se pueden corregir hasta que el viaje se cierre.
6. Un RUC no se repite en la empresa. Un transportista no se borra: se desactiva.
7. Cuánto se le paga lo ve quien programa viajes o quien ve márgenes. El margen, solo quien ve márgenes.

## Qué no se tocó
Clientes, unidades, conductores, Tarifario, superadmin y página pública.

## Diferencias con el prototipo
- La semana va de lunes a domingo; el prototipo llega al viernes.
- Una unidad con SOAT u otro documento vencido se muestra con su aviso, pero se puede usar: se decidió que solo la licencia y el SCTR bloquean.
- «En taller» dice «próximamente»: falta Mantenimiento.
- «Transportistas» no está en ese lugar del prototipo, que solo tiene su liquidación en Dinero. Se puso como pestaña, sin agregarlo al menú.
- Las unidades sin SOAT, revisión técnica o habilitación registrados también se avisan.

## Base de datos
Migración `2026_12_30_240000_viaje_tercero`: tabla `tercero_transportista`; en `viaje`, la modalidad, el tercero, su costo y su comprobante; en `incidencia`, la unidad y el conductor pueden faltar si es de un tercero. Aplicada en la base local: solo agrega. La vuelta atrás borra los transportistas y se detiene, sin cambiar nada, si ya hay viajes de terceros programados.

## Seguridad
- Las dos barreras entre empresas en la tabla nueva, y llaves que incluyen la empresa.
- Un viaje de otra sucursal aparece como «Ocupada en otra sucursal», sin decir cuál es.
- Las reglas y los permisos se comprueban en el servidor al revisar y al guardar. Todo cambio queda en Auditoría.

## Cómo se probó
- 495 pruebas del servidor (14 nuevas), tipos, estilo y compilación.
- Recorrido en navegador como Administrador, Operaciones y Contabilidad, arrastrando de verdad, en 375, 768 y 1366 px.
- Migración deshecha y rehecha en la base de prueba vacía.

## Pendiente
- Documentos, adelantos, detracción y liquidación del transportista: con el módulo de Dinero.
- Sin probar: el Excel abierto con Excel, un celular real y dos personas moviendo la misma orden a la vez en el navegador.
