# Tablas y paginación

**Qué se pidió:** que las tablas y la paginación se parezcan a las de gestioncarnica o erp-saas.

## Qué cambió
En los componentes compartidos, así que vale para todas las listas:
- **Paginación:** «Mostrando 121 a 140 de 240 clientes», filas por página, páginas numeradas y botones de primera, anterior, siguiente y última. En celular se ve «Página 2 de 12» con anterior y siguiente, porque los números no entran.
- **Tabla:** flechas de orden dibujadas, la fila se resalta al pasar el cursor, barras grises mientras carga y un ícono cuando no hay datos.
- **Celular y tableta:** cada fila es una ficha separada, con su primer dato como título.
- **Buscador:** con lupa.

## Diferencias con esos proyectos
Se conservan los colores de NubeCarga y las esquinas de 4 px de sus botones. No se copiaron las casillas para marcar filas, la edición dentro de la tabla ni mover columnas: son funciones, no diseño.

## Qué no se tocó
La API, la base de datos, los filtros, el orden y el Excel.

## Cómo se probó
Lint, tipos y compilación. En Edge, a 1366, 768 y 375 px, con sesión real en las ocho listas y la matriz de permisos. Las páginas numeradas se probaron con 240 filas simuladas.

## Pendiente
Probar en un celular real y en Safari.
