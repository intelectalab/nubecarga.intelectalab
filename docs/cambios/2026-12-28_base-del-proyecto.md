# Base del proyecto

**Qué se pidió:** inicializar las tecnologías que pide la documentación, dejando la base de datos para después.

## Qué se hizo
- Repositorio Git local en la rama `main`, sin subir.
- `backend/`: Laravel 13 por módulos con cuatro capas, errores `{ error: { codigo, mensaje, campo } }` y mensajes en español.
- `frontend/`: React con Next.js 16, TypeScript y Tailwind, con los colores y letras del prototipo y dos componentes comunes.
- `docker-compose.yml`: Redis y almacenamiento S3 propios, en puertos que no chocan con otros proyectos.
- Pantalla provisional que muestra qué servicios responden.

## Decisiones
- **Laravel 13**, porque el soporte de seguridad de Laravel 12 termina a inicios de 2027.
- **Next.js** sobre React: la documentación solo pide React; Next facilita la página pública y el blog en buscadores.
- **VersityGW** como S3 local: las imágenes de MinIO ya no se pueden descargar.
- **Tema claro único**, como indica el prototipo.
- Se quitaron las tablas y el usuario de ejemplo de Laravel: venían en inglés y las normas piden español.

## Base de datos
No hay ninguna conectada ni migraciones. Sesiones, caché y colas usan Redis; los trabajos fallidos se guardan en archivo.

## Cómo se probó
Pruebas del backend, tipos, lint y compilación de la web. Con los servicios reales: caché, una tarea en cola, subir, leer con enlace firmado y borrar un archivo, y rechazo sin firma. Pantalla vista en computadora y a 375 px.

## Pendiente
- Elegir MySQL o MariaDB. De eso dependen el ingreso, los usuarios, los permisos, el filtro por `tenant_id` y la auditoría.
- Conexión con GestorPro360: faltan su documentación y credenciales de prueba.
- Límite de peticiones por empresa y usuario: junto con el ingreso.
- Integración continua en GitHub: al crear el repositorio remoto.
