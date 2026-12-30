# Tabla oficial del MTC (Anexo II) en Rutas

**Qué se pidió:** cargar los 164 tramos del D.S. 022-2025-MTC y poder elegir el tramo oficial de cada ruta, sin calcular la detracción.

## Qué cambió
- **Tabla cargada:** 164 tramos en 11 carreteras, todos desde Lima, con kilómetros virtuales y valor por tonelada. Nadie la puede modificar desde el sistema.
- **Al registrar o editar una ruta:** se elige el tramo con buscador, viendo carretera, kilómetros y valor. Es opcional y el sistema no lo adivina.
- **Ficha:** tramo, carretera, kilómetros virtuales, valor por tonelada y norma.
- **Lista:** columna «Tramo oficial» y cuántas rutas activas lo tienen. En el Excel, además, la carretera y el valor.
- **Cuando salga otra norma,** cada ruta toma sola los valores nuevos desde el día en que rija. Si la norma ya no trae ese tramo, la ficha avisa.
- **Auditoría:** elegir, cambiar o quitar el tramo.

## Decisiones aprobadas por la dueña
- La tabla se llama `tramo_anexo_ii`, como en los docs 05 y 48; el doc 47 usa otro nombre.
- Rige desde el 31/12/2025, el día siguiente a su publicación: el decreto no lo dice. **Falta que lo confirme el contador.**
- Las rutas que no salen de la ciudad de Lima quedan sin tramo hasta que el contador diga cómo se calculan. Callao cuenta como Lima. **También por confirmar.**

## Sobre los datos
- Las cifras se leyeron del PDF por dos vías y coinciden. El doc 47 pide además que un contador revise 10 rutas contra el PDF.
- Diez destinos tienen más de un valor según la carretera, como Cusco: por eso siempre se muestra el camino.
- La norma escribe «Cuzco» y «Cusco»; aquí siempre «Cusco», para que al buscar salgan todas.
- La distancia parcial de Ilo no cuadra con las demás. Está así en la norma.

## Qué no se tocó
El cálculo de la detracción, el Anexo I (puertos) y los corredores.

## Base de datos
Tabla nueva `tramo_anexo_ii`, de solo lectura para la aplicación, y columna `tramo_anexo_ii_id` en `ruta`. Ya está en la base local; no se borró nada. Falta `km_referencia` (doc 05), porque ningún documento trae esas distancias.

## Cómo se probó
- 190 pruebas del servidor; 6 nuevas: cifras contra el PDF, permisos, tramos que no corresponden, cambio de norma con hora de Lima y auditoría.
- Deshacer y rehacer la migración, en la base de pruebas.
- Lint, tipos y compilación.
- En el navegador, a 375, 768 y 1366 px: buscar «Cusco» y ver los tres caminos, origen fuera de Lima, Callao, guardar, ficha, auditoría y Excel. Si la tabla no carga, la ruta se guarda sin perder su tramo.

## Pendiente
- Revisar si sale la norma de 2027: al 29/12/2026 no se encontró.
- Pantalla interna para cargar normas (doc 47). Por ahora se agregan con una migración.
