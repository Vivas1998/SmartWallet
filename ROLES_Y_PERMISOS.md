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
| Guardar, aplicar, modificar y borrar filtros propios | Sí | Sí | Sí | Sí |
| Crear y usar favoritos y borradores propios | Sí | Sí | Sí | No |
| Corregir en lote operaciones ordinarias y consultar su auditoría | Sí | Sí | Sí | No |
| Ver favoritos, borradores o filtros privados de otro participante | No | No | No | No |
| Registrar devoluciones, transferencias internas y movimientos de inversión | Sí | Sí | Sí | No |
| Gestionar planificaciones puntuales y sus vencimientos | Sí | Sí | Sí | No |
| Crear etiquetas y rellenar campos personalizados | Sí | Sí | Sí | No |
| Aportar a objetivos existentes y registrar cuotas ordinarias de créditos | Sí | Sí | Sí | No |
| Registrar o corregir transferencias puntuales entre proyectos | Sí | Sí | Sí | No |
| Vincular, revisar o desvincular [reembolsos entre proyectos](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171) con permiso de registro en ambos | Sí | Sí | Sí | No |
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

## Adelantos de la 1.5.0

| Acción en un proyecto activo | Propietario | Administrador | Miembro | Lector |
|---|:---:|:---:|:---:|:---:|
| Consultar resumen, fichas, pagos e importes aplicados | Sí | Sí | Sí | Sí |
| Añadir una persona o entidad externa | Sí | Sí | Sí | No |
| Registrar o corregir un adelanto al crear o editar un gasto | Sí | Sí | Sí | No |
| Cambiar la persona o quitar el adelanto sin compensaciones vigentes | Sí | Sí | Sí | No |
| Registrar un reembolso o vincular parte o todo un ingreso | Sí | Sí | Sí | No |
| Consultar el vínculo entre el gasto y el cobro | Sí | Sí | Sí | Sí |
| Consultar el reparto, la diferencia y los pagos de una aportación | Sí | Sí | Sí | Sí |
| Compensar una aportación con uno o varios adelantos | Sí | Sí | Sí | No |
| Registrar un pago total o parcial de la diferencia | Sí | Sí | Sí | No |
| Elegir la imputación de una aportación o asumir un gasto propio | Sí | Sí | Sí | No |
| Consultar los pendientes al cierre y las imputaciones de presupuesto | Sí | Sí | Sí | Sí |
| Incluir o excluir los adelantos en la vista personal de Patrimonio | Sí | Sí | Sí | Sí |
| Filtrar movimientos por persona y estado del gasto | Sí | Sí | Sí | Sí |
| Consultar el historial privado de adelantos y exportar movimientos filtrados | Sí | Sí | Sí | No |
| Revisar y confirmar una anulación o desvinculación en una ficha activa | Sí | Sí | Sí | No |
| Cambiar el nombre, archivar o reactivar la ficha | Sí | Sí | No | No |

Las referencias externas solo agrupan adelantos. No conceden acceso al proyecto.
El [bloque 2](REQUISITOS_1_5.md#bloque-2-adelantos-y-fichas) aplica la comprobación
en el servidor. En un proyecto archivado se conserva únicamente la consulta.
El [bloque 4](REQUISITOS_1_5.md#bloque-4-reembolsos-e-ingresos-vinculados)
vuelve a comprobar los permisos al guardar. Una ficha archivada debe reactivarse
antes de registrar un cobro, una compensación o un pago. El [bloque 5](REQUISITOS_1_5.md#bloque-5-aportaciones-y-gasto-propio)
mantiene la gestión de aportaciones dentro de los permisos de movimientos.
Elegir el mes y la categoría de un gasto no permite modificar los límites del presupuesto.
En el [bloque 6](REQUISITOS_1_5.md#bloque-6-presupuestos-cierres-informes-y-patrimonio)
cualquier participante de un proyecto activo puede cambiar su propia preferencia.
Se guarda para ese usuario y proyecto. Al archivar el proyecto se conserva la consulta.
El [bloque 7](REQUISITOS_1_5.md#bloque-7-historial-y-anulaciones) comprueba de nuevo los
permisos al confirmar una anulación. Restaurar un gasto de una ficha archivada recupera el
pendiente y mantiene la ficha archivada. Solo el propietario o un administrador pueden
reactivarla para continuar con las compensaciones.

## Movimientos avanzados de la 1.6.0

Cada elemento privado se limita al usuario y al proyecto. En un proyecto
archivado solo se pueden aplicar los filtros propios que ya estaban guardados.
Retirar el acceso impide utilizar formularios abiertos. Al confirmar un lote
se comprueban otra vez el rol, el estado del proyecto y la compatibilidad de las
operaciones. Consulta los [casos de aceptación](ACEPTACION_1_6.md).

## Presupuestos avanzados de la 1.7.0

Los [permisos aprobados](REQUISITOS_1_7.md#permisos) reutilizan la consulta del
proyecto, la administración de presupuestos y la edición de movimientos.
Propietarios y administradores gestionan los fondos, sus ciclos y las
reservas manuales o liberaciones de saldo.
En el [bloque 4](REQUISITOS_1_7.md#bloque-4-pagos-con-fondos-y-presupuesto-mensual), los miembros pueden
asociar, cambiar y retirar el fondo de cualquier gasto del proyecto, gestionar
las devoluciones y recuperar pagos de la papelera. El lector conserva la
consulta de fondos y pagos. La aplicación comprueba de nuevo los permisos y
el archivo al guardar. Los fondos y eventos usados conservan su historial.

En el [bloque 5](REQUISITOS_1_7.md#bloque-5-eventos-y-viajes), todos los participantes
pueden consultar los eventos y su desglose. Solo propietarios y administradores
de un proyecto activo pueden crearlos, editarlos, fijar límites, finalizarlos,
reabrirlos, archivarlos, restaurarlos y eliminar los que nunca se hayan usado.
Las etiquetas de eventos se gestionan desde el propio evento.

En el [bloque 6](REQUISITOS_1_7.md#bloque-6-gastos-vinculados-a-eventos-y-fondos),
propietarios, administradores y miembros pueden elegir, sustituir o quitar
el evento y el fondo de los gastos compatibles, individualmente o en lote.
El lector puede abrir el desglose de gastos. Asociar un fondo al propio
evento requiere permisos de gestión de eventos.

En el [bloque 7](REQUISITOS_1_7.md#bloque-7-integración-de-fondos-y-eventos), solo propietarios y
administradores de proyectos activos pueden reservar el sobrante del mes
o trasladar saldo entre ciclos. Los miembros también pueden reutilizar
fondos y eventos en sus favoritos y borradores. El lector puede consultar
informes filtrados y el reparto del cierre. La exportación CSV conserva
los permisos de acceso a datos privados.

Todos los participantes pueden consultar los ciclos y reservas. El [aviso de
recuperación de un fondo](REQUISITOS_1_7.md#bloque-3-cuotas-y-renovación-de-fondos) se muestra a
propietarios, administradores y miembros. Solo propietarios y administradores
de un proyecto activo pueden marcarlo como revisado para todo el proyecto.

## Planificación personal desde la 1.9.0

Los cuatro roles pueden personalizar su resumen, consultar la evolución
del patrimonio del proyecto y gestionar sus propios escenarios. El lector
puede simular cambios sin obtener permisos de escritura sobre las finanzas.
Ni siquiera el propietario puede abrir escenarios de otra persona.

En proyectos archivados se puede consultar el panel, el historial y las
comparaciones propias. No se pueden guardar preferencias ni crear, editar,
duplicar o eliminar escenarios. Al perder la pertenencia se pierde el acceso.
Véanse las [reglas de privacidad](REQUISITOS_1_9.md#bloque-1-datos-privados-y-permisos)
y las [pruebas del simulador](web/tests/Feature/SimulatorTest.php).

## Referencias del código

- [Política del proyecto](web/app/Policies/ProjectPolicy.php) y [roles actuales](web/app/Enums/ProjectRole.php).
- [Cambios de rol](web/app/Actions/ProjectMembers/UpdateProjectMemberRole.php) y [retirada de acceso](web/app/Actions/ProjectMembers/RemoveProjectMember.php).
- [Créditos](web/app/Http/Controllers/LoanController.php), [exportaciones](web/app/Http/Controllers/MovementExportController.php) y [transferencias programadas](web/app/Actions/Recurrences/ScheduleProjectTransfers.php).
- [Revisión de seguridad pendiente](FUNCIONES.md#revisión-de-seguridad).
