# Guías de remisión: preparar y emitir (tanda 1)

## Qué se pidió
Programar, sin boceto, la primera tanda de guías de remisión electrónicas: completar la orden, revisar la guía sin volver a escribir y emitirla con un emisor simulado. La conexión con GestorPro360 queda para después.

## Qué cambió
- **Orden de viaje:** quién envía la carga, quién la recibe (el cliente u otro, con su RUC o DNI y nombre) y cuántos bultos son. Se puede programar sin esto; la guía lo exige, salvo los bultos. Si la carga se declaró en paletas o bultos, no se pregunta otra vez.
- **Guía de la orden** (se abre desde la ficha): muestra todo ya lleno, dice arriba lo que falta y da el resultado en la misma página: aceptada con su número, rechazada con código y motivo, o en espera si el servicio no responde. Debajo, todas las guías que tuvo la orden.
- **Reintentos:** una guía en espera se vuelve a enviar sola hasta tener respuesta, sin emitirse dos veces.
- **Ficha de la orden:** tarjeta «Guía de remisión» con su estado, y aviso si la rechazaron o si la unidad salió con la guía en espera.
- **Registrar salida:** si la guía está aceptada, toma su número sola.
- **Lista y programación semanal:** muestran si la guía está en espera o rechazada, y una orden con guía aceptada ya no figura como «sale sin guía».
- **Auditoría:** envíos, respuestas, intentos sin respuesta y anulaciones, con su propio filtro.

## Reglas
1. Se emite antes de salir, con flota propia y la orden programada. Si la fecha de salida ya pasó, primero se corrige.
2. En espera no ampara el traslado: solo sale si alguien con permiso para emitir guías escribe el motivo.
3. Con una guía en espera o aceptada, la orden no se edita, mueve ni anula. Primero se anula la guía.
4. Un rechazo no se corrige: se arregla la orden y se emite otra. El número rechazado se pierde.
5. Se conserva el número escrito a mano, para guías emitidas en otro sistema.
6. Si el viaje lo hace un transportista contratado, solo se anota el número de su guía.
7. El número lo pone el emisor, nunca NubeCarga.

## Emisor simulado
Responde lo que se elija (acepta, rechaza o no responde). Usa la serie `PRUE`, que no existe en SUNAT, y la pantalla dice «PRUEBA, sin validez». No envía nada fuera y nunca funciona en producción. Se elige con `GUIAS_EMISOR`.

## Qué no se tocó
Tarifario, clientes, unidades, conductores, superadmin y página pública.

## Diferencias con el prototipo
- La guía se revisa en su propia página, abierta desde la orden. El listado «Guías» del menú, con sus indicadores, va en la tanda 2.
- Tampoco están todavía la descarga y la impresión (tanda 2; solo se permitirán con la guía aceptada) ni los documentos relacionados (tanda 3).
- Se agregó anular, solo para guías de prueba: sin eso, una orden con guía de prueba no se podría corregir. Anular una de verdad exige avisar a SUNAT y va en la tanda 3.

## Base de datos
Migración `2026_12_30_250000_guia_remision`: tabla `guia_remision` y, en `viaje`, remitente, destinatario y bultos. Solo agrega. La vuelta atrás borra esos datos y las guías de prueba, y se detiene si hay una guía emitida de verdad.

## Seguridad
- Las dos barreras entre empresas en la tabla nueva, llaves que incluyen la empresa y respeto de la sucursal.
- Emitir y anular exigen su permiso en el servidor.
- La base impide cambiar o borrar lo emitido, y tener dos guías vigentes para una orden.
- Se emite exactamente lo revisado: si la orden cambió mientras tanto, se pide revisar otra vez.

## Cómo se probó
- 509 pruebas del servidor (14 nuevas), tipos, estilo y compilación. Después se corrigieron cuatro textos y se repitieron las de guías y seguimiento, los tipos, el estilo y la compilación.
- Recorrido en navegador como Administrador, Operaciones y Contabilidad: aceptada, rechazada y vuelta a emitir, en espera, anulada y salida con su guía; en 375, 768 y 1366 px.
- Migración deshecha y rehecha en la base de prueba, y comprobado que se niega a borrar guías emitidas de verdad.
- Sin probar: la conexión real, los reintentos con el programa de tareas encendido (se probó cada intento por separado), dos personas emitiendo a la vez y un celular real.

## Pendiente
- Tandas 2 (seguimiento) y 3 (casos especiales).
- Conexión con GestorPro360: su documentación no detalla los campos de la guía ni cómo se anula.
- Confirmar la lista de campos con el manual oficial de SUNAT.
- Consultar con el contador quién emite la guía cuando el viaje lo hace un tercero.
- Los reintentos necesitan que el programa de tareas en segundo plano esté encendido.
