# Desplegables

**Qué se pidió:** que los desplegables se vean mejor y que lleven buscador cuando tienen muchas opciones.

## Qué cambió
En el componente compartido `Selector`, así que vale para todos los filtros y formularios:
- La lista tiene el diseño de NubeCarga: esquinas suaves, la opción elegida con un visto y la señalada en celeste.
- **Con más de 10 opciones aparece un buscador**, que no distingue tildes ni mayúsculas. Por ejemplo, departamentos, provincias y distritos.
- La lista se abre hacia arriba si abajo no hay espacio, y no se corta dentro de las ventanas.
- El filtro no cambia de ancho al elegir otra opción.
- Se maneja con el teclado: flechas, Enter, Esc, Tab y letras. Esc o un clic afuera cierran la lista sin cerrar la ventana.
- En celular el buscador no se enfoca solo, para que el teclado no tape la lista.

## Qué no se tocó
La API, la base de datos, las opciones ni lo que hace cada filtro.

## Cómo se probó
Lint, tipos y compilación. En Edge, a 1366, 768 y 375 px, con sesión real: filtros de usuarios, rutas y vencimientos; las ventanas de clientes, unidades, conductores, usuarios y rutas; buscar, elegir, opciones bloqueadas, filtro recordado y teclado.

## Pendiente
Probar en un celular real y en Safari, y con un lector de pantalla.
