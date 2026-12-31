# Solicitudes de flete y órdenes de viaje (tanda 1 de Viajes)

## Qué se pidió
Programar la primera tanda del plan de Viajes, con las seis recomendaciones aprobadas.

## Qué cambió
- **Menú:** grupo «Operación» con «Órdenes de viaje», como en el prototipo. Tiene dos pestañas: Órdenes y Solicitudes.
- **Órdenes de viaje:** lista con buscador, filtros por cliente, unidad, estado y fecha de salida, orden, páginas y Excel.
- **Nueva orden:** cliente, ruta, direcciones, carga, fechas, unidad, carreta y conductor. Mientras se llena dice qué impide salir, qué conviene revisar y cuánto se cobra. Se guarda como borrador o se programa.
- **Ficha de la orden:** datos, asignación, carga y flete. Se puede corregir mientras no salga. Un borrador se puede descartar.
- **Solicitudes de flete:** lista, registro, edición, anulación con motivo y «Crear orden de viaje».
- **«Crear solicitud de flete»** en una cotización aceptada ya funciona: lleva sus datos y su precio.
- Todo queda en Auditoría, con su propio filtro.

## Reglas
1. El número de orden es propio de cada empresa, se da al programar y no se repite.
2. No se programa si la unidad, la carreta o el conductor ya están ocupados en esas fechas.
3. No se programa si la licencia o el SCTR faltan, están vencidos o vencen antes de que termine el viaje. Los demás documentos solo avisan.
4. La carga no puede pasar la carga útil real de la unidad. Si pasa la de la norma, solo avisa.
5. Licencia: con carreta, o con camión que no sea C2, hace falta A-IIIb o A-IIIc. Con C2 y una categoría menor solo avisa, porque depende del peso bruto y no se registra. Fuente: D.S. 007-2016-MTC, artículo 9.1.
6. Un tracto necesita semirremolque; un camión solo jala remolques.
7. El flete sale del Tarifario según el día de salida. Si viene de una cotización, vale el precio acordado aunque cambie la unidad o el peso, y se avisa.
8. Lo declarado en paletas, bultos, m³ o unidades necesita además su peso para programar.
9. Programan Administrador y Operaciones; Contabilidad solo ve. Cada quien ve lo de sus sucursales y lo que registró. Si la unidad está ocupada por otra sucursal se avisa sin decir en qué orden.
10. El regreso vacío es parte del mismo viaje; con carga, es otra orden.

## Qué no se tocó
Clientes, unidades, conductores, documentos, Rutas, superadmin y página pública. En cotizaciones solo cambió la tarjeta «El cliente aceptó»; la regla de sucursal pasó a un archivo común, sin cambiar.

## Diferencias con el prototipo
- Se agregaron la columna «Salida» y los filtros por cliente, unidad y fecha, que piden las normas.
- La columna «Guía» dice «Sin emitir» y su filtro «próximamente»: falta el módulo de guías.
- Guía, hitos, incidencias, detracción, gastos y liquidación se ven en la ficha como «Aún no disponible».
- La lista de órdenes no lleva botón «Ver ficha», para que «Estado» se vea en laptop: se entra por el número.

## Base de datos
Migración `2026_12_30_220000_viaje`: tablas `solicitud_flete`, `viaje`, `viaje_asignacion` y el catálogo `unidad_medida`. Aplicada en la base local: solo agrega. Es reversible; la vuelta atrás borra las solicitudes y órdenes que haya.

## Seguridad
- Las dos barreras entre empresas en cada tabla nueva, y llaves que incluyen la empresa.
- La propia base impide asignar una unidad o conductor a dos viajes a la vez, aunque dos personas guarden en el mismo instante.
- Las reglas y el precio los comprueba el servidor al guardar, aunque la pantalla ya lo haya hecho.

## Cómo se probó
- Pruebas del servidor (45 nuevas), tipos, estilo y compilación.
- Recorrido en navegador como Administrador, Operaciones y Contabilidad, en 375, 768 y 1366 px.
- Migración deshecha y rehecha en la base de prueba.

## Pendiente
- Tandas 2 (ficha completa, salida, llegada, anular) y 3 (programación semanal y terceros). **Una orden programada todavía no se puede anular.**
- No se pudo leer el D.S. 011-2025-MTC: confirmar que no cambió las categorías de licencia.
- El certificado de carga peligrosa del conductor no se registra todavía: solo se avisa.
- Sin probar: el Excel abierto con Excel y dos personas guardando a la vez en el navegador (la regla de la base sí se probó).
