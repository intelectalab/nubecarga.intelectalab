# Segundo factor, sucursales y auditoría (tanda 3 de ingreso y usuarios)

**Qué se pidió:** segundo factor con app autenticadora, que se pueda desactivar a algunos usuarios, sucursales y pantalla de auditoría.

## Qué cambió
- «Mi cuenta»: cada persona activa su segundo factor con un código QR, recibe 8 códigos de respaldo y puede desactivarlo.
- El ingreso pide el código después de la contraseña a quien lo tiene activo.
- En «Usuarios y roles» se puede quitar el segundo factor a una persona. La lista y el Excel muestran quién lo tiene.
- «Sucursales»: lista, crear, editar, quitar y Excel.
- «Auditoría»: resumen, quién hizo qué, sobre quién, antes y después, con filtros por persona, acción y fechas, y Excel.
- Comando `usuario:quitar-segundo-factor`, para el único administrador que perdió el celular y sus códigos.
- Componente compartido `Listado`, que reúne lo que repetían las listas. «Usuarios» ya lo usa.

## Reglas
- El segundo factor es opcional (doc 04, confirmado el 29/12/2026).
- Quien gestiona usuarios lo quita a otros, no a sí mismo. La persona recibe un correo y se cierran sus sesiones.
- Sucursales y auditoría son solo para administradores: la matriz de 16 permisos no las menciona.
- Solo cambia sucursales quien tiene acceso a todas. No se quita una que tenga personas asignadas.
- Un administrador limitado a sucursales solo ve en la auditoría lo que hicieron las personas de esas sucursales.

## Base de datos
Tablas nuevas, con bloqueo entre empresas: `segundo_factor` y `codigo_respaldo`. `log_auditoria` guarda además el rol que tenía la persona; en los registros anteriores aparece «—». Dependencia nueva: `bacon/bacon-qr-code`, para dibujar el QR en nuestro servidor.

## Seguridad
- La clave del segundo factor se guarda cifrada; de los códigos de respaldo, solo su huella.
- Un código no sirve dos veces. A los 5 fallos hay una pausa, aunque se repita la contraseña correcta.
- Acertar la contraseña no abre ninguna sesión: hay 5 minutos para escribir el código.
- Activarlo pide la contraseña; desactivarlo, un código.
- Cambiar la contraseña por correo no evita el segundo factor.
- La aplicación no puede modificar ni borrar la auditoría.

## Diferencias con el prototipo
- La auditoría muestra «Sin borrado» en lugar de «5 años, por norma»: no encontramos esa norma en la documentación.
- Las acciones de tarifas, liquidaciones y documentos aparecerán cuando existan esos módulos.
- El prototipo no muestra sucursales ni «Mi cuenta».

## Cómo se probó
Pruebas automáticas contra PostgreSQL, que incluyen intentos de saltarse el segundo factor y de ver otra empresa, y los valores publicados del estándar de los códigos. Recorrido en el navegador en 375, 768 y 1366 px.

## Pendiente
- Probar con una app autenticadora en un celular real.
- Distrito de la sucursal, cuando exista el catálogo de ubicaciones.
- Asociar viajes, vehículos y cajas a su sucursal, en sus módulos.
- Confirmar cuánto tiempo se debe conservar la auditoría.
