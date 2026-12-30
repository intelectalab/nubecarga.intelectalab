# Un SCTR para varios conductores y ventanas que se cierran con un clic fuera

**Qué se pidió:** subir la póliza una vez y marcar a quiénes cubre. Además, que las ventanas se cierren al hacer clic fuera.

## Qué cambió
- **«Subir SCTR»** en la lista de conductores: número, fechas, archivo y a quiénes cubre, con buscador y «Marcar todos». Muestra el SCTR actual de cada uno. Solo salen los activos, hasta 500 por póliza.
- Se guarda para todos los marcados o para ninguno. Si alguno ya tiene un SCTR que vence después, avisa quién es y no guarda nada.
- **Ficha:** dice a cuántos cubre la póliza. Corregirla la corrige para todos; retirarla o renovarla desde la ficha es solo para ese conductor.
- **Auditoría:** queda una línea por conductor.
- **Ventanas:** todas se cierran con un clic fuera, salvo mientras se guarda. Lo escrito sin guardar se pierde, igual que con la X. Arrastrar desde un campo hacia afuera no cierra.
- Componente compartido nuevo: `ListaParaMarcar`.

## Qué no se tocó
La subida de un SCTR para un solo conductor desde su ficha, las licencias y los documentos de unidades.

## Diferencias con el prototipo
El prototipo muestra el SCTR como un documento de la empresa, «Todo el personal». Aquí se indica a quién cubre, porque de eso depende que cada conductor esté habilitado.

## Base de datos
Varios registros de SCTR pueden compartir un archivo; los demás documentos siguen con uno propio. Ya está en la base local y no se borró nada. Deshacer la migración funciona si no hay pólizas compartidas; si las hay, la base se niega para no perder datos.

## Cómo se probó
- 166 pruebas del servidor: permisos, otra empresa, inactivos, repetidos, fechas, archivo inválido, corrección y retiro.
- Deshacer y rehacer la migración, en la base de pruebas.
- Lint, tipos y compilación.
- En Edge, a 1366, 768 y 375 px. La subida completa se hizo en computadora; en tableta y celular se revisó la ventana y el marcado.

## Pendiente
- Retirar una póliza a todos a la vez: hoy es conductor por conductor.
- Probar en un celular real y en Safari.
