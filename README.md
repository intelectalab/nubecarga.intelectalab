# NubeCarga

Sistema en la nube para empresas peruanas de transporte de carga.

| Carpeta | Qué es |
|---|---|
| `backend/` | API en Laravel 13 (PHP 8.4), organizada por módulo de negocio |
| `frontend/` | Web en React 19 con Next.js 16, TypeScript y Tailwind 4 |
| `docs/cambios/` | Qué se hizo en cada tanda de trabajo |
| `infraestructura/postgres/` | Crea los usuarios de la base la primera vez |
| `docker-compose.yml` | PostgreSQL, Redis, almacenamiento compatible con S3 y buzón de pruebas, solo para desarrollo |

La app del conductor irá en su propio repositorio.

## Levantar en local

Requisitos: Docker Desktop, PHP 8.4, Composer y Node 24.

La primera vez:

```bash
docker compose up -d --wait
cd backend && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate --database=pgsql_dueno
cd ../frontend && npm install && cp .env.example .env.local
```

Cada día, en terminales separadas:

```bash
docker compose up -d
cd backend && php artisan serve --host=127.0.0.1 --port=8030
cd backend && php artisan queue:listen
cd frontend && npm run dev
```

Abrir http://localhost:3030: muestra qué servicios responden.

| Servicio | Puerto |
|---|---|
| Web | 3030 |
| API | 8030 |
| PostgreSQL | 5434 |
| Redis | 6381 |
| Archivos (S3) | 9010 |
| Buzón de pruebas | 8035 |

## Ingreso y empresas

Nadie se registra solo. Una empresa se crea con este comando, que invita por correo a su administrador:

```bash
cd backend && php artisan empresa:crear <ruc> "Razón social" "Nombre de la persona" correo@ejemplo.test
```

En local, los correos llegan a http://localhost:8035 y ninguno sale de la computadora. Los de recuperación y las cotizaciones necesitan `php artisan queue:listen` en marcha.

- Cada correo pertenece a una sola empresa.
- La sesión viaja en cookies que la página no puede leer. En las pantallas se usa `pedir()` de `src/lib/api.ts`, que la renueva sola.
- Una ruta privada lleva el middleware `auth`: reconoce a la persona y fija su empresa.
- Los plazos y límites están en `backend/config/acceso.php`.

En producción:

- `COOKIE_SEGURA=true`, con HTTPS.
- `PROXIES_DE_CONFIANZA` con la dirección del servidor web, que debe **reemplazar** `X-Forwarded-For`. Sin esto, todas las personas aparecen con la misma IP; mal puesto, cualquiera podría inventar la suya.
- `WEB_URL` con la dirección real: es la que va en los correos.

## Superadmin

Consola del equipo de NubeCarga en http://localhost:3030/superadmin: inicio con lo pendiente, empresas y su plan, solicitudes de demostración, usuarios del equipo, planes, documentos legales, datos del negocio, blog, libro de reclamaciones y auditoría propia. La página pública lee de ahí los planes, los textos legales, los artículos, el WhatsApp y los datos de contacto, y se actualiza en uno o dos minutos. No tiene registro ni recuperación por la web. La primera cuenta se crea en el servidor; las demás se invitan por correo desde «Usuarios del equipo»:

```bash
cd backend && php artisan superadmin:crear "Nombre de la persona" correo@ejemplo.test
```

Muestra un enlace de un solo uso, válido una hora, para crear la contraseña y el segundo factor. Si la persona pierde el celular o la contraseña, otro administrador restablece su acceso. Si no hay otro, se repite el mismo comando: anula lo anterior y cierra sus sesiones.

Entra a la base como `nubecarga_plataforma`, que no puede leer viajes, tarifas, clientes, placas ni contraseñas, ni borrar nada. Las instalaciones nuevas lo crean solas. **En una base que ya existía**, antes de migrar, créelo una vez con una clave propia:

```bash
docker compose exec postgres psql -U postgres -c "CREATE ROLE nubecarga_plataforma LOGIN PASSWORD 'cambie-esta-clave' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS" -c "GRANT CONNECT ON DATABASE nubecarga, nubecarga_prueba TO nubecarga_plataforma"
```

y ponga la misma clave en `DB_PLATAFORMA_PASSWORD` de `backend/.env`. En producción conviene, además, limitar `/superadmin` y `/api/v1/superadmin` a las direcciones de internet del equipo.

## Un módulo del backend

```
app/Modulos/<Modulo>/
  Dominio/          reglas y cálculos puros, sin Laravel
  Aplicacion/       casos de uso e interfaces que necesitan
  Infraestructura/  base de datos, colas, archivos y servicios externos
  Interfaz/         controladores y rutas.php (se carga solo, bajo /api/v1)
```

Lo que usan varios módulos va en `app/Compartido/`. `app/Modulos/Sistema` sirve de ejemplo.
En la web, los componentes comunes van en `src/components/ui` y lo propio de cada módulo en `src/modulos/<modulo>`.

## Datos de cada empresa

Dos barreras separan a las empresas: el filtro del ORM y el bloqueo de PostgreSQL (RLS).

- La app entra como `nubecarga_app`, que no puede borrar filas ni cambiar tablas. `nubecarga_dueno` es solo para migrar.
- **Modelo** con datos de una empresa: `use ConUlid, PerteneceATenant;`.
- **Tabla** con datos de una empresa: `tenant_id uuid NOT NULL` y, en su migración, `DB::statement("SELECT aislar_por_tenant('viaje')")`. Una prueba falla si se olvida.
- **Llaves entre esas tablas:** siempre con la empresa, `(tenant_id, viaje_id)` hacia `(tenant_id, id)`. PostgreSQL no aplica el bloqueo al comprobar una llave.
- **Tareas en cola:** reciben el id de la empresa y lo fijan con `ContextoTenant` al empezar.

Las pruebas usan `nubecarga_prueba` y se niegan a correr en otra base.

## Comprobaciones

```bash
cd backend && php artisan test && vendor/bin/pint --test
cd frontend && npm run lint && npm run typecheck && npm run build
```

## Segundo factor

- Las claves del segundo factor se guardan cifradas con `APP_KEY`. Si esa llave se pierde o se cambia sin conservar la anterior en `APP_PREVIOUS_KEYS`, nadie podrá usar su segundo factor. Guárdela aparte de los respaldos de la base.
- Si el único administrador de una empresa pierde su celular y sus códigos de respaldo, confirme quién es y ejecute en `backend/`: `php artisan usuario:quitar-segundo-factor correo@empresa.pe`.
