# SmartWallet 1.9.0 · Personalización, patrimonio y simulación

El 22 de diciembre de 2026 se aprobaron las catorce decisiones de esta entrega.
El desarrollo parte de la [1.8.0](CHANGELOG.md#180--2026-12-22), commit
`547e4f9`. El bloque 1 preparó los datos, los permisos y las reglas de cálculo.
Los bloques 2 y 3 permiten elegir entre doce tarjetas para personalizar el
resumen de cada proyecto. Los bloques 4 y 5 permiten reconstruir y consultar
el patrimonio histórico. El bloque 6 calcula las proyecciones del simulador.
El bloque 7 permite crear, consultar y comparar escenarios privados.
El [bloque 8](ACEPTACION_1_9.md) cierra la validación local y actualiza la
versión visible a 1.9.0. El despliegue en el servidor se gestiona por separado.

## Decisiones confirmadas

1. **Personalización.** Cada usuario tendrá su propia distribución en cada proyecto.
2. **Vista inicial.** Al entrar por primera vez o restablecer el panel se conservará el resumen actual.
3. **Orden.** Arrastre y flechas para reordenar. Guardar confirmará todos los cambios a la vez. Cancelar recuperará el estado guardado.
4. **Tamaño.** Ancho completo o media anchura en bloques compatibles. En móvil se apilarán en el orden elegido.
5. **Avisos.** Las alertas operativas y de recuperación permanecerán visibles con cualquier distribución.
6. **Patrimonio.** Se reconstruirá desde los registros existentes, incluidas las correcciones retroactivas.
7. **Frecuencia.** Cierres diarios, mensuales o anuales según el periodo consultado.
8. **Archivadas.** Se conservará el historial de las cuentas archivadas y se permitirá filtrar su inclusión.
9. **Referencia.** Media de los últimos seis meses naturales completos, intervalo alternativo o importes manuales.
10. **Duración.** De uno a 120 meses por escenario.
11. **Escenarios.** Cada persona podrá crear, guardar, editar, duplicar y eliminar sus propios escenarios dentro del proyecto.
12. **Comparación.** Hasta tres escenarios a la vez además de la situación real.
13. **Permisos.** Propietario, administrador, miembro y lector gestionan sus propios ajustes y escenarios. Se conserva la lectura en proyectos archivados.
14. **Aislamiento.** Ningún cambio hipotético crea o modifica datos financieros reales.

## Plan de trabajo

| Bloque | Objetivo | Estado |
|---|---|---|
| 1 | Requisitos, reglas de cálculo, permisos y estructura de datos | [Comprobado en MySQL temporal](#comprobaciones-del-bloque-1) |
| 2 | Personalizar el panel, ordenar, guardar, cancelar y restablecer | [Comprobado en local](#bloque-2-personalización-del-resumen) |
| 3 | Incorporar las tarjetas nuevas y adaptar el panel a móvil y teclado | [Comprobado en local](#bloque-3-tarjetas-del-resumen) |
| 4 | Reconstruir activos, deudas y adelantos en cada fecha | [Comprobado en MySQL temporal](#bloque-4-patrimonio-histórico) |
| 5 | Mostrar evolución, extremos, variaciones y desglose del patrimonio | [Comprobado en local](#bloque-5-evolución-del-patrimonio) |
| 6 | Proyectar los cambios económicos mes a mes y resumirlos por año | [Comprobado en MySQL temporal](#bloque-6-motor-del-simulador) |
| 7 | Gestionar, comparar y visualizar los escenarios en Finanzas → Simulador | [Comprobado en navegador y MySQL temporal](#bloque-7-simulador-de-escenarios) |
| 8 | Validar funcionalidad, accesibilidad, rendimiento, DDL, actualización y entrega | [Comprobado en desarrollo local](ACEPTACION_1_9.md) |

## Bloque 1. Datos privados y permisos

La [migración 30](web/database/migrations/2026_12_22_000100_create_personal_planning_tables.php)
añade dos tablas vacías. Ambas se vinculan por proyecto y usuario a una
pertenencia en `project_members`. La reversión se cancela antes de eliminar
ninguna tabla si cualquiera de las dos contiene datos.

- **dashboard_preferences** guarda una única distribución por persona y
  proyecto. La posición en la lista determina el orden. Cada bloque tiene
  una clave estable, ancho y visibilidad. La selección de indicadores es
  independiente de los objetivos y preferencias de la 1.8.0.
- **financial_scenarios** guarda el nombre, el mes de inicio, la duración,
  la referencia y la lista de cambios. Las definiciones se conservan en
  JSON validado dentro del escenario. Las proyecciones se calculan al
  consultar, sin añadir apuntes bancarios, cuotas, reservas o presupuestos.

[PersonalPlanning](web/app/Actions/Planning/PersonalPlanning.php) obtiene
la identidad del usuario y del proyecto autorizados. No admite sustituirlos
mediante los datos del formulario. También limita las lecturas, copias,
cambios, eliminaciones y comparaciones a esa pareja. Una comparación con
alguna selección ajena se rechaza completa. Los importes privados quedan
fuera de la auditoría compartida.

| Situación | Consultar la información propia | Guardar, duplicar o borrar | Consultar la información privada ajena |
|---|---|---|---|
| Cualquier rol con pertenencia activa y proyecto activo | Sí | Sí | No |
| Pertenencia activa en proyecto archivado | Sí | No | No |
| Sin pertenencia o tras la expulsión | No | No | No |

En cada escritura se bloquea el proyecto y se comprueba su estado y la
pertenencia efectiva mediante la [política del proyecto](web/app/Policies/ProjectPolicy.php).
Así se respeta una expulsión o un archivo desde otra sesión. El permiso
personal no amplía los permisos del lector sobre movimientos o presupuestos.

### Distribución inicial del panel

El [catálogo de doce bloques](web/app/Actions/Planning/DashboardLayout.php)
mantiene visibles el resumen mensual, patrimonio, cuentas y últimos
movimientos. Las opciones adicionales son presupuesto, próximos pagos,
categorías, indicadores, créditos, ahorro, adelantos y fondos. Al activar
Indicadores se proponen inicialmente el ahorro mensual y la tasa de ahorro.

La cabecera y los avisos se gestionan fuera del catálogo. Los tres círculos
del mes mantienen el ancho completo. Cada bloque debe aparecer exactamente
una vez en la lista aunque esté oculto. Consultar el panel sin preferencias
no escribe en la base. Restablecer el diseño elimina solo la personalización
de esa persona para ese proyecto.

### Fechas y patrimonio

[NetWorthPeriod](web/app/Actions/Reports/NetWorthPeriod.php) genera fechas de
corte inclusivas en la zona del proyecto. Se tiene en cuenta febrero bisiesto,
el cambio horario, el cambio de año y el último periodo incompleto. Del 31 de
enero al 4 de marzo de 2024 los cortes mensuales son el 31 de enero, el 29 de
febrero y el 4 de marzo. El histórico termina como máximo hoy.

El [bloque 4](#bloque-4-patrimonio-histórico) aplica a estos cortes los
criterios de la [calculadora actual](PATRIMONIO_1_3_1.md). El [bloque 5](#bloque-5-evolución-del-patrimonio)
muestra la gráfica, los extremos, las variaciones y el detalle por fecha.
Las fechas sin información suficiente se identifican y quedan fuera de
los cálculos de variación y extremos.

### Referencia del simulador

La [definición del escenario](web/app/Actions/Planning/ScenarioDefinition.php)
fija las fechas de referencia al guardar. Se usan los seis meses completos
previos al inicio de la simulación o al mes actual, el que ocurra antes.
Así un plan con inicio futuro no incluye meses que aún no han terminado.
También se permite elegir otro intervalo de meses completos o introducir
una referencia manual.

[SimulationBaseline](web/app/Actions/Planning/SimulationBaseline.php) lee
el informe del intervalo y los apuntes de cuenta en la misma transacción.
Un mes completo conocido sin actividad cuenta como cero. Los meses sin
historial y el primer mes si está incompleto se identifican y excluyen del
divisor. Si no queda ninguno, la referencia histórica se devuelve sin
valor. Los importes se expresan en céntimos y cada media se redondea una vez.

| Media mensual de ejemplo | Importe |
|---|---:|
| Ingresos ordinarios | 2.000 € |
| Gasto propio neto | 450 € |
| Ahorro generado | 1.550 € |
| Aportación a inversiones | 100 € |
| Aportación al proyecto común | 800 € |
| Adelantos recuperables todavía sin cobrar | 55 € |
| Variación de liquidez | +595 € |

El ahorro es la diferencia entre ingresos ordinarios y gasto propio.
La liquidez histórica mide las entradas y salidas efectivas de cuentas
corrientes, efectivo y ahorro del proyecto. Incluye los apuntes históricos
de cuentas posteriormente archivadas. Un traspaso entre esas cuentas se
compensa. En la referencia manual se resta la inversión al ahorro y se
suma el ajuste firmado de otros flujos, que vale cero por defecto.

Se admiten cambios puntuales o mensuales de ingresos, gastos, inversión
y aportaciones a ahorro. El importe es positivo y la dirección indica
aumento o reducción. Para financiación nueva se guardan capital, plazo y
tipo. Una amortización solo puede referirse a un crédito del mismo proyecto.
El mes inicial y la duración acotan las fechas de cada cambio. El cálculo
de las cuotas, los efectos acumulados y las advertencias de saldo negativo
se detallan en el [bloque 6](#bloque-6-motor-del-simulador). Las cotizaciones y proyecciones de rentabilidad
se reservan para la serie 2.x.

## Comprobaciones del bloque 1

En Docker con MySQL 8.4 temporal se compararon una instalación por migraciones,
una importación del [DDL actualizado](web/database/ddl/smartwallet.mysql.sql)
y una actualización desde el DDL de `547e4f9`. En las importaciones se omitieron
las instrucciones de crear y seleccionar la base habitual para mantener la
prueba en `smartwallet_test`.

Las tres instalaciones dieron las mismas **52 tablas y 30 migraciones**.
En la actualización solo se aplicó la migración 30. Coincidieron las 121
filas de las 49 tablas de datos anteriores y los 29 registros técnicos.
La prueba conservó las preferencias de estadísticas y los 1.992 € de saldo
tras una compra de 8 € desde una cuenta de 2.000 €. Las tablas nuevas quedaron
vacías y una segunda ejecución no aplicó cambios.

Las [pruebas de permisos](web/tests/Feature/PersonalPlanningTest.php),
las [pruebas de cálculo](web/tests/Feature/PlanningCalculationsTest.php)
y la [prueba del DDL](web/tests/Feature/InstallationSchemaTest.php) sumaron
12 pruebas y 162 aserciones correctas. Pint validó 293 archivos PHP.
La suite completa pasó 432 pruebas con 6.364 aserciones en PHP 8.5.13
y MySQL temporal. No se conectó la aplicación a la base habitual ni al
servidor del HomeLab.

## Bloque 2. Personalización del resumen

En un proyecto activo, abre **Resumen → Personalizar resumen**. El
[editor](web/resources/views/projects/dashboard/editor.blade.php) se introdujo
con los cuatro bloques iniciales. El [bloque 3](#bloque-3-tarjetas-del-resumen)
incorpora las ocho tarjetas adicionales del catálogo.

1. Activa u oculta cada bloque con su interruptor. Puedes ocultarlos todos
   y recuperarlos desde **Elegir bloques**.
2. Usa el asa de seis puntos o los botones de subir y bajar. Al usar los
   botones, el foco acompaña al bloque y se anuncia su nueva posición.
3. Elige **Completo** o **Mitad** para Patrimonio, Cuentas y Últimos
   movimientos. Los tres círculos del Resumen mensual ocupan la fila
   completa. Dos bloques visibles consecutivos de media anchura comparten
   fila en escritorio. Hasta 760 px se apilan en el orden elegido.
4. Comprueba la vista previa. **Guardar cambios** aplica el conjunto en
   una sola operación. **Cancelar**, la cruz o Escape descartan la edición.
   **Restablecer** prepara la distribución inicial y permite revisarla
   antes de guardar. Sin JavaScript se eligen posiciones numéricas y
   **Restablecer y guardar** confirma el cambio directamente.

Los avisos de créditos, recuperaciones, fondos y archivo permanecen fuera
del diseño personal y respetan los permisos existentes. Si se oculta el
mes, **Añadir movimiento** pasa a la cabecera para quien puede registrar
operaciones. Los cálculos de patrimonio y resumen mensual y la consulta
de movimientos recientes se omiten cuando sus bloques no los necesitan.
Se conserva la regla de apertura del presupuesto del mes.

El servidor valida las posiciones, los anchos y la visibilidad. Comprueba
de nuevo el acceso y la revisión guardada dentro de la transacción. Si otra
pestaña ha guardado cambios, el formulario anterior se rechaza y se muestra
un aviso. En el bloque 2 se conservaban los ajustes de las tarjetas aún
no editables al restablecer. Este bloque utiliza la
migración 30 sin cambios adicionales de esquema.

### Comprobaciones del bloque 2

Las [pruebas del editor](web/tests/Feature/DashboardEditorTest.php) utilizan
los campos de la vista Blade. Cubren los cuatro roles, el aislamiento entre
personas y proyectos, el guardado y restablecimiento, los avisos con el
panel vacío, los envíos incorrectos o desactualizados y la pérdida de
acceso o el archivo mientras se edita.

En el navegador se comprobó con datos ficticios el arrastre, la reordenación
por teclado, los interruptores, el ancho de las tarjetas, la vista previa,
la persistencia tras recargar, el descarte y la recuperación del diseño inicial.
Se revisó el diálogo en temas claro y oscuro en vistas de 360 × 760 px
simuladas en el navegador.

La suite completa pasó **437 pruebas con 6.510 aserciones** en PHP 8.5.13
y MySQL temporal. Pint validó 294 archivos PHP. Se comprobó la compilación
de las vistas Blade y de los recursos de Vite. La base de datos habitual
y el servidor del HomeLab quedaron fuera de estas pruebas.

## Bloque 3. Tarjetas del resumen

Abre **Resumen → Personalizar resumen** y activa las tarjetas que te interesen.
Las cuatro iniciales se mantienen al entrar por primera vez. Las ocho nuevas
se pueden combinar a media anchura o a ancho completo. Cada tarjeta incluye
un enlace a la sección donde se puede consultar el detalle.

| Tarjeta | Qué muestra |
|---|---|
| Presupuesto | Disponible, consumo y límite del mes. Comparte las cifras de los círculos aunque se oculten. Marca los umbrales del 80 % y el 100 % y conserva en negativo el exceso. |
| Próximos pagos | Gastos previstos, gastos recurrentes y cuotas de crédito pendientes de hoy y los 29 días siguientes. Se ven los cuatro primeros, el importe del resto desplegable y el total de todos. Cada pago abre su día en el calendario. |
| Categorías | Gasto propio neto por categoría principal desde el día 1 hasta hoy, con sus devoluciones y cargos. Se ven las cuatro primeras, el resto agrupado y el total. |
| Indicadores | Selección personal entre los diez indicadores de Informes. Mantiene sus fórmulas, unidades y objetivos. Una cifra que no se puede calcular aparece como «Sin datos». |
| Créditos | Suma del capital pendiente y detalle de hasta tres créditos activos con su próximo vencimiento. |
| Ahorro | Hasta tres objetivos activos por fecha, con aportaciones menos retiradas, importe objetivo y porcentaje. Excluye la papelera. |
| Adelantos | Importe por recuperar y aportaciones pendientes por separado, con las mismas reglas que en Adelantos. |
| Fondos | Sumas del disponible y lo pendiente de reservar en los últimos ciclos de los fondos activos, con el disponible de hasta tres fondos por vencimiento. |

El total de pagos previstos incluye el importe completo de cada cuota que
saldrá de la cuenta, aunque solo se imputen al presupuesto los intereses.
Excluye ingresos, devoluciones, transferencias, inversiones y operaciones
realizadas, omitidas o canceladas. Se calcula al abrir el resumen. Consultar
esta tarjeta no ejecuta movimientos. El [calendario](web/app/Actions/Calendar/BuildMonthlyCalendar.php)
y el [cálculo de tarjetas](web/app/Actions/Planning/BuildDashboardCards.php)
comparten las reglas de las series y las cuotas.

### Indicadores y controles

- En **Elegir indicadores** marca las cifras que quieres ver. La selección
  inicial es Ahorro mensual y Tasa de ahorro. Con la tarjeta activa hace
  falta elegir al menos un indicador. El servidor también comprueba que no
  haya duplicados ni claves desconocidas.
- Ocultar la tarjeta conserva la selección. Restablecer y guardar devuelve
  las doce tarjetas y sus indicadores a los valores iniciales. Los objetivos
  y preferencias del apartado Informes se mantienen.
- Las pantallas estrechas permiten saltar entre la lista y la vista previa.
  Tabulador recorre los controles, la barra espaciadora cambia las casillas
  y los interruptores e Intro activa los botones. El foco acompaña al bloque
  al moverlo. El orden de lectura coincide con el orden elegido.
- El editor sigue siendo privado para cada persona y proyecto. Un lector
  puede configurar su vista sin recibir permiso de edición financiera. En
  proyectos archivados se mantiene la distribución guardada en modo lectura.

### Comprobaciones del bloque 3

Las [pruebas de tarjetas](web/tests/Feature/DashboardCardsTest.php) y las
[del editor](web/tests/Feature/DashboardEditorTest.php) cubren la selección
privada, los datos vacíos, la corrección por devolución, un adelanto,
el exceso de presupuesto, las retiradas de ahorro, la papelera, los archivos
y los pagos que cruzan el cambio de año. El escenario del 20 de diciembre
incluye el 18 de enero y excluye el 19. Sus cinco pagos suman 90,50 €.

En el navegador se revisaron las doce tarjetas en escritorio y las vistas
de 360 × 760 px simuladas en ambos temas con datos ficticios. Se probó el
cambio de orden y selección por teclado, el aviso por selección vacía, el
guardado, la vuelta desde la vista previa y el acceso desde un pago
desplegado al día correspondiente del calendario.

La suite completa pasó **442 pruebas con 6.589 aserciones** en PHP 8.5.13
y MySQL temporal. Pint validó 296 archivos PHP y se compilaron las vistas
Blade y los recursos de Vite. El bloque 3 conserva las 30 migraciones.
Las comprobaciones se realizaron fuera de la base habitual y del HomeLab.

## Bloque 4. Patrimonio histórico

[BuildNetWorthHistory](web/app/Actions/Reports/BuildNetWorthHistory.php)
reconstruye los cierres diarios, mensuales o anuales en una sola transacción
de lectura. Comprueba la pertenencia al proyecto al consultar. Los cuatro
roles pueden leer el historial, incluso en proyectos archivados. Al retirar
el acceso también se pierde la consulta del historial.

La serie devuelve activos, deudas, patrimonio neto y totales por grupo en
céntimos. El detalle de cuentas y créditos se conserva solo para el cierre
solicitado. La consulta agrupa los cambios por periodo e incorpora al primer
cierre todo el saldo anterior al intervalo. Se vuelve a calcular al consultar,
por lo que editar, enviar a la papelera o restaurar un movimiento actualiza
los cierres afectados. Se excluyen los movimientos previstos y los escenarios
del simulador. Este bloque mantiene las 30 migraciones.

### Cuentas y adelantos

- [NetWorthBreakdown](web/app/Actions/Reports/NetWorthBreakdown.php) comparte
  la clasificación con la calculadora actual. Cada cuenta entra desde la
  fecha de saldo inicial. La deuda de tarjeta y los descubiertos restan.
  El saldo a favor de tarjeta suma. Las inversiones se valoran por el capital
  neto aportado, sin estimar cotizaciones.
- Las transferencias entre dos cuentas incluidas se compensan. En un
  traspaso entre proyectos solo se contabiliza el lado del proyecto consultado.
- La selección de cuentas archivadas se aplica a todo el intervalo según
  su estado actual. Por defecto se excluyen, igual que en Patrimonio.
  Incluirlas recupera también los saldos anteriores de cuentas hoy a cero.
- Los adelantos se reducen por cobros y compensaciones vigentes en su fecha
  efectiva, aunque el ajuste de presupuesto corresponda a otro mes. Cada
  persona conserva su preferencia de sumarlos o excluirlos del patrimonio.

### Capital de créditos y fechas incompletas

[LoanCapitalHistory](web/app/Actions/Reports/LoanCapitalHistory.php)
reconstruye el capital desde el inicio de cada crédito, incluso si hoy
está liquidado. Usa la fecha de pago de cada cuota o amortización. Solo el
principal reduce la deuda. Los intereses y comisiones reducen el saldo de
la cuenta. Los recibos históricos vinculados se suman de vuelta al capital
de apertura y se descuentan en su fecha para evitar duplicidades.

Ejemplo comprobado con un crédito de 1.000 € ingresado en una cuenta que
tenía 2.000 € antes de recibirlo.

| Operación | Cuenta | Capital pendiente | Patrimonio neto |
|---|---:|---:|---:|
| Ingreso del crédito | 3.000 € | 1.000 € | 2.000 € |
| Cuota de 200 € de capital, 10 € de intereses y 1 € de comisión | 2.789 € | 800 € | 1.989 € |
| Amortización de 800 € con 2 € de comisión | 1.987 € | 0 € | 1.987 € |

Cada cierre distingue tres situaciones.

- **Completo** (`complete`). Puede tener patrimonio cero o negativo.
- **Sin datos** (`no_data`). Antes de la primera fuente incluida el
  patrimonio queda sin valor.
- **Incompleto** (`incomplete`). Se identifican los créditos afectados y
  se dejan sin valor la deuda total y el neto. Si faltan recibos que
  expliquen la diferencia entre el capital original y el de apertura,
  solo se conoce el saldo desde la fecha local de alta en SmartWallet.
  Al vincular todo el principal anterior se recuperan los cierres previos.
  Si los pagos registrados y el capital pendiente actual no cuadran,
  se conserva la deuda registrada hoy y se marcan los cierres anteriores
  afectados hasta resolver la discrepancia.

### Comprobaciones del bloque 4

Las [nueve pruebas del historial](web/tests/Feature/NetWorthHistoryTest.php)
pasaron con 221 aserciones. Cubren también cambios retroactivos, la anulación
de una amortización, cobros parciales, compensaciones anuladas, preferencias,
aislamiento entre proyectos y retirada de acceso. Consultar 365 cierres
diarios utilizó el mismo número de consultas SQL que consultar un solo día.

El [banco de escala](PRUEBAS_RENDIMIENTO.md) superó sus 17 objetivos en
MySQL temporal. En una medición adicional con los mismos 100.000 movimientos
ficticios, cada intervalo empleó seis consultas SQL tras una primera lectura.
Los 18 cierres compartidos coincidieron entre frecuencias y las tres series
terminaron con los mismos importes que la calculadora actual.

| Periodo medido | Tiempo de cálculo local |
|---|---:|
| 365 días | 409,0 ms |
| 60 meses | 452,1 ms |
| 5 años | 478,3 ms |

La suite completa pasó **451 pruebas con 6.810 aserciones** en PHP 8.5.13
y MySQL temporal. Pint validó 300 archivos PHP y se compilaron las vistas
Blade. Estas comprobaciones se realizaron sin acceder a la base habitual
ni al servidor del HomeLab.

## Bloque 5. Evolución del patrimonio

En **Finanzas → Patrimonio** se conserva la pestaña **Situación actual**.
La nueva pestaña [Evolución](web/resources/views/projects/net-worth-history.blade.php)
abre los últimos doce meses, incluido el mes en curso. El historial se
calcula solo al abrir esta vista y mantiene los permisos del proyecto.

1. Elige **30 días**, **12 meses** o **5 años**, o indica las fechas y pulsa
   **Aplicar**. El último punto siempre corresponde al final elegido, aunque
   sea un mes o año parcial. Para consultar una fecha concreta basta con
   usarla como fin del intervalo.
2. Activa **Incluir archivadas** para recuperar también sus saldos anteriores.
   Los periodos rápidos y el desglose mantienen esa selección. La preferencia
   de adelantos de cada persona se cambia desde **Situación actual**.
3. Selecciona un punto de la gráfica, el máximo o el mínimo para abrir el
   desglose. Con la gráfica enfocada, las flechas izquierda y derecha cambian
   el cierre, Inicio y Fin saltan a los extremos y se abre el detalle con Intro.
   También se puede elegir la fecha en la tabla o con **Ver desglose**.
4. Comprueba el neto, sus variaciones y los importes de cada cuenta y crédito.
   La [clasificación por grupos](web/resources/views/projects/worth/_breakdown.blade.php)
   es la misma que en **Situación actual**.

### Selección de fechas y variaciones

[BuildNetWorthEvolution](web/app/Actions/Reports/BuildNetWorthEvolution.php)
elige la frecuencia automática según la duración del intervalo. Hasta 45 días
muestra cierres diarios. Para intervalos mayores con hasta 60 meses naturales
muestra cierres mensuales y a partir de ahí, anuales. La selección manual
admite hasta 366 días o 120 meses por consulta. Los intervalos más largos
pueden consultarse con frecuencia anual. Estos límites de visualización
conservan íntegro el historial.

| Cifra | Cómo se obtiene |
|---|---|
| Máximo y mínimo | Mayor y menor patrimonio neto de los cierres completos visibles. En un empate se enlaza la primera fecha. |
| Variación mensual | Neto seleccionado menos el cierre del mes natural anterior. |
| Variación anual | Neto seleccionado menos el cierre del 31 de diciembre anterior. |

Las referencias se incluyen en la misma lectura del historial, aunque
queden fuera de las fechas que se muestran en la gráfica. Por ejemplo,
el 20 de febrero se compara con el 31 de enero y el 31 de diciembre.
Si el patrimonio era de 2.000 € en diciembre, 1.880 € en enero y 1.970 €
en febrero, el cambio mensual es +90 € y el anual es −30 €.

La [gráfica](web/app/Actions/Reports/NetWorthChart.php) mantiene los huecos
entre tramos con información insuficiente. Distingue un saldo cero de un
cierre incompleto e identifica los créditos que requieren revisión. Si falta
un cierre de referencia se indica «Sin referencia». Los importes conservan
los céntimos aunque se redondeen las marcas del eje. La tabla y el selector
funcionan sin JavaScript. No se envían datos a servicios de gráficos externos.

### Comprobaciones del bloque 5

Las [pruebas de Evolución](web/tests/Feature/NetWorthEvolutionTest.php)
cubren las fechas límite, el cambio de signo, las referencias fuera del
intervalo, los créditos incompletos, las archivadas a cero, los permisos y
la preferencia de adelantos. La revisión en navegador usó datos ficticios
en escritorio y a 360 px en los temas claro y oscuro. Se comprobaron el
selector de fechas, los enlaces de la gráfica, el teclado, la tabla diaria
y el paso de 60 cierres mensuales a cinco anuales con el mismo saldo final.

La suite completa pasó **460 pruebas con 6.910 aserciones** en PHP 8.5.13
y MySQL temporal, incluidas las nueve pruebas de esta pantalla. Pint
validó 303 archivos PHP. Blade y Vite compilaron correctamente. Se mantienen
las 30 migraciones y la versión visible 1.8.0. Las pruebas se realizaron
sin usar la base habitual ni el servidor del HomeLab.

## Bloque 6. Motor del simulador

[BuildScenarioProjection](web/app/Actions/Planning/BuildScenarioProjection.php)
procesa una vista previa sin guardar o hasta tres escenarios propios. Cada uno
se compara con su referencia sin cambios. La comparación conserva el orden
solicitado y las fechas y duración de cada alternativa. La pantalla
**Finanzas → Simulador** corresponde al bloque 7.

La lectura comprueba la pertenencia actual y la propiedad de los escenarios.
Una selección con un escenario ajeno se rechaza completa. Los cálculos
usan una única transacción de lectura. Si dos escenarios comparten inicio
y referencia se reutilizan sus datos solo durante esa consulta. Una corrección
de un movimiento se refleja en la consulta siguiente. La previsión no crea
apuntes, créditos, cuotas, presupuestos ni reservas. Se mantienen las
30 migraciones.

### Cálculo de cada mes y de los años naturales

[ProjectionTimeline](web/app/Actions/Planning/ProjectionTimeline.php) proyecta
de 1 a 120 meses. Conserva la referencia, la proyección y la diferencia para
cada periodo, además de los cambios aplicados y el efecto acumulado.

- Un cambio puntual afecta una vez al mes de su fecha. Un cambio mensual se
  repite hasta su fin inclusive o hasta el final del escenario. El día 31
  pasa al último día de los meses cortos y vuelve al 31 cuando sea posible.
- El ahorro generado parte del ahorro medio calculado en el intervalo.
  Se suman los cambios de ingreso y se restan los de gasto. Se conserva el
  redondeo de la media original. Todas las operaciones se expresan en céntimos
  y se rechaza un acumulado que exceda la capacidad de los enteros.
- La liquidez empieza con los saldos de cuentas corrientes, efectivo y ahorro
  vigentes al inicio del primer mes. Incluye la apertura de ese día y los
  apuntes anteriores. Para un inicio futuro se usa el saldo conocido hoy y
  se deja constancia de la fecha de corte. El intervalo hasta que comienza
  la simulación queda sin proyectar.
- Cada mes parte de la variación de liquidez de la referencia. Los cambios
  de inversión modifican la liquidez sin consumir el ahorro generado.
  Apartar dinero en ahorro modifica el disponible para gastar y conserva
  la liquidez conjunta. El disponible descuenta únicamente el cambio
  acumulado de las aportaciones a ahorro del escenario.
- Cada año suma exclusivamente los flujos de los meses simulados. El saldo
  de cierre corresponde al último mes de ese año. El cálculo acumulado
  continúa al pasar de diciembre a enero.

Ejemplo comprobado con 2.000 € iniciales. La referencia mensual tiene
2.000 € de ingresos, 1.200 € de gasto, 100 € de inversión y 200 € de otras
salidas. En marzo los ingresos suben 200 €, el gasto neto sube 40 €, se
invierten 100 € adicionales y se apartan otros 150 € para ahorro.

| Marzo | Referencia | Escenario | Diferencia |
|---|---:|---:|---:|
| Ahorro generado | 800 € | 960 € | +160 € |
| Variación de liquidez | +500 € | +560 € | +60 € |
| Saldo de cierre | 2.500 € | 2.560 € | +60 € |
| Disponible tras apartar el ahorro adicional | 2.500 € | 2.410 € | −90 € |

### Financiación y amortizaciones

[ScenarioLoans](web/app/Actions/Planning/ScenarioLoans.php) reutiliza el
[cálculo de créditos](web/app/Services/Loans/Amortization.php) con los
siguientes criterios de simulación.

- El desembolso de una financiación aumenta la liquidez y la deuda. La
  compra se introduce por separado como gasto. La primera cuota vence un
  mes después del desembolso. Se paga capital e intereses y solo los
  intereses se suman al gasto de la compra. Se informa del capital pendiente
  al terminar el horizonte elegido.
- Para un crédito existente se presupone que la cuota ordinaria ya está
  contemplada en la referencia. Se compara el calendario pendiente con
  otro que mantiene la cuota y acorta el plazo. Solo se aplica la diferencia
  entre ambos calendarios. El gasto de las cuotas respeta la modalidad
  del crédito. Se mantiene el tipo registrado durante la simulación.
- Las amortizaciones se procesan por fecha y, si coinciden, después de la
  cuota de ese día. Se aplica como máximo el capital que queda y se avisa
  si sobra parte del importe solicitado. La comisión se calcula sobre
  lo aplicado y se incluye en el gasto. Se muestran los intereses evitados
  y el ahorro neto de comisiones dentro del periodo simulado.

### Avisos y datos incompletos

| Situación | Resultado del motor |
|---|---|
| Faltan meses históricos | Usa los meses completos disponibles e indica cuáles se excluyeron. |
| No hay meses completos | Devuelve `no_history` sin proyección. Permite elegir otro intervalo o una referencia manual. |
| Se desconoce la apertura | Calcula los flujos. Los saldos de cierre permanecen sin valor. |
| Crédito liquidado, sin calendario o amortización anterior a la contratación o a un pago ya registrado | Devuelve `review_loans` para ese escenario. El resto de alternativas se puede consultar. |
| Una reducción deja ingresos, gastos o inversión por debajo de cero | Identifica el importe y el mes para revisar el supuesto. |
| El saldo de cierre es negativo | Avisa en cada mes afectado y continúa la simulación. |
| Solo el disponible queda en negativo tras apartar el ahorro | Emite un aviso específico que distingue el dinero apartado del saldo de las cuentas. |

### Comprobaciones del bloque 6

Las [17 pruebas del simulador](web/tests/Feature/ScenarioProjectionTest.php)
pasaron con 178 aserciones. Cubren años parciales y bisiestos, cambios
coincidentes, redondeo de la última cuota, créditos a tipo cero,
amortizaciones sucesivas, comparación con el simulador de créditos,
correcciones posteriores, permisos y aislamiento. La comparación con
el registro SQL comprobó que la proyección solo ejecuta lecturas y que
un mes y 120 meses usan el mismo número de consultas.

El [banco de escala](PRUEBAS_RENDIMIENTO.md) superó sus 17 objetivos.
Sobre los mismos 100.000 movimientos ficticios se midieron tres escenarios
de 120 meses con referencia histórica compartida, subidas de sueldo,
inversión y financiación. Al reutilizar la referencia y el saldo de apertura,
la segunda medición pasó de 50 consultas y 1.865,1 ms a 18 consultas y
605,6 ms en el entorno local. Se contrastaron los totales mensuales y
anuales y se revirtió la creación de los tres escenarios de prueba.

La suite completa pasó **477 pruebas con 7.088 aserciones** en PHP 8.5.13
y MySQL temporal. Pint validó 307 archivos PHP y se compilaron las vistas
Blade. El bloque 6 conserva la versión visible 1.8.0. No se accedió a la
base habitual ni al servidor del HomeLab.

## Bloque 7. Simulador de escenarios

En **Finanzas → Simulador** cada persona consulta sus propias alternativas
en el proyecto abierto. El [controlador](web/app/Http/Controllers/SimulatorController.php)
comprueba la pertenencia y la propiedad en cada petición, incluida la vista
previa al editar. Un lector puede guardar sus propios escenarios. En un
proyecto archivado se conservan la consulta y la comparación.

### Crear y modificar una alternativa

1. Pulsa **Nuevo escenario**, indica el nombre, el mes de inicio y la duración
   de 1 a 120 meses.
2. Usa la media de los últimos seis meses completos, elige otro intervalo
   o introduce importes mensuales. En la referencia manual, otros flujos
   permite reflejar, por ejemplo, una salida mensual de 800 € hacia otro
   proyecto con el valor `-800`. Se reduce la liquidez sin aumentar el gasto.
3. Pulsa **Añadir cambio** para probar un ingreso, gasto, inversión,
   aportación a ahorro, financiación o amortización. Para una compra
   financiada añade el gasto y la financiación por separado. También
   puedes consultar una proyección sin cambios.
4. **Calcular vista previa** conserva lo que has escrito y muestra el
   resultado sin guardar. Al modificar el formulario se retira la vista
   anterior hasta que vuelvas a calcular. **Guardar escenario** conserva
   la definición y muestra el resultado con los datos actuales.
5. **Duplicar** guarda una copia y abre su editor. Cancelar la edición
   mantiene la copia. **Eliminar** pide confirmación y borra definitivamente
   solo el escenario elegido. Los movimientos y créditos reales quedan intactos.

### Leer la comparación

Marca de una a tres tarjetas y pulsa **Comparar**. Cada alternativa muestra
su periodo, el ahorro generado, el saldo final y el disponible junto a la
referencia sin cambios y la diferencia. Despliega **Referencia y cambios**
para comprobar el saldo inicial, la fecha de corte y los supuestos.

- Si las fechas o referencias difieren, un aviso precede a los totales.
  El gráfico alinea los meses naturales de los escenarios calculables.
  El deslizador indica **Fuera del periodo** cuando una alternativa no
  cubre el mes seleccionado. La tabla omite esas filas.
- Se puede consultar el ahorro acumulado, el saldo o el disponible.
  Las líneas discontinuas representan la referencia. Si coinciden, se
  dibujan una sola vez. Las flechas del teclado recorren los meses.
- La tabla permite alternar entre año y mes y entre proyección, referencia
  y diferencia. El ahorro de la tabla pertenece al periodo elegido.
  El gráfico acumula el ahorro desde el inicio de cada escenario.
- Se indica si faltan meses completos, el saldo de partida o un crédito
  válido. Si una alternativa requiere revisión, las demás siguen visibles.
  Las advertencias de importes negativos identifican el primer mes y el
  número de meses afectados.

### Comprobaciones del bloque 7

Se utilizó una cuenta ficticia con 10.600 € iniciales, 2.000 € de ingresos
y 1.200 € de gastos cada mes. El resultado anual comprobado en el navegador
fue el siguiente.

| Aportación adicional a ahorro | Ahorro generado | Saldo final | Disponible final |
|---|---:|---:|---:|
| Sin cambios | 9.600 € | 20.200 € | 20.200 € |
| 200 € al mes en la vista previa | 9.600 € | 20.200 € | 17.800 € |
| 250 € al mes al guardar | 9.600 € | 20.200 € | 17.200 € |

Se probó la vista de escritorio y la de 360 × 760 px en ambos temas.
Se comprobaron la navegación, el formulario dinámico, la invalidación
de la vista previa, la copia, la confirmación de eliminación, el límite
de tres selecciones, la gráfica con teclado y las dos agrupaciones de la
tabla. Se corrigieron los nombres de los meses y el color de la acción
de eliminar. No se detectaron desbordamientos horizontales en las pantallas
revisadas.

Las [ocho pruebas de la interfaz](web/tests/Feature/SimulatorTest.php)
añaden 148 aserciones. Cubren la privacidad, la lectura en proyectos
archivados, la conservación de los datos al corregir errores y los avisos
por falta de historial, saldo desconocido y amortización limitada.
Se comprobaron los 360 cierres de tres escenarios de 120 meses.

La suite completa pasó **485 pruebas con 7.236 aserciones** en PHP 8.5.13
y MySQL temporal. Pint validó 311 archivos PHP. Se compilaron las vistas
Blade y los recursos de Vite. El bloque 7 conserva las 30 migraciones y
la versión visible 1.8.0. No se abrió la base habitual ni se desplegaron
cambios en el HomeLab.
