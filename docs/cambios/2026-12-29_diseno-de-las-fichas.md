# Diseño de las fichas

**Qué se pidió:** mejorar el diseño de las fichas de clientes, unidades, conductores y rutas, sin quitar datos. El boceto se aprobó antes.

## Qué cambió
- **Encabezado:** ícono junto al nombre, con su documento o descripción, el estado y los botones.
- **Datos:** en columnas, con cada dato debajo de su nombre. En clientes, el contacto comparte la tarjeta; en rutas, la tabla del MTC.
- **Lo que aún no existe:** una fila de cifras, con el aviso dicho una sola vez.
- En celular, los datos van uno debajo de otro.
- Componentes compartidos: `EncabezadoDeFicha`, `TarjetaDeDatos` (ahora por grupos) y `TarjetaPendiente`.

## Qué no se tocó
La API, la base de datos, los permisos, el funcionamiento de los documentos adjuntos (solo el color de su título) ni las ventanas de edición.

## Cómo se probó
- En el navegador, a 375, 768 y 1366 px, con datos de prueba: las cuatro fichas conservan todos sus datos, caben y no se cortan.
- Con un nombre, una dirección y un correo muy largos, usando respuestas simuladas.
- Lint, tipos y compilación.

## Pendiente
Probar en un celular real y en Safari.
