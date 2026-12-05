# Roles y permisos de SmartWallet 1.3.3

Cada proyecto tiene un único propietario, la persona que lo creó. Puede haber
varios administradores, miembros y lectores. Una persona puede tener un rol
diferente en cada proyecto.

En **Miembros**, elige el rol al añadir una cuenta registrada. La opción inicial
es Miembro. Para cambiar un permiso, selecciona el nuevo rol junto al nombre y
pulsa **Guardar rol**. El servidor comprueba el acceso en cada solicitud, también
si la sesión ya estaba abierta. Los datos ya vistos o descargados siguen en
poder del usuario.

## Permisos en un proyecto activo

| Permiso en un proyecto activo | Propietario | Administrador | Miembro | Lector |
|---|:---:|:---:|:---:|:---:|
| Consultar saldos, patrimonio, movimientos, presupuestos e informes | Sí | Sí | Sí | Sí |
| Consultar calendario, objetivos, créditos y simular amortizaciones sin guardar | Sí | Sí | Sí | Sí |
| Consultar nombres y roles de participantes | Sí | Sí | Sí | Sí |
| Ver correos de participantes, historial detallado y papelera | Sí | Sí | Sí | No |
| Exportar movimientos activos a CSV | Sí | Sí | Sí | No |
| Exportar la papelera a CSV | Sí | Sí | No | No |
| Registrar, corregir, retirar y restaurar movimientos de cualquier miembro | Sí | Sí | Sí | No |
| Registrar devoluciones, transferencias internas y movimientos de inversión | Sí | Sí | Sí | No |
| Gestionar planificaciones puntuales y sus vencimientos | Sí | Sí | Sí | No |
| Crear etiquetas y rellenar campos personalizados | Sí | Sí | Sí | No |
| Aportar a objetivos existentes y registrar cuotas ordinarias de créditos | Sí | Sí | Sí | No |
| Registrar o corregir transferencias puntuales entre proyectos | Sí | Sí | Sí | No |
| Administrar cuentas, categorías, subcategorías, etiquetas y campos | Sí | Sí | No | No |
| Modificar presupuestos y asignar el sobrante del cierre mensual | Sí | Sí | No | No |
| Administrar objetivos, créditos, amortizaciones anticipadas y correcciones de pagos | Sí | Sí | No | No |
| Gestionar recurrencias, incluidas las transferencias programadas desde el proyecto | Sí | Sí | No | No |
| Configurar, archivar y reactivar el proyecto | Sí | Sí | No | No |
| Añadir usuarios registrados y gestionar miembros y lectores | Sí | Sí | No | No |
| Promover a administrador | Sí | Sí | No | No |
| Degradar o expulsar a un administrador | Sí | No | No | No |
| Salir voluntariamente | No | Sí | Sí | Sí |
| Degradar o expulsar al creador | No | No | No | No |
| Poder ser degradado o expulsado | No | Sí | Sí | Sí |

## Reglas que afectan a la tabla

- Un usuario puede crear su propio proyecto y ser su propietario aunque tenga
  un rol inferior en otro. Un proyecto archivado queda en modo de consulta
  hasta que una persona autorizada lo reactive.
- Las transferencias puntuales requieren poder registrar movimientos en ambos
  proyectos. Para programarlas se exige además administrar recurrencias en
  origen. El propietario o un administrador de cualquiera de los proyectos activos puede pausar
  una serie. Cada persona solo ve las cuentas de los proyectos a los que pertenece.
- Los pagos de créditos y las transferencias vinculadas se corrigen desde sus
  apartados. Los permisos sobre movimientos ordinarios no anulan estas reglas.
- El lector puede ver conceptos y notas de los movimientos activos. Su portada
  omite la actividad privada de ese proyecto.
- La salida voluntaria y la retirada de acceso conservan la atribución histórica.
  Para regresar, alguien con permisos de gestión debe volver a añadir a la persona.
- El historial registra quién hizo el cambio, cuándo y los valores anterior y nuevo.

## Actualizar desde 1.3.2

Actualiza `APP_VERSION=1.3.3` en `web/.env` y sigue la
[guía de actualización](INSTALACION_EN_OTRO_EQUIPO.md). El arranque de Docker
aplica la migración. Si la aplicación ya está en marcha, ejecuta
`docker compose exec app php artisan migrate` y reinicia los servicios de la
aplicación y del programador. Recompila los recursos si usas la compilación de producción.

Cada creador conserva su propiedad. Los demás propietarios pasan a Administrador
y los miembros conservan su rol. Las conversiones automáticas figuran en la
auditoría como cambios del sistema. Se conservan las bajas anteriores.
La migración inversa se bloquea mientras haya lectores, incluidas las bajas,
para evitar conceder permisos de escritura por accidente.

Se comprobó la actualización desde 1.3.2 con dos proyectos de prueba y la
instalación limpia en MySQL. La DDL coincide con las 35 tablas y las 22
migraciones. Las [pruebas de permisos](web/tests/Feature/ProjectMemberManagementTest.php)
cubren cambios con sesión abierta, acceso directo, altas, bajas y proyectos archivados.

El 5 de diciembre de 2026 pasaron las 158 pruebas con 1610 comprobaciones.
Se verificó que una reducción de permisos en destino impide generar nuevas
transferencias. La página de miembros se revisó a 360, 720 y 1440 px en ambos
temas. Esta validación es específica de la versión. La revisión general de
seguridad sigue pendiente.

## Referencias del código

- [Política del proyecto](web/app/Policies/ProjectPolicy.php) y [roles actuales](web/app/Enums/ProjectRole.php).
- [Cambios de rol](web/app/Actions/ProjectMembers/UpdateProjectMemberRole.php) y [retirada de acceso](web/app/Actions/ProjectMembers/RemoveProjectMember.php).
- [Créditos](web/app/Http/Controllers/LoanController.php), [exportaciones](web/app/Http/Controllers/MovementExportController.php) y [transferencias programadas](web/app/Actions/Recurrences/ScheduleProjectTransfers.php).
- [Revisión de seguridad pendiente](FUNCIONES.md#revisión-de-seguridad).
