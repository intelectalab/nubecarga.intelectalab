# Volver al orden original de una lista

**Qué se pidió:** poder volver al orden original después de ordenar una columna con las flechas.

## Qué cambió
- En todas las listas, el primer clic en una columna ordena de menor a mayor, el segundo al revés y el tercero vuelve al orden original.
- La columna que ya viene ordenada al abrir la lista alterna entre sus dos sentidos; uno de ellos es el original.
- Al pasar el cursor por el título, se lee qué hará el siguiente clic.
- En celular y tableta, la lista desplegable marca cuál es el «(orden original)».

Está en la tabla compartida (`Tabla`, `Listado` y `useLista`): las listas nuevas lo tendrán sin hacer nada más.

## Qué no se tocó
La API, los filtros, la paginación y el Excel. «Limpiar filtros» sigue sin cambiar el orden.

## Base de datos
Sin cambios.

## Cómo se probó
- Lint, tipos y compilación.
- En Edge, con la versión compilada, en Usuarios, Sucursales y Auditoría a 1366, 768 y 375 px, también después de recargar. La API se simuló con datos que obedecen el orden pedido.
- Las pruebas del servidor de usuarios, sucursales y auditoría pasaron (22), contra la base de pruebas.

## Pendiente
Probarlo en un celular real y en Safari.
