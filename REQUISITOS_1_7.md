# SmartWallet 1.7.0 · Presupuestos avanzados

El 17 de diciembre de 2026 se aprobaron las 14 decisiones sobre fondos para
gastos periódicos y presupuestos de eventos y viajes. Esta versión desarrolla
las mejoras 9 y 10 del [plan de entregas](FUTURAS_VERSIONES.md#plan-de-entregas).
La base es la [1.6.0](CHANGELOG.md#160--2026-12-16), commit `5ba0ba7`.

El bloque 1 incorpora el esquema, los permisos y las reglas internas. El
[bloque 2](#bloque-2-gestión-de-fondos) incorpora la gestión de fondos en
Presupuesto. El [bloque 3](#bloque-3-cuotas-y-renovación-de-fondos) automatiza las cuotas,
la recuperación y la renovación de ciclos. El [bloque 4](#bloque-4-pagos-con-fondos-y-presupuesto-mensual)
incorpora pagos y devoluciones con fondos al presupuesto mensual. El
[bloque 5](#bloque-5-eventos-y-viajes) permite planificar eventos y viajes
con un presupuesto propio. El [bloque 6](#bloque-6-gastos-vinculados-a-eventos-y-fondos)
permite vincular los gastos individualmente o en lote. El [bloque 7](#bloque-7-integración-de-fondos-y-eventos)
integra el seguimiento, la exportación y el reparto de sobrantes. El [bloque 8](ACEPTACION_1_7.md)
completó la aceptación local de la 1.7.0 el 20 de diciembre de 2026.

## Decisiones confirmadas

1. **Navegación.** En Presupuesto habrá cuatro pestañas, Mensual, Fondos,
   Eventos y viajes y Cierre mensual. Se conserva el menú lateral.
2. **Tipos de fondo.** Admitir pagos únicos y periódicos. Cada ciclo conserva
   su objetivo, su periodo y sus reservas.
3. **Vencimiento.** Admitir periodos de uno, tres, seis y doce meses y un
   intervalo personalizado en meses. La renovación automática es opcional.
4. **Cuota.** Sugerir la cuota repartiendo el pendiente entre los meses que
   faltan, incluido el del vencimiento. Permitir fijar otra cantidad y hacer
   reservas manuales. La última reserva queda limitada al pendiente.
5. **Saldo inicial.** Admitir una cantidad ya reservada. Se incluye en el
   fondo sin generar ingresos, apuntes ni consumo presupuestario adicional.
6. **Automatización.** Reservar al comienzo de cada mes y recuperar cuotas
   vencidas por orden al arrancar. Mostrar lo recuperado y evitar duplicados.
7. **Presupuesto y banco.** Una reserva reduce el disponible mensual. La cuenta
   bancaria y el patrimonio cambian cuando se registra el pago real.
8. **Fondo insuficiente.** Avisar y permitir el gasto. Solo el exceso sobre
   el saldo reservado consume presupuesto adicional.
9. **Sobrante.** Permitir liberarlo para el presupuesto o conservarlo como
   saldo inicial del ciclo siguiente. El cierre mensual también podrá destinar
   sobrantes a un fondo, junto a las opciones de ahorro e inversión.
10. **Eventos y viajes.** Asignar nombre, color, icono, fechas, presupuesto
    total y límites opcionales por categoría. Distinguir planificado, en curso,
    finalizado y archivado.
11. **Asignación.** Admitir un evento por gasto y asociar la etiqueta
    correspondiente automáticamente. Permitir vincular compras existentes,
    incluso en lote y fuera de las fechas del viaje. Una etiqueta suelta
    por sí sola no acredita que el gasto pertenezca al evento.
12. **Combinación.** Un evento puede tener un fondo asociado. El mismo gasto
    cuenta una vez en el evento y solo su parte sin cubrir en el presupuesto
    mensual. Sin fondo, se conserva el tratamiento normal del gasto.
13. **Avisos.** Señalar el 80 % y el 100 % del límite. Usar SweetAlert2 para
    las confirmaciones y alertas que requieran atención. Se admiten importes
    por encima del presupuesto.
14. **Historial.** Archivar y restaurar fondos y eventos ya utilizados. Solo
    se admite el borrado definitivo de elementos sin uso. Conservar la autoría
    y los cambios de cada operación en la auditoría del proyecto.

## Ejemplos y reglas de cálculo

### Seguro anual

Un seguro de 480 € con doce cuotas de 40 € deja 960 € disponibles cada mes
sobre un presupuesto de 1.000 €, antes de los demás gastos. Al llegar diciembre
hay 480 € reservados y se registra un único pago bancario.

| Pago real | Cubierto por el fondo | Consumo de diciembre, incluida la cuota | Saldo del fondo |
|---|---:|---:|---:|
| 450 € | 450 € | 40 € | 30 € para liberar o conservar |
| 480 € | 480 € | 40 € | 0 € |
| 520 € | 480 € | 80 € | 0 € |

Los importes se calculan en céntimos. Para reservar 100 € en tres meses,
la propuesta reparte 33,34 €, 33,33 € y 33,33 €. El cambio de año mantiene el
saldo acumulado. El dinero gastado con cargo al fondo sigue contando para
alcanzar el objetivo del ciclo.

### Viaje a Italia

Un viaje de 1.500 € acumula 900 € en el fondo. Tras pagar 600 € con cargo al
fondo, quedan 900 € de presupuesto de viaje, 300 € reservados disponibles y
600 € por reservar. Los billetes de febrero pueden pertenecer a un viaje de
julio. El evento muestra el gasto de 600 € aunque se haya pagado por adelantado.

### Criterios de implementación del bloque 1

- Se aplica la parte propia de cada gasto, una vez descontados los adelantos.
  La cobertura es el menor importe entre esa parte y el saldo libre del fondo.
  Las cantidades sin cubrir que ya se pagaron reducen también el pendiente del
  objetivo para evitar reservar de nuevo ese dinero.
- Las devoluciones compensan primero el exceso que consumió presupuesto y
  después reponen el fondo. Si se pagaron 520 € con 480 € cubiertos y se reciben
  50 € en otro mes, se recuperan 40 € de presupuesto y 10 € para el fondo. El
  gasto neto del evento queda en 470 €. Se conserva el cierre histórico anterior
  a la devolución.
- Para un mes se suma al consumo ordinario la reserva automática y manual,
  se restan las liberaciones y se descuenta la cobertura neta del periodo.
  El saldo inicial y los sobrantes asignados en el cierre se tratan por separado.
  Una liberación retroactiva debe respetar el dinero disponible en los meses
  intermedios.
- El cálculo excluye los movimientos en la papelera y recupera su efecto cuando
  se restauran. Se conserva una marca de primer uso aunque se quite el vínculo
  con el último gasto.

## Permisos

| Acción en un proyecto activo | Propietario | Administrador | Miembro | Lector |
|---|:---:|:---:|:---:|:---:|
| Consultar fondos y eventos | Sí | Sí | Sí | Sí |
| Crear, modificar, archivar o restaurar fondos y eventos | Sí | Sí | No | No |
| Modificar reservas, asignar sobrantes y finalizar eventos | Sí | Sí | No | No |
| Registrar gastos, vincular movimientos y gestionar devoluciones | Sí | Sí | Sí | No |
| Eliminar un fondo o evento sin uso y sin vínculos que lo impidan | Sí | Sí | No | No |

Un proyecto archivado se conserva en modo consulta. Al retirar a un usuario
se bloquea el acceso. La [política del proyecto](web/app/Policies/ProjectPolicy.php)
reutiliza los permisos de presupuesto y movimientos.

## Orden de desarrollo

| Bloque | Alcance | Estado |
|---|---|---|
| 1 | Datos, migración, DDL, permisos y reglas contables | [Comprobado en MySQL temporal](#bloque-1-comprobado-en-mysql-temporal) |
| 2 | Pestañas y gestión de fondos, ciclos, objetivo y saldo inicial | [Comprobado en MySQL temporal y Chrome](#bloque-2-gestión-de-fondos) |
| 3 | Cuotas automáticas, renovación, recuperación al arrancar y aviso | [Comprobado en MySQL temporal y Chrome](#bloque-3-cuotas-y-renovación-de-fondos) |
| 4 | Registro, edición, devoluciones, papelera y efecto de los fondos en Presupuesto | [Comprobado en MySQL temporal y Chrome](#bloque-4-pagos-con-fondos-y-presupuesto-mensual) |
| 5 | Alta, edición, límites y estados de eventos y viajes | [Comprobado en MySQL temporal y Chrome](#bloque-5-eventos-y-viajes) |
| 6 | Eventos y fondos vinculados, etiquetas y edición individual y en lote | [Comprobado en MySQL temporal y Chrome](#bloque-6-gastos-vinculados-a-eventos-y-fondos) |
| 7 | Resumen, calendario, favoritos, borradores, filtros, informes, cierre mensual y CSV | [Comprobado en MySQL temporal y Chrome](#bloque-7-integración-de-fondos-y-eventos) |
| 8 | Pruebas de aceptación, accesibilidad, rendimiento, instalación, actualización y entrega | [Comprobado en desarrollo local](ACEPTACION_1_7.md) |

## Bloque 1 comprobado en MySQL temporal

La [migración 25](web/database/migrations/2026_12_17_000100_create_advanced_budget_tables.php)
añade tres índices únicos compuestos sobre identificador y proyecto en
`categories`, `tags` y `movements`. MySQL comprueba las referencias al proyecto
en las nuevas claves foráneas. Las tablas previas conservan sus columnas y filas.

| Tabla nueva | Datos y restricciones |
|---|---|
| `budget_funds` | Identidad, proyecto, categoría y subcategoría opcionales, periodicidad, renovación, primer uso y archivo. |
| `budget_fund_cycles` | Objetivo, saldo de apertura, cuota opcional, inicio, vencimiento y cierre de cada ciclo. |
| `budget_fund_entries` | Cuotas automáticas, reservas manuales, liberaciones, sobrantes del cierre y traspasos entre ciclos. Una referencia por solicitud y una sola cuota automática por mes y ciclo. |
| `budget_events` | Periodo, límite total, etiqueta exclusiva, fondo opcional, finalización, primer uso y archivo. |
| `budget_event_limits` | Un único límite positivo por categoría y evento. |
| `budget_movement_links` | Un vínculo por movimiento, con evento, ciclo de fondo o ambos y el importe cubierto. |

El [registro de reservas](web/app/Actions/Budgets/BudgetFundLedger.php) comprueba
el rol, el estado del proyecto y las cantidades bajo bloqueo. Registra la
operación y su auditoría en la misma transacción. Los [cálculos de cuotas y pagos](web/app/Actions/Budgets/FundAccounting.php)
y las [proyecciones de fondos, eventos y consumo mensual](web/app/Actions/Budgets/AdvancedBudgetBalances.php)
se prueban como servicios internos. Para probar los pagos y los viajes se crean
asociaciones ficticias en la base de pruebas. Su edición desde la aplicación
corresponde a los bloques 4 y 6.

### Verificaciones del 17 de diciembre de 2026

Se utilizó un entorno Docker independiente con MySQL 8.4.11 en memoria.

- Se compararon las definiciones de las tablas de una instalación por migraciones,
  otra por [DDL](web/database/ddl/smartwallet.mysql.sql) y una actualización
  desde la 1.6.0. Las tres coincidieron en 49 tablas con sus índices, 139 claves
  foráneas, 14 restricciones `CHECK` y 25 migraciones.
- Se conservaron las huellas SHA-256 por tabla de las 130 filas de prueba de
  las 42 tablas previas ajenas al historial de migraciones. Se verificaron por
  separado las 24 migraciones anteriores. Se conservaron los favoritos, borradores
  y filtros y el saldo de 80 € tras dos compras de 8 € y 12 € en una cuenta
  con 100 € iniciales.
- Repetir la migración dejó cero cambios pendientes. Con las tablas nuevas vacías
  se revirtió únicamente la migración 25 y se volvió a aplicar. Con datos nuevos
  la reversión se detuvo antes de eliminar la primera tabla.
- Dos procesos de PHP intentaron registrar la misma cuota mensual con referencias
  diferentes. Solo quedó una reserva de 40 € y una entrada de auditoría. El saldo
  bancario se mantuvo en 80 €. También se simuló un fallo de auditoría para
  comprobar la reversión de la reserva y de la marca de primer uso.
- Las [11 pruebas del bloque](web/tests/Feature/AdvancedBudgetFoundationTest.php)
  verifican los ejemplos, los cuatro roles, los vínculos entre proyectos,
  el redondeo, las devoluciones, la papelera, la asignación del sobrante y
  la protección del historial. La suite completa superó 292 pruebas con 3.992
  comprobaciones. Laravel Pint validó 246 archivos PHP.

## Bloque 2 Gestión de fondos

### Uso en el proyecto

1. En **Presupuesto → Fondos**, elige **Nuevo fondo**. La navegación conserva
   el mes consultado para volver a **Mensual** o **Cierre mensual**.
2. Asigna nombre, icono y color. Puedes elegir una categoría de gasto del
   proyecto y una de sus subcategorías. Al cambiar de categoría desaparecen
   las opciones que ya no sean válidas. Las categorías archivadas solo pueden
   conservarse en los fondos que ya las tenían.
3. Indica el objetivo, el dinero ya reservado, el mes de inicio y la fecha
   de vencimiento. El inicio predeterminado es el mes en curso. Elige pago
   único o periódico. Para un intervalo personalizado indica los meses entre
   pagos. La renovación automática solo se ofrece para pagos periódicos.
4. Deja vacía la cuota mensual para calcularla o introduce una cuota fija.
   La vista previa se actualiza al escribir. Con 480 € de objetivo y 120 €
   reservados al inicio, en doce meses corresponde reservar 30 € al mes.
   Si eliges 20 €, la vista previa avisa de que faltarán 120 € al vencer.
5. Guarda el fondo. Cada tarjeta muestra el último ciclo, el dinero disponible,
   el avance hacia el objetivo, el pendiente, la fecha y la próxima cuota.
   Abre **Detalles del ciclo** para consultar el inicio, el saldo inicial,
   la modalidad de cuota, los pagos y la categoría. Los fondos se ordenan
   por vencimiento y los archivados se consultan por separado.

### Protección y alcance

- Propietarios y administradores pueden crear, editar, archivar y restaurar
  fondos. Los demás participantes y los proyectos archivados tienen acceso
  de lectura. El historial registra la autoría y los valores anteriores y nuevos.
- Tras una reserva o pago vinculado se protegen el inicio y el saldo inicial.
  El nuevo objetivo debe cubrir lo reservado y la parte pagada sin cobertura.
  El servidor comprueba el proyecto y el ciclo abierto antes de guardar.
- Archivar conserva los datos y permite restaurar el fondo. Solo se puede
  eliminar definitivamente un fondo sin uso ni eventos vinculados.
  Archivar y eliminar requieren confirmación con SweetAlert2.
- El bloque 2 guardaba la configuración de las cuotas y las renovaciones
  con el esquema de la migración 25. El [bloque 3](#bloque-3-cuotas-y-renovación-de-fondos)
  incorpora la ejecución automática y el bloque 4 permite vincular los pagos.

### Comprobaciones del bloque 2

- Las [nueve pruebas de gestión](web/tests/Feature/BudgetFundManagementTest.php)
  comprueban navegación, importes, fechas, categorías, permisos, archivo,
  auditoría, selección del ciclo y separación entre proyectos y fondos.
- En MySQL temporal, la suite completa superó 301 pruebas con 4.212
  comprobaciones. Laravel Pint validó 250 archivos PHP y Vite compiló los
  recursos con las versiones del archivo de bloqueo.
- En Chrome con datos ficticios se comprobó el formulario a 360, 768, 820,
  1.050 y 1.440 px, la lista en los temas claro y oscuro, las previsiones,
  la edición, el archivo, la restauración, la cancelación del borrado y la
  eliminación de un fondo sin uso. Se verificó el regreso al mes de cierre
  original. La base de datos habitual quedó fuera del entorno de pruebas.

## Bloque 3 Cuotas y renovación de fondos

### Consulta y recuperación

En **Presupuesto → Fondos** cada tarjeta indica la próxima cuota y su mes.
Abre **Ciclos y reservas** para recorrer el ciclo actual y los anteriores.
Cada ciclo muestra el objetivo, el saldo inicial, el importe utilizado y el
disponible. Las reservas se ordenan por mes, en páginas de doce. La fecha y
la hora junto a cada reserva indican cuándo se registró.

Si el planificador se detiene entre agosto y diciembre, un fondo trimestral de
120 € con inicio en agosto, vencimiento el 31 de octubre y renovación activa
recupera cinco cuotas de 40 €. Cada cuota queda en su mes original. El ciclo
de agosto a octubre conserva 120 € y el de noviembre a enero acumula 80 €.
Queda una cuota de 40 € para enero. Las cuentas bancarias conservan su saldo.

- **Resumen** y **Fondos** muestran el mismo aviso de recuperación, con el total
  reservado, el número de cuotas y las renovaciones. **Ver meses e importes**
  despliega el detalle y **Consultar el fondo** abre el historial de ciclos.
- El aviso se genera al recuperar actividad durante el arranque, al recuperar
  meses anteriores o al registrar con retraso desde el día 2 la cuota de un
  ciclo existente antes de empezar el mes. Una ejecución sin novedades no
  genera avisos. El estado del planificador queda para una [mejora futura](FUTURAS_VERSIONES.md#supervisión-del-planificador).
- Propietarios, administradores y miembros ven el aviso. **Marcar como revisado**
  está disponible para propietarios y administradores del proyecto activo.
  Lo retira del resumen y de Fondos para todos. El historial sigue accesible
  para los cuatro roles.

### Reglas del planificador

- El [planificador](web/routes/console.php) comprueba cada minuto si hay cuotas
  pendientes desde las 00:00 del día 1 en Madrid. El [arranque local](.docker/php/start.sh)
  ejecuta `php artisan smartwallet:generate-funds --recovery` después de migrar.
  Si el fondo comienza en un mes pasado, la vista previa avisa de que se
  recuperarán sus cuotas. Los fondos que comienzan en el futuro esperan al
  primer día de su mes de inicio.
- El [proceso automático](web/app/Actions/Budgets/GenerateDueBudgetFunds.php)
  revisa hasta 24 meses por fondo y ejecución, en orden cronológico. Si queda
  trabajo, continúa al minuto siguiente. Solo reserva el pendiente. Tiene en
  cuenta el saldo inicial, las reservas anteriores y los gastos ya pagados.
  Si el objetivo ya está cubierto, deja constancia del mes revisado. Una
  liberación posterior no vuelve a generar la cuota del mismo mes.
- El primer día del mes posterior al vencimiento se abre otro ciclo si se
  activó la renovación. Mantiene el objetivo, el intervalo y la cuota fija
  o calculada. Ajusta el día de vencimiento a los meses cortos y recupera
  el día original cuando es posible. Así, al 31 de enero de 2026 le siguen
  el 28 de febrero y el 31 de marzo. Cada nuevo ciclo empieza a cero.
  El saldo del anterior se conserva para su asignación posterior.
- Los fondos y proyectos archivados quedan en pausa. Al restaurarlos se
  retoman las cuotas desde el mes de restauración. Se omiten los periodos
  archivados y se mantiene la fecha de referencia del vencimiento.
  El vencimiento no puede adelantarse a un mes anterior a la última cuota
  automática registrada.
- Cada fondo se procesa en su propia transacción. Se bloquean el proyecto,
  el fondo y el ciclo. El [registro de reservas](web/app/Actions/Budgets/BudgetFundLedger.php)
  y la restricción única por ciclo y mes protegen frente a ejecuciones
  simultáneas. Si falla el aviso o la auditoría, se revierte ese fondo,
  se continúa con los demás y el comando comunica el fallo. El planificador
  reintenta el trabajo pendiente.
- Las reservas quedan registradas y disponibles para el cálculo interno
  del mes. El [bloque 4](#bloque-4-pagos-con-fondos-y-presupuesto-mensual) incorpora
  su efecto a la vista mensual y permite
  asociar pagos, corregirlos, registrar devoluciones y gestionar la papelera.

### Comprobaciones del bloque 3

- La [migración 26](web/database/migrations/2026_12_17_000200_add_budget_fund_schedule.php)
  añade `processed_through_month` y `anchor_day` como columnas opcionales.
  En MySQL temporal se comprobó que la actualización desde la migración 25
  conservó los datos ficticios del usuario, proyecto, cuenta, fondo y ciclo.
  Se comparó el esquema actualizado con el [DDL para bases vacías](web/database/ddl/smartwallet.mysql.sql).
  Coincidieron 49 tablas, 139 claves foráneas, 14 restricciones `CHECK` y
  26 migraciones.
- Se ejecutaron dos recuperaciones simultáneas del ejemplo trimestral y se
  repitió la tarea con Artisan y el planificador. Se guardaron cinco cuotas,
  una renovación y un aviso. No se generaron movimientos ni apuntes bancarios.
- Las [12 pruebas de automatización](web/tests/Feature/BudgetFundAutomationTest.php)
  cubren la medianoche de invierno y verano, el cambio de año, el redondeo,
  las cuotas fijas, el archivo, la renovación, la recuperación de 26 meses,
  los permisos, el historial y un fallo al guardar el aviso. La suite completa
  superó 313 pruebas con 4.328 comprobaciones. Pint validó 253 archivos PHP
  y Vite compiló los recursos.
- En Chrome se comprobaron el desglose por teclado, los importes, el cambio
  de ciclo, la vuelta al mes consultado y la revisión del aviso con datos
  ficticios. Se probaron anchos de 360, 768, 1.024 y 1.440 px y se revisaron
  los temas claro y oscuro.

## Bloque 4 Pagos con fondos y presupuesto mensual

### Registro y consulta

1. En **Movimientos**, añade un gasto o edita uno existente. En **Pagar con
   un fondo**, selecciona el ciclo del proyecto o deja **Sin fondo**.
   La [vista previa](web/resources/js/fund-payments.js) muestra cuánto cubre el
   fondo y cuánto consume el pago del presupuesto. Al elegir un ingreso
   desaparece este selector.
2. Si has adelantado dinero, indica el adelanto. De un pago de 100 € con 80 €
   adelantados solo se pueden cubrir 20 €. La cuenta refleja el pago completo.
   Si el gasto es íntegramente un adelanto, elige **Sin fondo**.
3. Guarda el gasto aunque el fondo sea insuficiente. La aplicación avisa de
   la diferencia y muestra el reparto definitivo en **Movimientos**. Un
   borrador recuerda el ciclo elegido y comprueba su disponibilidad al confirmar.
   Guardar el borrador conserva los saldos.
4. Abre **Presupuesto → Mensual**. El desglose explica el consumo del mes
   a partir del gasto propio neto, las reservas, las liberaciones, los pagos
   cubiertos y las devoluciones al fondo.
5. En **Presupuesto → Fondos → Ciclos y reservas**, consulta los pagos del
   ciclo, su parte propia neta y cuánto sigue cubierto tras las devoluciones.
   El concepto lleva al movimiento original. Desde el movimiento puedes
   volver a su ciclo aunque ya se haya renovado.

### Ejemplo comprobado en Chrome

Con un presupuesto de 1.000 € y 440 € reservados antes de este mes, una
cuota de 40 € completa el objetivo de 480 €. Las cuatro operaciones del
ejemplo se realizan en el mismo mes.

| Operación | Cambio en la cuenta | Saldo del fondo | Consumo del mes | Presupuesto disponible |
|---|---:|---:|---:|---:|
| Cuota automática de 40 € | 0 € | 480 € | 40 € | 960 € |
| Pago de 520 € | −520 € | 0 € | 80 € | 920 € |
| Devolución de 50 € | +50 € | 10 € | 40 € | 960 € |
| Liberación del sobrante de 10 € | 0 € | 0 € | 30 € | 970 € |

La devolución recupera primero los 40 € de exceso y repone los 10 € restantes
en el mismo ciclo. Si llega en otro mes, modifica el presupuesto en el mes
de la devolución. El consumo del mes del pago se conserva.

### Ajustes, permisos e historial

- **Ajustar reservas** permite a propietarios y administradores reservar
  dinero o liberar saldo para el mes elegido. La confirmación usa SweetAlert2.
  Cada solicitud tiene una referencia única para evitar duplicados. Un ciclo
  cerrado permite liberar el sobrante y conserva el historial de reservas.
- Las reservas y liberaciones se aplican al total y, si el fondo tiene categoría
  o subcategoría, a sus límites. La cobertura se descuenta en la categoría del
  pago. El [cálculo mensual](web/app/Actions/Budgets/MonthlySpending.php)
  conserva el saldo inicial fuera del consumo. El [detalle de actividad](web/app/Actions/Budgets/FundActivity.php)
  agrupa las variaciones de saldo por ciclo y mes.
- Propietarios, administradores y miembros pueden cambiar o retirar el fondo de
  un gasto. Los [pagos](web/app/Actions/Budgets/FundPayments.php) se guardan en la
  misma transacción que el movimiento, los apuntes y la auditoría. Corregir el
  concepto conserva la cobertura. Cambiar el importe propio, el mes o el ciclo
  obliga a recalcularla sin usar reservas futuras ni dinero ya comprometido.
- Un ciclo cerrado admite gastos de su periodo. Los fondos sin renovación pueden
  cubrir pagos tardíos. Al activar la renovación o cambiar el vencimiento se
  comprueban también los pagos en la papelera, para que sigan perteneciendo al
  ciclo original. Un fondo archivado mantiene los vínculos anteriores sin
  admitir otros nuevos.
- Enviar un pago a la papelera libera su cobertura. Restaurarlo recupera el
  reparto original si sigue habiendo saldo. Al retirar o corregir una devolución,
  o al restaurar un pago, se valida el saldo al cierre de cada mes afectado.
  Si el dinero se reutilizó y falta saldo, se indica el primer mes y el
  importe que falta. La operación se cancela íntegramente.
- El bloque 4 cubre los formularios individuales, el historial y la vista mensual
  de **Presupuesto**. Los pagos vinculados quedan fuera de la conversión a
  cuotas de crédito. El [bloque 6](#bloque-6-gastos-vinculados-a-eventos-y-fondos)
  amplía la edición en lote y el bloque 7 incorpora el resto de vistas,
  incluido el cierre mensual.

### Comprobaciones del bloque 4

- Las [13 pruebas de pagos con fondos](web/tests/Feature/FundPaymentTest.php)
  cubren importes, adelantos, correcciones, devoluciones parciales, papelera,
  permisos, separación entre proyectos, pagos anteriores, subcategorías,
  borradores, renovaciones y ajustes manuales. Se mantiene el esquema de
  26 migraciones del bloque 3.
- En la base MySQL temporal la suite completa superó 326 pruebas con
  4.515 comprobaciones. Pint validó 256 archivos PHP y Vite compiló los recursos.
- En Chrome se verificaron los cálculos del formulario en anchos de 360, 768,
  1.024 y 1.440 px, los temas claro y oscuro, el alta desde móvil, la devolución,
  el historial, la cancelación y confirmación de una liberación y la edición
  posterior del concepto. Solo se utilizaron datos ficticios.

## Bloque 5 Eventos y viajes

1. En **Presupuesto → Eventos y viajes → Nuevo evento**, indica el nombre,
   el icono, el color, las fechas y el presupuesto total. El mes que estabas
   consultando se conserva al volver a **Mensual** o **Cierre mensual**.
2. Puedes fijar límites independientes para las categorías principales de
   gasto. Incluyen sus subcategorías. Deja un campo vacío o a cero para
   quitar el límite. Si se archivó la categoría, puedes mantener o retirar
   su límite anterior.
3. La vista previa muestra el estado, el presupuesto y la suma de límites.
   Si has previsto 800 € para alojamiento y 400 € para comida en un viaje
   de 1.000 €, verás un aviso por los 200 € de diferencia. Podrás guardar
   los dos límites y el total seguirá siendo de 1.000 €.
4. Encontrarás los eventos planificados y en curso en **Activos**. Los
   dos extremos del intervalo se incluyen según la hora del proyecto.
   Al terminar el último día, el evento pasa a **Finalizados**. Puedes
   corregir sus fechas y volverá a la lista correspondiente.
5. Puedes **Finalizar** antes de tiempo un evento en curso. Para editarlo,
   pulsa **Reabrir**. Se volverán a aplicar las fechas originales. **Archivar**
   y **Restaurar** conservan la finalización manual, los importes y la etiqueta.

### Cómo se interpretan los importes

- La tarjeta muestra el disponible, el gasto neto y el consumo de todo el
  evento. Los avisos aparecen al alcanzar el 80 % y el 100 % del total o
  de una categoría. Si se supera el límite, verás cuánto se ha excedido.
  El desglose se abre automáticamente cuando una categoría requiere atención.
- Un gasto vinculado cuenta por su parte propia menos las devoluciones, aunque
  se haya pagado otro mes o con un fondo. Los pagos en la papelera quedan
  fuera. Crear un evento por sí solo conserva el saldo de las cuentas y
  el presupuesto mensual.
- Cada evento tiene su propia etiqueta. Si el nombre ya existe, se añade
  un sufijo libre. Desde **Etiquetas** puedes abrir el evento. Su etiqueta
  se renombra, archiva y restaura con él. Usarla por separado no asigna
  un gasto al evento.
- El [bloque 6](#bloque-6-gastos-vinculados-a-eventos-y-fondos) habilita los vínculos de eventos con fondos y gastos
  desde la interfaz, las etiquetas automáticas al vincular y la edición en
  lote. Para verificar los cálculos del bloque 5 se usaron vínculos ficticios.

### Historial y permisos

Todos los participantes pueden consultar los eventos. Propietarios y
administradores pueden gestionarlos en proyectos activos. Solo se puede
eliminar un evento sin uso. Finalizarlo manualmente o vincularle un gasto
impide borrarlo, incluso después de reabrirlo o retirar el vínculo. Si se
elimina un evento sin uso, se conserva su etiqueta cuando otro registro la
utiliza. El historial del proyecto recoge el autor, la acción y los valores
anteriores y posteriores de los cambios manuales.

### Comprobaciones del bloque 5

- Las [ocho pruebas de eventos](web/tests/Feature/BudgetEventManagementTest.php)
  cubren las fechas locales, los límites, los permisos, la separación entre
  proyectos, la auditoría, la recuperación, las devoluciones, la papelera y
  la protección contra el borrado. Se conserva el esquema de 26 migraciones.
- La suite completa superó 334 pruebas con 4.720 comprobaciones en MySQL
  temporal. Pint validó 260 archivos PHP y Vite compiló los recursos.
- En Chrome se comprobaron la lista y el formulario a 360, 768, 1.024 y
  1.440 px, ambos temas, la vista previa, la edición, las confirmaciones
  y su cancelación, la recuperación, el borrado sin uso, los nombres largos
  y la conservación de los datos del formulario tras un error.

## Bloque 6 Gastos vinculados a eventos y fondos

### Registrar una compra

1. En **Presupuesto → Eventos y viajes**, elige un fondo asociado al crear
   o editar el evento si quieres que aparezca como sugerencia. Cambiarlo
   deja intactos los pagos anteriores y sus coberturas.
2. En la tarjeta del evento, abre **Ver gastos → Añadir gasto**. También
   puedes elegir **Evento o viaje** desde un gasto nuevo o existente en
   **Movimientos**. Se admite una compra anterior o posterior a las fechas
   del viaje. El presupuesto mensual sigue usando la fecha real del pago.
3. Si quieres usar la reserva, pulsa **Usar el fondo** o elige un ciclo en
   **Pagar con un fondo**. La aplicación muestra el reparto. Si el fondo
   asociado está archivado o carece de ciclo para ese mes, puedes registrar
   la compra sin usarlo.
4. **Ver gastos** muestra las compras del evento en páginas de 20, con su
   categoría, pago, devoluciones, cobertura neta y consumo mensual neto.
   Pulsa el concepto para localizar el movimiento en su mes original.

Con un presupuesto de viaje de 1.500 € y un fondo de 900 €, comprar billetes
de 600 € con ese fondo deja 900 € de presupuesto de viaje y 300 € de reserva.
Si pagas después un hotel de 500 €, el fondo cubre 300 € y el mes consume
200 € adicionales. Quedan 400 € del presupuesto del viaje. Una devolución
de 250 € del hotel compensa los 200 € y devuelve 50 € al fondo. En el viaje
quedan 650 € disponibles. Cada operación conserva su fecha.

### Cambiar una selección

1. En **Movimientos**, pulsa **Seleccionar**, marca hasta 30 gastos manuales
   compatibles de la página y elige **Editar selección**.
2. Elige por separado si quieres conservar, sustituir o quitar el evento y el
   fondo. Solo se ofrecen ciclos válidos para todas las fechas. Una selección
   que incluye ingresos conserva los vínculos de los gastos sin permitir
   reasignarlos.
3. **Revisar cambios** compara las cuentas, los presupuestos mensuales, los
   eventos, los saldos de los fondos y los cambios de cada movimiento.
   Los pagos que ya pertenecen al ciclo elegido mantienen su cobertura. El
   saldo restante cubre los demás gastos por fecha de compra y, en caso de
   empate, por orden de registro. Cada asignación respeta las reservas y los
   usos posteriores, sin adelantar dinero de otro mes.
4. Al confirmar se vuelven a comprobar los permisos, importes y destinos
   revisados. Si cambió el resultado, revisa de nuevo el lote. Se guarda
   todo en una transacción con su referencia de auditoría. Repetir la misma
   confirmación conserva el resultado original.

### Reglas de los vínculos

- Cada gasto admite un evento y un ciclo. Puedes quitar uno manteniendo el
  otro. La etiqueta del evento se incorpora una sola vez, cuenta para el
  límite de 20 y se retira al quitar o sustituir el evento. Las demás
  etiquetas conservan su selección. Añadir solo una etiqueta sigue sin
  vincular el gasto.
- El evento suma toda la parte propia neta tras adelantos y devoluciones.
  El presupuesto mensual descuenta la cobertura. La papelera suspende el
  efecto del gasto sin perder el vínculo. Una devolución sigue al original.
- Los eventos acabados por fecha admiten compras registradas tarde. Los
  archivados o finalizados manualmente conservan sus gastos. Para incorporar
  otros hay que restaurarlos o reabrirlos. Un borrador solo recuerda la
  elección y vuelve a comprobarla al confirmarse.
- Los gastos con devoluciones o adelantos mantienen la edición individual.
  Se conservan las exclusiones de la edición en lote para operaciones
  especiales. El bloque 7 amplía los filtros, informes y demás vistas.

### Comprobaciones del bloque 6

- Las [nueve pruebas de vínculos](web/tests/Feature/ExpenseBudgetLinkTest.php)
  verifican la asignación y retirada de cada destino, compras anticipadas,
  etiquetas, adelantos, devoluciones, papelera, borradores, permisos, separación
  de proyectos, distribución cronológica, revisión caducada y confirmación repetida.
- En Chrome se verificaron las vistas de 360, 768, 1.024 y 1.440 px. Se
  registraron billetes ficticios por 600 €, se vinculó en lote un hotel de
  500 € y se comprobaron tanto el saldo disponible como la retirada de los
  dos vínculos. También se comprobó la sugerencia de fondo en móvil y el
  cambio de gasto a ingreso en el formulario.
- Pint validó 263 archivos PHP y Vite compiló los recursos. Se mantiene el
  esquema de 26 migraciones. La suite en MySQL temporal superó 343 pruebas
  con 4.907 comprobaciones.

## Bloque 7. Integración de fondos y eventos

### Seguimiento del presupuesto

El resumen del proyecto, **Mis proyectos**, el calendario, los informes y el
cierre mensual distinguen el gasto neto del consumo del presupuesto. Las
reservas consumen presupuesto y las liberaciones lo recuperan. Al pagar,
solo se descuenta la parte que aún no estaba cubierta. Las devoluciones
recuperan primero esa parte y reponen el fondo con el resto.

| Ejemplo con un presupuesto de 1.000 € cada mes | Gasto neto | Consumo del mes | Presupuesto disponible |
|---|---:|---:|---:|
| Enero, pago de 520 € con 480 € reservados antes de enero | 520 € | 40 € | 960 € |
| Febrero, devolución de 50 € de la misma compra | −50 € | −40 € | 1.040 € |

La devolución de febrero repone 10 € en el fondo. El gasto neto del evento
queda en 470 €. El cierre de enero conserva sus cifras. La cuenta refleja
la salida de 520 € y la entrada de 50 € en sus respectivas fechas.

- **Calendario** conserva las reglas de visibilidad. Vincular un gasto a un
  fondo o evento no lo añade al calendario. El disponible recoge el consumo
  de todo el mes, incluidos los gastos que se dejan fuera del calendario.
- Los **favoritos** guardan el evento y el fondo. Al usarlos se propone el
  ciclo vigente para la fecha actual. Los **borradores** conservan el ciclo
  concreto de la compra. Si una selección deja de estar disponible, la
  aplicación avisa para que se revise antes de registrar el gasto.
- **Movimientos**, filtros guardados e informes mensuales, anuales y comparados
  permiten combinar fondo y evento. Se incluyen las devoluciones del gasto
  vinculado, incluso en otro periodo. La etiqueta por sí sola no acredita
  la pertenencia al evento. Los elementos archivados conservan su historial.
- En informes filtrados por cuenta, miembro, etiqueta o evento se consideran
  los pagos y devoluciones que coinciden. Las reservas del fondo carecen de
  esos atributos. Se incluyen al consultar el fondo o su categoría sin esos
  otros filtros. El presupuesto de referencia sigue siendo el del proyecto.
- El **CSV** incorpora evento, fondo, vencimiento del ciclo, cobertura,
  devolución al fondo, consumo mensual y presupuesto recuperado. Las
  devoluciones previas cuentan en el reparto aunque queden fuera del filtro.
  Los movimientos en la papelera carecen de efecto actual en el presupuesto.

### Repartir el sobrante

1. En **Presupuesto → Cierre mensual**, elige un mes terminado. En **Reservar
   sobrante en un fondo** selecciona el destino y el importe. Se muestran
   fondos activos con un ciclo abierto que ya había empezado ese mes y que
   aún tiene importe pendiente. Es suficiente una cuenta en el proyecto.
2. Confirma la reserva. **Todavía disponible** descuenta todas las asignaciones
   a fondos, ahorro e inversión. Los tres destinos comparten el mismo límite.
   El cierre conserva el resultado mensual y enlaza cada reserva con su ciclo.
3. En **Fondos → Ciclos y reservas → Ciclo anterior** puedes conservar el saldo
   allí, liberarlo al presupuesto o pasar una parte al ciclo inmediatamente
   posterior si ya empezó. El máximo protege el saldo de los pagos históricos
   y respeta el objetivo pendiente del destino. La operación mantiene los
   saldos bancarios y el consumo de ambos meses.
4. El historial registra una salida y una entrada, vinculadas en la auditoría.
   La tarjeta y el historial suman la entrada al saldo inicial. La edición
   conserva el importe original de apertura. Reenviar la misma confirmación
   no duplica el traslado.

La [migración 27](web/database/migrations/2026_12_17_000300_add_budget_fund_carryovers.php)
amplía los tipos de reserva para registrar ambos lados del traspaso. Impide
retirarlos si ya existen operaciones que los usan. Para actualizar una
instalación con datos se aplican las migraciones. El
[DDL](web/database/ddl/smartwallet.mysql.sql) es para bases vacías.

### Comprobaciones del bloque 7

- Las [pruebas de integración](web/tests/Feature/AdvancedBudgetIntegrationTest.php)
  cubren los cálculos por mes y año, devoluciones fuera del filtro, CSV,
  permisos, favoritos, borradores, cierre, auditoría y reintentos.
- MySQL temporal permitió aplicar, revertir y reaplicar la migración 27.
  Al importar el DDL en un segundo esquema vacío se registraron las 27
  migraciones y se crearon 49 tablas. Las definiciones de las 497 columnas
  coincidieron con las de la base creada mediante Laravel.
- En Chrome se probó una reserva de 125,45 € sobre 1.000 €, se verificaron
  los 874,55 € disponibles y se canceló otra reserva con Escape. Se pasaron
  35,20 € al ciclo siguiente y se comprobó el saldo inicial en la tarjeta y
  en el historial. También se registró un gasto desde un favorito, con fondo,
  evento y calendario, y se conservaron ambos filtros al cambiar de informe.
- Diez pantallas se revisaron a 360, 768, 1.024 y 1.440 px en temas claro y
  oscuro sin desbordamiento horizontal de página. Vite compiló los recursos.
- La suite completa en MySQL temporal superó 349 pruebas con 5.041
  comprobaciones. Pint validó 266 archivos PHP.

## Bloque 8. Aceptación y entrega local

La [aceptación de la 1.7.0](ACEPTACION_1_7.md) recoge las pruebas del seguro
anual y del viaje, la instalación y la actualización desde la 1.6.0. Incluye
la comprobación del traspaso a medianoche en Madrid, navegación por teclado,
zoom al 200 %, exportación y rendimiento con 100.000 movimientos.
