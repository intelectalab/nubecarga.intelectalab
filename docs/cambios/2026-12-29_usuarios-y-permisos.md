# Usuarios y permisos (tanda 2 de ingreso y usuarios)

**Qué se pidió:** lista de usuarios con todo lo del prototipo, invitaciones desde la pantalla, matriz de 16 permisos, excepciones por persona y cierre de sesiones.

## Qué cambió
- Pantalla «Usuarios y roles»: resumen, lista, matriz de permisos, revocación de accesos y reglas.
- La lista busca (sin importar tildes), filtra por rol, sucursal, estado y último acceso, ordena, pagina y exporta a Excel. Recuerda el último filtro, pero no lo escrito en el buscador.
- Invitar, editar, reenviar invitación, suspender, reactivar y cerrar sesiones.
- Excepciones de permisos por persona. La empresa decide si Operaciones ve márgenes.
- Aviso por correo a los demás administradores cuando cambian los accesos.
- Menú y barra superior del sistema. Solo aparecen los módulos construidos y permitidos.
- Componentes compartidos: tabla, paginación, buscador, selector, casilla, ventana, confirmación e indicador.

## Reglas
- Nadie cambia su propio rol, sucursales o permisos, ni se suspende a sí mismo.
- Nadie da un permiso que no tiene, ni modifica a quien tiene más permisos.
- Quien está limitado a sucursales solo gestiona a personas de esas sucursales.
- El administrador siempre tiene todos los permisos: no lleva excepciones.
- El correo de una persona no se cambia.
- Conductores y clientes no entran al panel ni se pueden invitar todavía.

## Base de datos
Tablas nuevas, con bloqueo entre empresas: `permiso_empresa` y `usuario_permiso`. La matriz base vive en el código (`Dominio/Permiso.php`). Dependencia nueva: `openspout/openspout`, para los Excel.

## Seguridad
- Los permisos se comprueban en la API en cada petición: un cambio vale al instante.
- Cada cambio queda en la auditoría con el antes y el después; también los intentos sin permiso y las exportaciones.
- Si un correo ya se usa en otra empresa, el mensaje no lo revela.
- Los cambios de una empresa se procesan de a uno, para que dos administradores no se suspendan a la vez.
- Al cerrar sesión, la página se carga de nuevo y no queda ningún dato en memoria.
- En el Excel, un nombre que empiece con «=» no se ejecuta como fórmula.

## Diferencias con el prototipo
- Se agregaron el estado «Invitado» y «Suspendido», los filtros, el Excel y la columna para editar.
- «Segundo factor» dice «Sin activar» para todos hasta la tanda 3.
- Equipos de conductores y portal de clientes aparecen como «Aún no disponible».
- No está el selector «Ver como», que era solo para la demostración.

## Cómo se probó
Pruebas automáticas contra PostgreSQL, que incluyen intentos de saltarse permisos y de entrar a otra empresa, y recorrido en el navegador en 375, 768 y 1366 px.

## Pendiente
- Tanda 3: segundo factor, sucursales y pantalla de auditoría.
- En la tanda 3, el segundo factor se debe poder desactivar para algunos usuarios (pedido el 29/12/2026). Propuesta: solo quien gestiona usuarios, con confirmación y registro en la auditoría.
- No se probó con dos administradores suspendiéndose al mismo instante, ni con miles de usuarios.
