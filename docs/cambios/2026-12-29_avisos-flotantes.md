# Avisos flotantes

**Qué se pidió:** que «Se registró a…» y los demás mensajes al guardar aparezcan flotando abajo, como en DonGuando.

## Qué cambió
- Los mensajes de que algo salió bien salen abajo a la derecha; en celular, a todo el ancho. Ya no empujan la tabla.
- Desaparecen a los 5 segundos o con la X. Al pasar el cursor por encima o llegar con el teclado, esperan.
- Si hay varios, se apilan hasta tres.
- Vale para clientes, unidades, conductores, rutas, documentos, usuarios, sucursales y «Mi cuenta».
- Componente compartido `AvisosFlotantes`; se usa con `avisar("…")`, de `lib/avisos`.

## Diferencia con DonGuando
Los errores no flotan: siguen junto a lo que falló y no desaparecen, para que dé tiempo de leerlos y corregir.

## Qué no se tocó
La API, la base de datos ni los textos de los mensajes.

## Cómo se probó
Lint, tipos y compilación. En Edge, a 1366, 768 y 375 px, con sesión real. Editar rutas, unidades y conductores se hizo de verdad, sin cambiar datos; registrar un cliente, crear una sucursal y el error al guardar, con respuestas simuladas. En «Mi cuenta», usuarios y documentos se cambió igual, pero no se provocó un mensaje.

## Pendiente
Probar en un celular real y en Safari.
