# PostgreSQL y bloqueo entre empresas

**Qué se pidió:** usar PostgreSQL (confirmado el 29/12/2026) y cuidar la seguridad.

## Qué cambió
- PostgreSQL 17 local, con un usuario para la app y otro solo para migrar. Ninguno es administrador.
- Primera migración: funciones para fijar la empresa y bloquear sus filas, también para el dueño de las tablas.
- `ContextoTenant`, `PerteneceATenant` y `ConUlid`, que usarán todos los módulos.
- La pantalla de estado muestra la base de datos.
- Documentos 03, 04 y 22 corregidos (quedan fuera del repositorio).

## Decisiones
- Identificadores ULID guardados en columna `uuid`.
- La app no puede borrar filas: las tablas operativas usan baja lógica. La que lo necesite lo pide en su migración.

## Qué no se tocó
No hay tablas de negocio, usuarios ni ingreso todavía.

## Cómo se probó
Pruebas contra PostgreSQL real: leer, insertar, modificar o mover datos de otra empresa, consultar sin filtro o sin empresa, borrar, quitar el bloqueo, cambiar de usuario, reabrir la conexión, deshacer una operación y heredar la empresa en una tarea en cola. También se aplicó y deshizo la migración.

## Pendiente
- Al crear el ingreso: fijar la empresa desde la sesión y probar el aislamiento en todos los listados (caso M del doc 20).
- La tabla `tenant` no lleva `tenant_id`: necesita su propia regla de bloqueo.
- En producción: claves propias y conexión cifrada con la base.
