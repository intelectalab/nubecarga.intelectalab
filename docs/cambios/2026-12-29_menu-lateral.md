# Menú lateral

**Qué se pidió:** un menú lateral que se pliegue con un botón de hamburguesa y muestre el nombre de cada ícono, con los colores del prototipo. El diseño se aprobó antes de conectarlo.

## Qué cambió
- En computadora, la hamburguesa pliega el menú a íconos. Se recuerda en ese navegador.
- Plegado, el nombre aparece al pasar el cursor o al llegar con el teclado. Al pulsar un grupo, sus pantallas se abren al lado.
- Las pantallas van dentro de grupos que se abren y cierran. El de la pantalla actual aparece abierto.
- En celular y tableta, el menú se abre encima de la pantalla. Se cierra al elegir, al tocar fuera, con Esc o con la X.
- Plegar, abrir un grupo y abrir o cerrar el menú de celular son movimientos graduales, de 0,2 segundos. Los íconos no cambian de lugar. Quien pidió menos movimiento en su equipo no los ve.
- «Mi cuenta» y «Cerrar sesión» quedan abajo, con el nombre y el rol de la persona.
- Componente compartido nuevo: `Globo`, el nombre que aparece junto a un ícono.
- Arriba a la derecha, la empresa y el RUC van separados por un punto, y al lado un círculo con las iniciales de quien ingresó. El círculo abre un menú con el nombre, el rol, «Mi cuenta» y «Cerrar sesión», que también siguen en el menú lateral.
- Todos los botones del sistema muestran la manito al pasar el cursor, salvo los deshabilitados.

## Colores
Fondo azul `#0F3268` y opción activa en blanco con borde rojo: es la versión final de `assets/ui.css`. Antes se usaba un celeste que el prototipo reemplaza más abajo en ese mismo archivo.

## Para agregar un módulo
Su entrada va en `frontend/src/components/marco/menu.ts`, dentro de su grupo.

## Qué no se tocó
La API, los permisos y el contenido de las pantallas. El menú solo oculta lo que la persona no puede usar; quien decide es la API.

## Diferencias con el prototipo
- En el prototipo el círculo de las iniciales no abre nada; aquí abre el menú de la cuenta.
- El prototipo no se pliega y en celular no muestra menú.
- Solo aparecen los módulos construidos, y todavía no hay contadores rojos.
- «Sucursales» iba en Gestión; después pasó a ser una pestaña de «Usuarios y roles» (`2026-12-29_pestanas-de-usuarios-y-roles.md`).

## Base de datos
Sin cambios. Dependencia nueva en la web: `lucide-react`, para los íconos.

## Cómo se probó
Lint, tipos y compilación. En Edge, con la versión compilada y una sesión real, a 375, 768 y 1366 px: plegar, recordar, nombres, teclado, abrir y cerrar, navegar, y un fallo al cerrar sesión. El menú de una persona sin permisos se probó simulando la respuesta de la API.

## Pendiente
- Probar en un celular real y en Safari.
- Contadores rojos, cuando existan los módulos que los alimentan.
- Ícono de la pestaña del navegador: no existe y el navegador lo pide.
