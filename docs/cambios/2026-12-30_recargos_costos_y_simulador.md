# Recargos, costo por kilómetro y simulador (tanda 2 del Tarifario)

## Qué se pidió
Simulador de flete, recargos, costo por kilómetro y tarifas sin ruta fija, según el boceto y las siete reglas aprobadas.

## Qué cambió
- **Simulador de flete:** se elige ruta, unidad, carga y cliente, y muestra de dónde sale el precio, los recargos, el IGV, el total, el costo y el margen. Avisa si el flete pierde plata y cuánto falta. Permite probar otro precio, otro costo y el regreso vacío. No guarda nada.
- **Recargos y costos** (pestaña nueva): seis recargos (carga peligrosa, sobredimensionada, horario nocturno, difícil acceso, retorno vacío y espera), por monto fijo, por hora o porcentaje del flete; y el costo por kilómetro de cada tipo de unidad. Las dos listas llevan buscador, filtro, orden, páginas y Excel, y cada fila tiene su ficha con historial.
- **Tarifas para cualquier ruta**, solo por kilómetro. Se usan si la ruta no tiene convenio ni tarifa general.
- **«Bajo costo estimado»** en la lista, la ficha y el Excel de tarifas.
- Los cambios de recargos y costos quedan en Auditoría como críticos y se avisan por correo, sin cifras.
- Se corrigió que Tarifas se saliera de la pantalla del celular cuando un cliente con convenio tiene un nombre largo.

## Reglas
1. El porcentaje se calcula solo sobre el flete, no sobre otros recargos.
2. Recargos y costos no se editan: se cierran y se crea otro.
3. El costo por kilómetro incluye combustible, peajes, conductor, mantenimiento, neumáticos, seguros y depreciación.
4. El costo se compara con flete más recargos, sin IGV.
5. «Vuelve vacío» solo aumenta el costo; cobrarlo es un recargo aparte.
6. La carga peligrosa o sobredimensionada marca su recargo, y se puede quitar.
7. Solo el Administrador cambia recargos y costos. Operaciones ve los recargos; los costos, solo con «Ver márgenes».

## Qué no se tocó
Clientes, unidades, conductores, documentos, Rutas, superadmin y página pública.

## Diferencias con el prototipo y el boceto
- Cada recargo o unidad es una sola fila, y lo anterior está en su ficha.
- La lista de costos muestra las unidades con tarifa o con costo; «Nuevo costo» sirve para las demás.
- En el simulador se eligen solo los clientes con convenio: los demás pagan la tarifa general.
- «Crear cotización» se ve deshabilitado, con «Próximamente».
- Se puede anular un recargo o costo mal escrito el mismo día en que empieza, igual que una tarifa.

## Base de datos
Migración `2026_12_30_180000_recargo_y_costo_km`: tablas `tipo_recargo`, `recargo` y `costo_km`, y `tarifa` admite no tener ruta. Aplicada en la base local: solo agrega. Es reversible; si ya hay tarifas sin ruta, la vuelta atrás se detiene sin borrar nada.

## Seguridad
- Las dos barreras entre empresas en cada tabla nueva. La base impide dos precios a la vez, cambiar uno registrado o borrarlo.
- Los costos y márgenes no salen de la API para quien no tiene «Ver márgenes»: solo se dice si el precio alcanza.
- **Límite conocido:** esa persona puede acercarse al costo probando muchos precios a mano, porque el aviso cambia al cruzarlo.

## Cómo se probó
- 391 pruebas del servidor, tipos, estilo y compilación sin errores.
- Recorrido en navegador como Administrador y Operaciones; Contabilidad no ve tarifas y recibe el aviso de permiso. Medidas de 375, 768 y 1366 px. Los tres Excel se generaron y se leyó su contenido.
- Migración deshecha y rehecha en una copia temporal de la base de pruebas.

## Pendiente
- Tanda 3: cotizaciones con PDF y correo.
- El correo se probó por dentro, no se envió al buzón local. Los Excel no se abrieron con Excel.
- Operaciones con «Ver márgenes» no se recorrió en el navegador.
