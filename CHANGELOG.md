# Registro de cambios

Este documento sigue el formato de [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y el proyecto utiliza [versionado semántico](https://semver.org/lang/es/).

## [1.9.0] — 2026-12-22

Mejora funcional de Resumen, Patrimonio y Finanzas. [Pruebas de aceptación local](ACEPTACION_1_9.md).

- **Personalizar resumen** permite elegir entre doce bloques, reordenarlos por arrastre o teclado y ajustar su anchura. Cada persona guarda su propio panel en cada proyecto.
- **Patrimonio → Evolución** reconstruye los cierres diarios, mensuales y anuales. Incluye una gráfica, máximos y mínimos, variación mensual y anual y detalle del cierre elegido.
- **Finanzas → Simulador** permite probar ingresos, gastos, ahorro, inversión, financiación o amortizaciones durante 1 a 120 meses. Se pueden comparar hasta tres alternativas privadas con la referencia sin cambios.
- Las preferencias y los escenarios están disponibles para los cuatro roles. Al archivar el proyecto se conserva la consulta y la comparación.
- La [migración 30](web/database/migrations/2026_12_22_000100_create_personal_planning_tables.php) añade dos tablas vacías. El [DDL](web/database/ddl/smartwallet.mysql.sql) de instalaciones nuevas incluye las 52 tablas y las 30 migraciones.

## [1.8.0] — 2026-12-22

Mejora funcional de Informes. [Ocho bloques de Estadísticas comprobados en desarrollo local](ACEPTACION_1_8.md).

- **Comparar** permite contrastar periodos hasta el mismo día, consultar el año anterior y usar medias de tres o seis meses e intervalos personalizados.
- **Análisis del gasto** explica qué ha cambiado por categoría y subcategoría, con el número de compras, el importe medio y las operaciones de origen.
- **Indicadores** reúne diez medidas financieras con evolución mensual y objetivos privados por persona y proyecto.
- **Saldo y presupuesto** explica qué operaciones han cambiado el saldo de las cuentas seleccionadas y qué parte consume el presupuesto del proyecto.
- Las seis pestañas ofrecen gráficas y tablas de datos. Se pueden quitar filtros por separado y recorrer las gráficas mensuales con el teclado.
- La migración 29 añade las preferencias de estadísticas. Se comprobaron el [DDL y la actualización desde 1.7.1](ACEPTACION_1_8.md#instalación-y-actualización) y el [rendimiento con 100.000 movimientos](PRUEBAS_RENDIMIENTO.md#estadísticas-en-180).

## [1.7.1] — 2026-12-20

Ajuste de adelantos y transferencias entre proyectos solicitado para la 1.7.1.

- Un envío nuevo o existente puede cubrir uno o varios adelantos de la misma ficha, en su totalidad o en parte.
- El origen puede cargar el total a una categoría, subcategoría y mes. El destino recupera lo adelantado sin generar un ingreso ordinario.
- Vista previa, control de permisos en ambos proyectos y desvinculación conjunta conservando la transferencia.
- [Revisión en Chrome](TRANSFERENCIAS_ENTRE_PROYECTOS.md#revisión-en-chrome) con ajustes de legibilidad en móvil y del texto del total del envío.
- [Guía y ejemplos](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171), migración 28 y DDL actualizado.

## [1.7.0] — 2026-12-20

Mejora funcional de Presupuesto, comprobada en desarrollo local.

- Fondos para gastos únicos o periódicos con cuotas, recuperación al arrancar, renovación e historial de ciclos.
- Eventos y viajes con límites por categoría, etiquetas automáticas y asignación de gastos individuales o en lote.
- Los pagos y devoluciones distinguen gasto real, cobertura del fondo y consumo mensual en el resumen, el calendario y los informes.
- Favoritos, borradores, filtros y exportación CSV conservan las referencias a fondos y eventos.
- El cierre permite reservar sobrante para un fondo y el historial permite trasladar saldo entre ciclos consecutivos.
- Las migraciones 25 a 27 y el DDL actualizado se describen en la [aceptación de la 1.7.0](ACEPTACION_1_7.md).

## [1.6.0] — 2026-12-16

Mejora funcional de Movimientos, comprobada en desarrollo local.

- Cada persona puede guardar favoritos de gastos e ingresos y consultar el saldo previsto antes de confirmar.
- Los borradores privados se retoman desde otra sesión. Las cuentas, el presupuesto y los informes se actualizan al confirmar.
- **Mis filtros** permite guardar, aplicar, modificar y copiar búsquedas privadas con fechas fijas o relativas. La vista y el CSV comparten los criterios resueltos.
- Se pueden revisar y corregir hasta 30 operaciones ordinarias de la misma página. Si cambia un dato relevante, hay que actualizar la revisión. Un doble envío aplica el lote una sola vez. Auditoría agrupa los cambios por movimiento.
- La [migración 24](web/database/migrations/2026_12_16_000100_create_personal_movement_tables.php) crea tres tablas privadas. El [DDL para bases vacías](web/database/ddl/smartwallet.mysql.sql) contiene las 43 tablas y el historial de migraciones.

La [aceptación de la 1.6.0](ACEPTACION_1_6.md) incluyó 281 pruebas con 3.823
comprobaciones, 100.000 movimientos, Chrome con zoom al 200 %, instalación
limpia y actualización desde la 1.5.1. Consulta la
[guía para actualizar con datos existentes](INSTALACION_LOCAL.md#actualizar-a-170-con-datos-existentes).

## [1.5.1] — 2026-12-15

Ajuste de presentación del listado de Movimientos, comprobado en desarrollo local.

- Bajo cada importe aparece el saldo posterior de la cuenta según sus apuntes reales, incluidos los que ocultan los filtros y la paginación. Los empates de fecha se resuelven por orden de registro.
- Las transferencias internas muestran origen y destino. Las transferencias entre proyectos solo muestran la cuenta local. Las tarjetas distinguen deuda e importe a favor.
- En móvil se agrupan las líneas de concepto, categoría, cuenta e importe. Se ha reforzado el contraste de las transferencias en el listado.
- Se conservan las 23 migraciones y el DDL de 1.5.0. Los saldos se calculan al consultar la página, sin guardar una copia en cada movimiento.

Se superaron 235 pruebas con 2.999 comprobaciones. Se verificaron los
[saldos históricos](web/tests/Feature/MovementManagementTest.php) y el
[rendimiento con 100.000 movimientos](PRUEBAS_RENDIMIENTO.md#saldo-tras-cada-movimiento-en-151).
En Edge se revisó el listado entre 360 y 1.540 px, en tema claro y oscuro.

## [1.5.0] — 2026-12-15

Mejora funcional de adelantos y compensaciones, comprobada en desarrollo local.

- **Finanzas → Adelantos** agrupa los pagos por persona o entidad externa. Los gastos admiten adelantos totales, parciales y correcciones de meses anteriores.
- Se puede registrar un reembolso, vincular parte de un ingreso existente o asumir un importe como gasto propio.
- Las aportaciones admiten reparto por antigüedad o manual, pago posterior de diferencias e imputación opcional al presupuesto de un mes y una categoría.
- Los informes, el resumen, los presupuestos, los cierres y el calendario distinguen los pagos del gasto propio. Cada usuario decide si incluye el pendiente en su patrimonio por proyecto.
- Se incorporan filtros, exportación CSV, historial de operaciones y revisión antes de anular o desvincular. Las operaciones activas protegen los movimientos relacionados frente a ediciones y borrados incompatibles.
- La migración incremental añade cinco tablas. El DDL para una instalación vacía incluye las 40 tablas y las 23 migraciones.

La [aceptación local](ACEPTACION_1_5.md) incluye 233 pruebas con 2.934 comprobaciones,
la actualización desde 1.4.1 con datos ficticios y los recorridos en Edge.

## [1.4.1] — 2026-12-14

Ajuste de interfaz en desarrollo local.

- SweetAlert2 se instala con npm y se sirve desde Vite. Los diálogos muestran la acción, el elemento afectado y sus consecuencias en el tema activo.
- El foco inicial está en **Cancelar**. Se puede cerrar con Escape o pulsando fuera del diálogo. Se conserva la acción elegida en los formularios con varios botones.
- Las confirmaciones de éxito aparecen durante cuatro segundos sin mostrar importes. El temporizador se pausa al situar el puntero o el foco en el aviso.
- Se conservan en la página los errores, las instrucciones de recuperación y los avisos financieros que requieren revisión. Se mantiene la protección al salir con un orden de categorías sin guardar.
- El DDL sigue siendo compatible con las 22 migraciones existentes.

Comprobado en Docker con 178 pruebas y 1.804 aserciones. Se revisó la
[interfaz en Edge](FUTURAS_VERSIONES.md#comprobaciones-en-desarrollo)
con Vite y con los recursos de producción servidos localmente.

## [1.4.0] — 2026-12-08

Mejora funcional de navegación y organización de categorías.

- Menú lateral fijo en escritorio y desplegable en móvil. El navegador recuerda los grupos abiertos por usuario y tipo de pantalla. Se mantienen los permisos, el selector de proyectos y los controles de perfil, apariencia y sesión.
- Los propietarios y administradores pueden reordenar categorías y subcategorías por arrastre o con flechas, plegar las subcategorías y guardar o cancelar varios cambios sin recargar la página.
- El guardado detecta cambios simultáneos y conserva la propuesta en pantalla si falla. Los selectores respetan el orden del proyecto, incluido el formulario de créditos.
- Se mantiene el esquema de las 22 migraciones existentes. El DDL sigue siendo compatible.

Comprobado en local con 177 pruebas y 1.776 aserciones. Se revisó la interfaz en Edge con teclado, ratón y entrada táctil simulada.

## [1.3.8] — 2026-12-07

Ajuste de seguridad. Contenedor de pruebas aislado, límites de recursos y ejecución de Laravel y Vite sin privilegios durante el servicio. Se conserva la configuración del MySQL local. El esquema y sus 22 migraciones siguen vigentes.

La instalación limpia genera la clave antes de iniciar sesión. El servidor conserva el puerto de Compose al construir enlaces y omite las rutas de recuperación en su salida habitual. Se separan los límites de acceso, registro y recuperación. Es posible revocar «Recordarme» aunque ya no aparezcan otras sesiones.

## [1.3.7] — 2026-12-07

Ajuste de seguridad. La purga conserva actor, fecha, operación e importes. Se incluye una vista previa para el historial anterior. Correcciones de CSV, confirmaciones, límites de consultas y recuperación por lotes.

## [1.3.6] — 2026-12-07

Ajuste de seguridad. Actualización de los bloqueos de PHP y Node, instalación reproducible y aislamiento del servidor de recursos. Las auditorías de Composer y npm no detectaron avisos en esta revisión.

## [1.3.5] — 2026-12-07

Ajuste de seguridad. Dominio de recuperación controlado, enlaces vinculados a la cuenta, límites por identidad y revocación de accesos recordados. Se mantiene el registro abierto.

## [1.3.4] — 2026-12-07

Ajuste de seguridad. Las nuevas instalaciones generan claves privadas. Se elimina el alta de demostración, se restringen los registros y se documenta la actualización de volúmenes existentes.

## [1.3.3] — 2026-12-05

- [Cuatro roles por proyecto](ROLES_Y_PERMISOS.md). El creador conserva la
  propiedad y los demás propietarios pasan automáticamente a administradores.
- Alta con rol seleccionable, salida voluntaria y registro de los cambios de acceso.
- El lector consulta las finanzas activas. Se restringen la edición, los correos
  de otros participantes, las exportaciones, la papelera y la auditoría.
- DDL e inicializador actualizados a 35 tablas y 22 migraciones.

## [1.3.2] — 2026-12-05

- [Transferencias entre proyectos](TRANSFERENCIAS_ENTRE_PROYECTOS.md) puntuales
  o recurrentes, con registro conjunto, permisos, calendario, papelera e informes
  por periodo. Los presupuestos de los dos proyectos permanecen independientes.
- Migración, DDL e inicializador actualizados a 35 tablas y 21 migraciones.

## [1.3.1] — 2026-12-05

- [Patrimonio financiero por proyecto](PATRIMONIO_1_3_1.md) en el resumen y en
  la pestaña Patrimonio. Desglosa cuentas, inversiones, tarjetas y capital
  pendiente. Permite incluir las cuentas archivadas en una consulta.
- Se conserva el esquema del bloque de créditos.

## Bloque de créditos de 1.3.0 — 2026-12-04

- [Créditos por proyecto](CREDITOS_1_3.md), cuadro de amortización, cuotas en
  calendario, vinculación de gastos existentes y pagos anticipados. El simulador
  compara plazo y cuota con aportaciones únicas o periódicas y comisiones.
- Desglose del capital, los intereses, las comisiones y el impacto presupuestario
  en informes y CSV. DDL y asistente de instalación actualizados a 20 migraciones.

## [1.2.2] — 2026-12-04

- El panel del proyecto y la lista de cuentas muestran las activas por defecto.
  Si hay cuentas archivadas, en `Cuentas` aparece un botón con su número para
  mostrarlas u ocultarlas. Los propietarios pueden reactivarlas con su historial.
- Ambos ajustes de la serie 1.2 mantienen el esquema de base de datos.

## [1.2.1] — 2026-12-04

- La S de SmartWallet identifica las pestañas, los favoritos y los accesos
  directos desde el inicio de sesión, el registro y todas las páginas privadas.
  Se incluye el icono en SVG, ICO con cinco tamaños y PNG para móviles.

## [1.2.0] — 2026-09-24

Segunda evolución funcional de SmartWallet, centrada en la lectura rápida del
presupuesto, su desglose y la adaptación de cada proyecto.

### Añadido

- Temas `Automático`, `Claro` y `Oscuro`, con preferencia guardada por usuario y
  aplicada a toda la interfaz.
- Tarjeta equilibrada en `Mis proyectos` con presupuesto disponible, progreso,
  gasto neto y porcentaje consumido del mes actual.
- Límites opcionales por subcategoría, desglose desplegable e importe principal
  todavía sin asignar.
- Campos personalizados por proyecto de texto corto, número decimal, fecha o
  sí/no, con un máximo de diez activos.
- Cinco campos vacíos de ejemplo en cada proyecto: número de factura, fecha de
  garantía, gasto deducible, método de compra y cobertura del seguro.
- Valores personalizados en movimientos, planificaciones y recurrencias, además
  de filtros específicos, exportación CSV y auditoría.

### Cambiado

- Los gastos con subcategoría consumen simultáneamente sus límites principal y
  secundario; las devoluciones reducen ambos consumos.
- La copia de presupuestos entre meses conserva también los límites secundarios,
  respetando los alcances `Solo este mes` y `Este mes y próximos`.
- Las categorías archivadas mantienen su lectura histórica sin admitir límites
  nuevos.
- La portada calcula los presupuestos de todos los proyectos mediante un número
  fijo de consultas y nunca crea meses implícitamente al consultar archivos.
- La DDL consolidada reproduce las 33 tablas y registra las 19 migraciones de la
  instalación actual.

### Validado

- 124 pruebas automáticas y 985 aserciones superadas en `smartwallet_test`.
- 148 archivos PHP aceptados por Laravel Pint y compilación Vite de producción
  completada.
- Composer Audit y npm Audit sin vulnerabilidades conocidas.
- DDL y migraciones comparadas con tablas, columnas, índices y claves foráneas
  equivalentes.
- Temas e interfaces revisados en 1440, 720 y 360 px, con navegación por teclado,
  foco visible, contraste AA y ausencia de desbordamiento global.

## [1.1.1] — 2026-09-23

Entrega correctiva sin funciones nuevas, destinada a completar la distribución
reproducible de SmartWallet 1.1.

### Añadido

- DDL consolidado para recrear una base 1.1.1 vacía con sus 31 tablas, índices,
  claves foráneas y las 17 migraciones registradas.
- Inicializador seguro de PowerShell que solo importa el DDL sobre una base
  `smartwallet` sin tablas.
- Instrucciones para utilizar e incluir la DDL canónica al instalar o empaquetar
  SmartWallet en otro equipo.

### Validado

- DDL importado desde cero y comparado con el esquema Laravel: 31 tablas, 277
  columnas, 219 entradas de índices y 84 claves foráneas idénticas.
- Laravel reconoce las 17 migraciones del DDL y no intenta volver a ejecutarlas.

## [1.1.0] — 2026-09-23

Primera evolución funcional de SmartWallet, centrada en planificar operaciones
sin mezclarlas con la contabilidad real.

### Añadido

- Calendario financiero selectivo por proyecto con cuadrícula mensual en
  escritorio y agenda cronológica en móvil.
- Planificaciones puntuales de gastos, ingresos, transferencias y aportaciones,
  con vencimiento, cancelación y conversión controlada en movimientos reales.
- Proyección de apariciones recurrentes futuras sin crearlas ni contabilizarlas
  antes de su fecha.
- Opción `Mostrar en el calendario` para movimientos manuales, desactivada por
  defecto y disponible para todos sus tipos.
- Estados previsto, hoy, vencido, realizado, cancelado y omitido, además de
  puntualidad anticipada, puntual o tardía.
- Filtros de calendario por estado, tipo, cuenta, categoría y miembro.
- Resumen mensual separado entre datos reales y estimados, con gastos e ingresos
  pendientes y presupuesto disponible previsto.

### Cambiado

- El cálculo de fechas recurrentes se centraliza en un único servicio compartido
  por el generador automático y el calendario.
- La navegación del proyecto incorpora `Calendario` entre movimientos y
  presupuesto.
- Etiquetas, auditoría y permisos admiten planificaciones puntuales manteniendo
  el aislamiento estricto entre proyectos.

### Validado

- 111 pruebas automáticas y 860 aserciones superadas en `smartwallet_test`.
- 136 archivos PHP aceptados por Laravel Pint y compilación Vite de producción
  completada.
- Migración desde 1.0 comprobada sin incorporar automáticamente movimientos
  antiguos al calendario.
- Interfaz del calendario revisada desde 360 px, con teclado, foco visible,
  contraste AA y redistribución equivalente al zoom del 200 %.

## [1.0.0] — 2026-09-19

Primera versión completa para uso local. El alcance funcional acordado, el ensayo
final con Docker Desktop y los controles de aceptación quedan cerrados.

El producto adopta `SmartWallet` como nombre definitivo. También se renombran los
identificadores técnicos locales sin perder los datos existentes.

### Añadido

- Registro, acceso, cierre de sesión, recuperación de contraseña y gestión del
  perfil y de las sesiones activas.
- Proyectos financieros aislados con propietarios, miembros, archivado y
  propietario creador protegido.
- Cuentas, gastos, ingresos, transferencias, devoluciones y cuenta externa de
  aportaciones a inversiones.
- Categorías y subcategorías propias de cada proyecto, etiquetas y aviso de
  posibles movimientos duplicados.
- Presupuestos mensuales editables, copia automática sin arrastre, cierre de mes
  y destino del sobrante a ahorro o inversión.
- Panel mensual, resumen anual y comparación entre meses y años.
- Objetivos de ahorro, movimientos recurrentes y recuperación idempotente de
  apariciones vencidas al volver a iniciar la aplicación.
- Exportación CSV, papelera de 30 días y auditoría de operaciones sensibles.
- Entorno Docker Compose con bases persistente y de pruebas completamente
  separadas, programador de tareas y correo local mediante Mailpit.
- Guía completa para instalar la aplicación en otro equipo y para trasladar de
  forma controlada una base de datos existente.
- Repositorio oficial con instalación mediante `git clone` y exclusión explícita
  de secretos, bases de datos y artefactos generados.

### Seguridad

- Sesiones cifradas, cookie `HttpOnly` con `SameSite=Strict`, limitación de
  intentos y protección CSRF.
- CSP, HSTS en HTTPS, cabeceras defensivas y prohibición de caché en páginas
  financieras autenticadas.
- Autorización por proyecto, rutas privadas de archivos desactivadas y
  neutralización de fórmulas al exportar CSV.

### Corregido

- La política CSP permite ahora cargar desde el origen local de Vite tanto el
  JavaScript como la hoja de estilos durante el desarrollo. En producción los
  estilos continúan restringidos al propio origen.

### Validado

- 95 pruebas automáticas y 664 aserciones superadas.
- Auditorías de Composer y npm sin vulnerabilidades conocidas.
- Rendimiento comprobado con 100.000 movimientos por proyecto.
- Dieciocho pantallas revisadas desde 360 px, con teclado, foco visible,
  contraste AA y redistribución equivalente al zoom del 200 %.
