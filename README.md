# NubeCarga

Sistema en la nube para empresas peruanas de transporte de carga.

| Carpeta | Qué es |
|---|---|
| `backend/` | API en Laravel 13 (PHP 8.4), organizada por módulo de negocio |
| `frontend/` | Web en React 19 con Next.js 16, TypeScript y Tailwind 4 |
| `docs/cambios/` | Qué se hizo en cada tanda de trabajo |
| `docker-compose.yml` | Redis y almacenamiento compatible con S3, solo para desarrollo |

La app del conductor irá en su propio repositorio. **La base de datos está por definir** (MySQL o MariaDB).

## Levantar en local

Requisitos: Docker Desktop, PHP 8.4, Composer y Node 24.

La primera vez:

```bash
docker compose up -d --wait
cd backend && composer install && cp .env.example .env && php artisan key:generate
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
| Redis | 6381 |
| Archivos (S3) | 9010 |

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

## Comprobaciones

```bash
cd backend && php artisan test && vendor/bin/pint --test
cd frontend && npm run lint && npm run typecheck && npm run build
```
