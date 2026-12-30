# Superadmin y su conexión con la página pública

**Qué se pidió:** hacer el superadmin, tomando de `erp-saas` y `DonGuandoCarniceria` solo lo que NubeCarga necesita, y conectarlo a la landing.

## Qué cambió
- **Ingreso aparte** en `/superadmin`, con segundo factor obligatorio. La cuenta se crea con un comando en el servidor.
- **Empresas:** lista, indicadores, Excel, crear e invitar al administrador, ficha con historial, suspender y reactivar con motivo, reenviar la invitación.
- **Solicitudes:** tablero de cinco etapas y lista, ficha, notas, WhatsApp, registro a mano, archivar y restaurar.
- **Auditoría** de lo que hace el equipo. Nadie puede cambiarla ni borrarla.
- **Conexión con la página:** cada solicitud del formulario llega al tablero. El correo de aviso trae un botón que abre esa solicitud, también si primero hay que ingresar. Con la solicitud en «Cerrado» se crea la empresa sin escribir los datos otra vez; solo una empresa por solicitud.
- Si una empresa está suspendida, el ingreso dice que se comunique con NubeCarga, no con su administrador.
- El marco (menú y cabecera) es ahora un componente común a los dos paneles. El de las empresas se ve y funciona igual.

## Qué no se hizo
Cobros y suscripciones, soporte, anuncios, respaldos, métricas, entrar como el cliente, editar la página desde el panel y cargar tablas del MTC. Tampoco una pantalla para las cuentas del equipo.

## Diferencias con el prototipo
- El CRM del prototipo está dentro del panel de una empresa. Aquí está aparte: son contactos de NubeCarga.
- «Eliminar» pasó a «Archivar», porque no se borra nada.
- La etapa se cambia con botones en la ficha, no arrastrando.
- El valor mensual estimado usa los montos del CRM del prototipo (220, 420, 620 y 350 soles). Es una referencia interna, no una lista de precios.

## Base de datos
Ya aplicado en la base local; solo agrega. Tablas `superadmin_usuario`, `superadmin_sesion`, `superadmin_auditoria` y `solicitud_nota`; en `solicitud_demo`, `origen` y `empresa_id`. Usuario de PostgreSQL nuevo, `nubecarga_plataforma`. No llevan `tenant_id`: no son datos de una empresa cliente.

## Seguridad
- La base misma le niega al superadmin leer clientes, conductores, rutas, documentos, placas y contraseñas. Solo cuenta usuarios y unidades.
- El sistema de las empresas no puede leer ninguna tabla del superadmin.
- Sesión de 30 minutos sin uso y 10 horas como máximo. Pausa tras varios intentos fallidos. Un código no sirve dos veces.
- La sesión de una empresa no abre el superadmin, ni al revés.

## Cómo se probó
- Servidor: 235 pruebas pasan; 28 son del superadmin.
- Navegador a 375, 768 y 1366 px: activar, ingresar, abrir la solicitud desde el correo, notas, etapas, crear, suspender, reactivar, Excel, sin internet y ficha inexistente.
- El panel de las empresas: pestañas, menú de la cuenta y cierre de sesión, sin fallas.

## Pendiente
- Falta el correo de avisos en «Datos del negocio»: hasta ponerlo, las solicitudes llegan al tablero sin aviso por correo.
- Sin probar: app autenticadora en un celular real, y HTTPS.
- Limpieza de sesiones vencidas, junto con la de las empresas.
- En producción, limitar el superadmin a las direcciones de internet del equipo.
- Las notas no se pueden corregir. No hay borrado definitivo cuando una persona pide eliminar sus datos (Ley 29733): hay que definirlo antes de publicar la página.
