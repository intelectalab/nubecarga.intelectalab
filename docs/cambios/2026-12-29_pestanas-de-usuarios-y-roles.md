# Pestañas en Usuarios y roles

**Qué se pidió:** que Sucursales no sea un módulo del menú, porque el prototipo no la tiene, y que la matriz de permisos también sea una pestaña.

## Qué cambió
- «Usuarios y roles» tiene tres pestañas: Usuarios, Matriz de permisos y Sucursales.
- Cada pestaña tiene su dirección: sirven «Atrás», recargar y los enlaces. `/panel/sucursales` lleva a la pestaña nueva.
- «Sucursales» sale del menú. La pestaña la ven solo los administradores.
- Componente compartido nuevo: `Pestanas`.

## Qué no se tocó
La API, los permisos, la base de datos ni las funciones de cada pantalla. «Revocación de accesos» y «Reglas que el sistema impone» siguen en Usuarios. Rutas sigue en el menú hasta que exista «Tarifario y cotizador».

## Diferencias con el prototipo
El prototipo muestra la matriz debajo de los usuarios, sin pestañas, y no tiene pantalla de sucursales; las piden los docs 04, 05 y 24.

## Cómo se probó
Lint, tipos y compilación. En Edge, a 1366, 768 y 375 px, con sesión real. El guardado de un permiso y las personas con menos permisos se probaron con respuestas simuladas.

## Pendiente
Probar en un celular real y en Safari.
