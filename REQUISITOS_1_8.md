# SmartWallet 1.8.0 · Estadísticas

El 20 de diciembre de 2026 se inició el desarrollo sobre la
[1.7.1](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171),
commit `3e1cf05`. Se trabajan las mejoras 13, 14, 16 y 20 del
[plan de entregas](FUTURAS_VERSIONES.md#plan-de-entregas).
El primer bloque incorpora la base interna, el [segundo](#bloque-2-comparaciones-entre-periodos)
amplía la pestaña Comparar y el [tercero](#bloque-3-análisis-del-gasto) añade
el desglose de las compras. El [cuarto](#bloque-4-explicaciones-y-detalle-de-importes)
explica los cambios por categoría y permite revisar cada operación.
El [quinto](#bloque-5-indicadores-financieros) conecta los diez indicadores
del proyecto con sus datos de origen y los objetivos de cada persona.
El [sexto](#bloque-6-saldo-y-presupuesto) explica cómo se pasa del saldo
inicial al final y qué operaciones consumen presupuesto.
El [séptimo](#bloque-7-gráficas-y-navegación) incorpora las gráficas y
mejora el manejo de las seis pestañas con teclado y en pantallas pequeñas.
El [octavo](ACEPTACION_1_8.md) comprueba las cifras, la accesibilidad,
el rendimiento y la actualización de instalaciones existentes.
Los ocho bloques forman la [entrega 1.8.0](CHANGELOG.md#180--2026-12-22).

## Decisiones confirmadas

1. **Navegación.** En Informes se conservan Mensual, Anual y Comparar.
   Ya se han añadido Análisis del gasto, Indicadores y Saldo y presupuesto.
   Esta última pestaña responde a «¿Dónde se ha ido mi dinero?».
2. **Comparación inicial.** Al entrar el 13 de diciembre se comparará el
   1–13 de diciembre con el 1–13 de noviembre. Se usará la hora de Madrid.
3. **Otros periodos.** Se podrán elegir meses completos, un día de corte,
   el periodo equivalente del año anterior, la media de los 3 o 6 meses
   previos e intervalos personalizados. Se mostrarán fechas efectivas,
   diferencia en euros y porcentaje cuando se pueda calcular.
4. **Explicaciones locales.** Se explicará qué categorías cambian más,
   cuánto influye comprar más veces y cuánto influye el importe por compra.
   Los cálculos serán reproducibles, sin enviar datos a servicios externos.
5. **Detalle.** Cada importe llevará a las operaciones que lo justifican,
   conservando proyecto, fechas, filtros y permisos. Los ajustes sin movimiento
   bancario tendrán su propia referencia.
6. **Indicadores.** Se calcularán los diez valores definidos en la tabla de
   este documento, con su unidad, periodo y datos de origen.
7. **Objetivos personales.** Cada miembro podrá fijar y quitar sus propios
   mínimos o máximos por proyecto, sin valores impuestos. Podrá consultar
   la evolución a 3, 6 o 12 meses, por año o en un intervalo elegido.
8. **Gastos fijos.** Se marcarán manualmente categorías, subcategorías o
   series recurrentes de gasto. Se contará cada gasto una sola vez aunque
   coincida con varios criterios. Marcar una categoría incluye sus hijos.
9. **Liquidez.** La cobertura se basará en los seis meses naturales completos
   anteriores al analizado. Las cuentas se podrán elegir. Se separarán el
   saldo líquido, las reservas de fondos y el dinero libre.
10. **Histórico insuficiente.** Se indicarán los meses que faltan. Un mes
    conocido sin gasto sí cuenta en la media. Si no se puede calcular un
    indicador, quedará sin valor y se explicará por qué.
11. **Ahorro e inversión.** Se separarán los ingresos ordinarios, el gasto
    propio, las aportaciones y las retiradas. Invertir dinero ya ahorrado
    no volverá a restarlo del ahorro.
12. **Acceso.** Propietario, administrador, miembro y lector podrán consultar
    su proyecto. Cada persona podrá modificar únicamente sus preferencias
    mientras el proyecto esté activo. Al perder la pertenencia se pierde
    el acceso. Se respeta el modo de lectura de los proyectos archivados.
13. **Accesibilidad.** Las pestañas se pueden recorrer en móvil y con teclado.
    Las gráficas usan SVG y CSS locales, con textos, tablas equivalentes y
    estilos para los temas claro y oscuro.
14. **Continuidad.** Se usarán los registros existentes sin reconstruir el
    historial, cambiar saldos o crear movimientos. Se conservarán las reglas
    de devoluciones, adelantos, reembolsos, créditos, fondos y eventos.

## Plan de trabajo

| Bloque | Alcance | Estado |
|---|---|---|
| 1 | Requisitos, reglas de cálculo, consultas base, preferencias y esquema | Comprobado en MySQL temporal |
| 2 | Comparaciones parciales entre meses y años, medias y periodos personalizados | Comprobado en navegador y MySQL temporal |
| 3 | Categorías, frecuencia de compra e importe medio | Comprobado en navegador y MySQL temporal |
| 4 | Explicaciones locales y acceso al detalle de cada importe | Comprobado en navegador y MySQL temporal |
| 5 | Integración de los indicadores con sus datos, objetivos y evolución | Comprobado en navegador y MySQL temporal |
| 6 | «¿Dónde se ha ido mi dinero?» y conciliación del saldo y presupuesto | Comprobado en navegador y MySQL temporal |
| 7 | Gráficas, filtros, navegación, temas y adaptación móvil | Comprobado en navegador y MySQL temporal |
| 8 | Validación completa, accesibilidad, 100.000 movimientos, DDL, documentación y cierre | [Pruebas locales superadas](ACEPTACION_1_8.md) |

## Reglas de cálculo

### Fechas y comparación

[StatisticsMonth](web/app/Actions/Reports/Statistics/StatisticsMonth.php)
representa desde el día 1 hasta un día inclusivo en `Europe/Madrid`.
En el mes actual limita el final a hoy y rechaza meses futuros.
Las comparaciones parciales se ajustan al último día común de todos los meses.
Por ejemplo, marzo y febrero de 2024 llegan al 29. Al incluir febrero de
2023 se comparan 28 días. Los meses completos mantienen su duración real.
El presupuesto mensual se conserva completo incluso el día 1.

La diferencia es el importe actual menos el anterior. Se divide por la
referencia únicamente cuando es positiva. Si era cero se muestra la diferencia
en euros sin porcentaje. Si falta el periodo anterior, faltan ambas diferencias.
Una referencia negativa se explica con importes para evitar invertir el sentido
del cambio.

[BuildFinancialReport](web/app/Actions/Reports/BuildFinancialReport.php)
comparte la consulta mensual con las estadísticas. La entrada `statistics`
comprueba el acceso del usuario y aplica la fecha de corte. El informe habitual
de mes completo conserva su comportamiento. Se mantienen los filtros de cuenta,
categoría, miembro, etiqueta, fondo y evento. Se excluyen papelera, borradores,
previsiones y movimientos posteriores al corte.

### Indicadores de un mes

[FinancialIndicator](web/app/Enums/FinancialIndicator.php) identifica los
diez valores y sus unidades. [IndicatorCalculator](web/app/Actions/Reports/Statistics/IndicatorCalculator.php)
usa céntimos, centésimas de punto porcentual, días enteros y centésimas
de mes. Se redondea una vez al final. Los porcentajes pueden superar el
100 % y el ahorro puede ser negativo. Un denominador nulo o no positivo
deja el cociente sin calcular.

| Indicador | Cálculo |
|---|---|
| Tasa de ahorro | (Ingresos ordinarios − gasto propio neto) / ingresos ordinarios |
| Tasa de inversión | Aportaciones brutas a inversión / ingresos ordinarios. Las retiradas se presentan aparte |
| Peso del gasto fijo | Gasto fijo neto / gasto propio neto |
| Pagos de créditos sobre ingresos | (Capital pagado + intereses + comisiones) / ingresos ordinarios. Incluye amortizaciones y excluye la financiación recibida |
| Gasto diario | Gasto propio neto / días naturales transcurridos, incluidos los días sin compras |
| Importe medio por compra | Importe propio de las compras / número de compras. Una devolución se desglosa aparte y no crea otra compra |
| Meses cubiertos | Liquidez libre positiva o cero / gasto mensual medio de los meses conocidos de los seis anteriores |
| Días sin gasto | Días transcurridos − días distintos con al menos un gasto propio. Varias compras el mismo día descuentan un día |
| Presupuesto consumido | (Gasto propio neto + efecto de los fondos) / límite mensual |
| Ahorro mensual | Ingresos ordinarios − gasto propio neto |

El cálculo de cobertura conserva los saldos negativos para explicar el déficit.
Si no se selecciona ninguna cuenta o no hay histórico útil, la cobertura queda
sin evaluar. Con histórico parcial se devuelve la lista de meses ausentes junto
a la estimación. La consulta distingue un mes conocido con cero gastos de un
mes anterior al primer dato del proyecto. Los días transcurridos se cuentan
desde el día 1. Si el primer dato es posterior, se avisa del histórico parcial.

### Diferencias entre cuenta, ahorro y presupuesto

El gasto propio se basa en lo imputable de cada gasto, menos devoluciones y más
cargos de adelantos. Las cuotas de créditos respetan la configuración del
proyecto para el gasto imputable. El indicador de pagos usa el desembolso real.
Los traspasos internos, las aportaciones ordinarias a otro proyecto y los
reembolsos recibidos quedan fuera del ingreso ordinario y del gasto propio.

- En el [ejemplo de 2.000 €](FUTURAS_VERSIONES.md#dónde-se-ha-ido-mi-dinero),
  con 450 € de gasto, 800 € a otro proyecto, 100 € a inversión y 55 €
  adelantados, la cuenta aumenta 595 €. El ahorro del informe es 1.550 €,
  la tasa de inversión es del 5 % y el presupuesto consumido es 450 €.
  Reservar 40 € para un fondo eleva el consumo a 490 € y deja la cuenta igual.
- Una reserva o liberación se imputa al mes asignado. Un pago cubierto o
  una devolución que repone el fondo solo afecta a la consulta desde la
  fecha del movimiento. Asociarlo a un evento no suma el gasto otra vez.
- Las comidas de 150 € y 100 € adelantadas desde el proyecto personal
  se compensan con un solo reembolso de 250 €. Si se marca el cargo en el
  proyecto común, consume 250 € allí una vez. En el personal se cancelan
  los adelantos y no se genera ingreso ordinario.
- Cuando el mes del cargo coincide con el de la operación, el corte respeta
  el día del pago. Si se eligió expresamente otro mes, el cargo cuenta
  como ajuste mensual desde el día 1 del mes elegido. La salida bancaria
  se conserva en su fecha real y no se duplica el consumo.

## Preferencias y protección del historial

[StatisticsPreferences](web/app/Actions/Reports/Statistics/StatisticsPreferences.php)
consulta la pertenencia activa y valida cada selección en el propio proyecto.
Las marcas de gastos fijos son personales. Las categorías de gasto archivadas
y las series de gasto pausadas pueden seguir clasificando su histórico.
Los objetivos admiten mínimo o máximo y la misma unidad entera que el indicador.
Por ejemplo, 1.250 centésimas de punto representan el 12,50 %. El ejemplo no
se guarda al crear el proyecto.

En el modo automático se incluyen cuentas corrientes, ahorro y efectivo
activos. Se excluyen tarjetas de crédito e inversiones externas. En modo
manual solo cuentan las cuentas elegibles seleccionadas. La selección vacía
es distinta del modo automático. La consulta revalida las referencias, por
lo que archivar una cuenta deja de incluirla en la liquidez.

La [migración 29](web/database/migrations/2026_12_20_000200_create_statistics_preferences_table.php)
crea únicamente `statistics_preferences`. Una clave única y una clave foránea
compuesta la vinculan a la pareja proyecto y usuario de `project_members`.
Consultar preferencias no crea filas. Restablecer todos los valores elimina
solo la configuración del usuario en ese proyecto. La reversión se bloquea
si hay preferencias guardadas. El [DDL](web/database/ddl/smartwallet.mysql.sql)
es para instalaciones vacías. Las instalaciones existentes se actualizan
mediante migraciones.

## Bloque 1 comprobado en MySQL temporal

- Se compararon dos esquemas vacíos de MySQL 8.4 creados por migraciones y
  mediante el DDL. Ambos contienen 50 tablas y registran 29 migraciones.
- Se cargó el DDL del commit `3e1cf05` en la base temporal, se creó un
  proyecto ficticio con 2.000 € y se registraron dos gastos de 150 € y 100 €.
  Tras ejecutar la migración 29, las 48 tablas previas distintas de
  `migrations` conservaron su contenido, el saldo siguió en 1.750 € y la
  nueva tabla estaba vacía.
- [Pruebas de fechas e indicadores](web/tests/Feature/StatisticsFoundationTest.php)
  y [pruebas de permisos y preferencias](web/tests/Feature/StatisticsPreferencesTest.php).
- [Reembolsos de varias compras y ajustes de mes](web/tests/Feature/TransferReimbursementTest.php)
  y [pagos cubiertos por fondos](web/tests/Feature/AdvancedBudgetFoundationTest.php).
- La batería completa pasó con 371 pruebas y 5.375 aserciones en PHP 8.5
  y MySQL 8.4. Laravel Pint validó 262 archivos. Las comprobaciones se
  realizaron con el perfil aislado de pruebas, sin acceder a la base
  de la aplicación ni al servidor del HomeLab.

## Bloque 2. Comparaciones entre periodos

El 21 de diciembre de 2026 se integró la mejora 13 en **Informes → Comparar**.
El selector cambia los campos visibles sin enviar el formulario. La consulta
se ejecuta al pulsar **Comparar periodos**. Se pueden aplicar los mismos
filtros de cuenta, categoría, miembro, etiqueta, fondo y evento a todos los
periodos. Cada enlace a Movimientos conserva las fechas efectivas y los filtros.

| Opción | Periodo de referencia |
|---|---|
| Hasta el mismo día | Mes anterior por defecto. Se pueden elegir ambos meses y el día de corte |
| Mismo mes del año anterior | Mismo intervalo desde el día 1 del mes equivalente del año anterior |
| Media de 3 meses anteriores | Media de los tres intervalos mensuales anteriores al mes elegido |
| Media de 6 meses anteriores | Mismo cálculo con seis intervalos |
| Intervalos personalizados | Dos parejas de fechas inclusivas. Admiten un día, cruces de mes y de año y duraciones diferentes |
| Meses completos | De dos a cinco meses. El primero sigue siendo la referencia |
| Años completos | De dos a cinco años. El primero sigue siendo la referencia |

En los modos parciales, el gasto del mes elegido se compara con el de la
referencia. La pantalla muestra el corte efectivo si se selecciona un día que
aún no ha llegado o que falta en alguno de los meses. El informe mensual del
mes en curso compara también hasta el mismo día con el mes anterior y con el
mismo mes del año anterior. Para meses cerrados mantiene los totales completos.

### Criterios de la comparación

- Se toma como inicio del histórico del proyecto la fecha más antigua entre
  los saldos iniciales, los movimientos fuera de la papelera, las imputaciones
  vigentes de adelantos y las entradas de fondos. Es una aproximación al
  histórico disponible. La aplicación no puede saber si se anotó cada compra.
  Los filtros no cambian ese inicio. Si el primer intervalo se conoce solo
  en parte, se muestra el aviso de histórico parcial.
- Las medias omiten los periodos anteriores al histórico y explican cuántos
  se usan. Cada mes conocido sin compras aporta cero, también por categoría.
  El porcentaje se obtiene de la suma exacta y el número de meses antes de
  redondear. Por ejemplo, 672 € frente a una media de 682 € suponen una
  variación de −10 € y −1,47 %. El desplegable de la media da acceso a los
  movimientos de cada intervalo por separado.
- Los intervalos personalizados comparan totales sin extrapolar. Se avisa
  si las duraciones difieren. El presupuesto suma una vez el límite íntegro
  de cada mes incluido. Las reservas mensuales se fechan el día 1. Los pagos
  cubiertos y las devoluciones usan su fecha real. Se respeta el mes elegido
  para un cargo de adelanto aunque difiera de la fecha bancaria.
- Las consultas parciales y personalizadas solo llegan hasta hoy en Madrid.
  Se mantienen los periodos completos de planificación de la versión anterior.
  Este bloque no requiere nuevas migraciones ni procesos programados.

### Comprobaciones del bloque 2

En el navegador se usaron un usuario y 31 movimientos ficticios. Se revisó
el formulario a 360, 820 y 1.280 píxeles. Se comprobó el desglose de la
media, el filtro por cuenta en los años completos, los intervalos de diferente
duración y el paso del corte del día 13 a las dos fechas finales personalizadas.

Las [pruebas del comparador](web/tests/Feature/PeriodComparisonTest.php)
cubren el cambio de año, febrero bisiesto, fin de mes, redondeo, histórico,
filtros, permisos y validación. También se verificaron los cortes de fecha de
[fondos y devoluciones](web/tests/Feature/AdvancedBudgetIntegrationTest.php)
y de [reembolsos entre proyectos](web/tests/Feature/TransferReimbursementTest.php).

La batería completa terminó con 380 pruebas y 5.480 aserciones correctas
en PHP 8.5 y MySQL 8.4. Laravel Pint validó 265 archivos y Vite compiló
los recursos de la pantalla. Las pruebas no utilizaron la base real ni
el servidor del HomeLab.

## Bloque 3. Análisis del gasto

En **Informes → Análisis del gasto** se muestran el gasto neto, el número
de compras, las compras por semana y el importe medio. Las categorías se
ordenan por el tamaño de la variación en euros, tanto las subidas como las
bajadas. Al desplegar una se ven los dos periodos, los componentes del
cambio y las subcategorías. Si hay pagos sin subcategoría junto a otros
clasificados, los primeros aparecen en «Sin subcategoría».

Se conservan los siete modos de comparación y los filtros del proyecto al
cambiar entre **Comparar** y **Análisis del gasto**. Al elegir de dos a
cinco meses o años completos, el primero es la referencia y se puede
seleccionar cualquiera de los demás para analizarlo. En esta vista el mes
o año en curso termina hoy en Madrid. Un periodo futuro muestra un aviso.
La planificación de periodos completos sigue disponible en **Comparar**.

### Cómo se mide una compra

- Cada movimiento de gasto con parte propia positiva cuenta una vez,
  incluidos los recurrentes. Un pago de 80 € con 50 € adelantados cuenta
  como una compra de 30 €. Si se adelantan los 80 €, queda fuera del recuento.
- Las devoluciones reducen el gasto neto del periodo de devolución. Se
  mantienen el número de compras y el importe pagado en las compras.
  Los cargos imputados de adelantos y créditos se presentan en «Otros
  cargos». El gasto neto suma las compras y otros cargos y resta devoluciones.
- Las compras por semana se calculan multiplicando el recuento por siete
  y dividiéndolo por los días naturales incluidos. Si los intervalos tienen
  distinta duración, se indica junto a las fechas.
- En las medias de tres o seis meses se divide el importe total en compras
  entre todas las compras observadas. Para el recuento mensual se divide
  el número de compras entre los meses conocidos, incluidos los que tuvieron
  cero compras. Sin compras, el importe medio se muestra con una raya.
  Los periodos sin histórico se excluyen y se indica cuántos se utilizaron.

### Ejemplo de variación

Dos compras de 10 € suman 20 €. En el periodo elegido se hicieron tres
compras por 45 €, a 15 € de media. Al importe medio anterior, esas tres
compras habrían costado 30 €. Por tanto, de los 25 € de aumento, 10 €
corresponden a una compra adicional y 15 € al cambio del importe medio.
El importe medio refleja lo que se paga por operación y puede cambiar si
se compran productos distintos.

[AnalyzeSpending](web/app/Actions/Reports/Statistics/AnalyzeSpending.php)
usa los datos agrupados del informe. Si solo hubo compras en un periodo,
muestra su variación conjunta. Las diferencias de devoluciones, otros cargos
y posibles céntimos de redondeo de las medias se desglosan por separado.
El [bloque 4](#bloque-4-explicaciones-y-detalle-de-importes) incorpora las
explicaciones y el acceso a las operaciones.

### Comprobaciones del bloque 3

El 21/12/2026 se revisaron las pantallas con 33 movimientos ficticios a 360,
820 y 1.280 píxeles. Se comprobó el ejemplo anterior, el detalle de
Supermercado y Restaurantes, el uso del teclado y la conservación de la
media de tres meses entre pestañas. En móvil se ajustaron las cuatro
pestañas a dos filas.

Las [pruebas del análisis](web/tests/Feature/SpendingAnalysisTest.php)
cubren los cálculos, las fechas, el histórico, los filtros y los permisos.
Se comprobó además la integración con [créditos](web/tests/Feature/LoanManagementTest.php),
[fondos y eventos](web/tests/Feature/AdvancedBudgetIntegrationTest.php) y
[reembolsos entre proyectos](web/tests/Feature/TransferReimbursementTest.php).
Pasaron 389 pruebas con 5.578 aserciones en PHP 8.5 y MySQL 8.4 temporal.
Laravel Pint validó 267 archivos y Vite compiló los recursos. Este bloque
no requiere migraciones y se comprobó sin acceder a la base real ni al HomeLab.

## Bloque 4. Explicaciones y detalle de importes

En **Informes → Análisis del gasto**, «Qué ha cambiado» presenta la
variación neta del periodo y destaca hasta tres categorías ordenadas por
la magnitud de su cambio. La explicación se centra en la primera. Se puede
desplegar cualquier otra para leer su explicación y abrir sus cifras.

Por ejemplo, con un alquiler estable de 580 € y compras de alimentación
que pasan de 20 € a 45 €, el total sube de 600 € a 625 €. La explicación
usa las compras de Alimentación para atribuir 10 € a la compra adicional
y 15 € al cambio del importe medio. El alquiler queda fuera de esa media.
Si una categoría sube y otra baja por el mismo importe, se muestran los
dos cambios aunque el gasto total se mantenga.

[ExplainSpending](web/app/Actions/Reports/Statistics/ExplainSpending.php)
genera las frases en el servidor a partir de las diferencias calculadas.
Si faltan datos de referencia se mantiene el aviso de histórico insuficiente.
Las cifras permiten explicar lo que cambió en las compras registradas.
No permiten determinar si subió el precio de un producto concreto.

### Consultar el origen de una cifra

1. Pulsa una cifra subrayada en **Comparar** o **Análisis del gasto**.
   En las categorías, despliega primero la fila para acceder a las cifras
   de ambos periodos y sus subcategorías.
2. Elige el periodo en el detalle. Para una media se muestran los meses
   con histórico, su importe y la operación aritmética. Se puede abrir
   cada mes por separado, incluidos los que tuvieron gasto cero.
3. Las operaciones se ordenan de mayor a menor importe absoluto, en páginas
   de 20. Cada fila indica el efecto sobre la cifra elegida. Pulsa la fila
   para abrir el movimiento o la ficha de adelantos correspondiente.
4. El enlace de vuelta conserva la pestaña, la selección de periodos y los
   filtros de cuenta, categoría, miembro, etiqueta, fondo y evento.

| Cifra | Qué se puede comprobar |
|---|---|
| Gasto neto | Compras por la parte propia, devoluciones con signo negativo y cargos imputados |
| Importe medio y frecuencia | Suma de compras, número de operaciones y días naturales de los intervalos conocidos |
| Otros cargos | Coste imputable del crédito, gasto asumido, aportación compensada o reembolso cargado al proyecto |
| Ingresos, balance e inversión | Ingreso propio, efecto de cada apunte sobre el balance o aportación a una cuenta de inversión externa |
| Presupuesto | Límite de cada mes y enlace al informe mensual |
| Consumo y saldo del presupuesto | Operaciones con su signo, límites aplicables al saldo y ajustes de fondos con enlace al ciclo correspondiente |

Un pago de 80 € del que se adelantan 50 € muestra 30 € de gasto propio
y conserva los 80 € como importe original. Si una aportación de enero se
imputa a febrero, la fila muestra la fecha de la operación, el mes de
imputación y su referencia. Una operación repartida entre varios adelantos
aparece una sola vez. Las transferencias entre proyectos remiten únicamente
al movimiento del proyecto consultado.

[BuildReportDetail](web/app/Actions/Reports/Statistics/BuildReportDetail.php)
y [ReportEntries](web/app/Actions/Reports/Statistics/ReportEntries.php)
reutilizan las reglas del informe. Se comprueban los permisos y los filtros
en cada consulta. Las cifras se recalculan al abrir el detalle, por lo que
una corrección posterior de un movimiento se refleja en la consulta siguiente.
El bloque no requiere nuevas tablas, migraciones ni servicios externos.

### Comprobaciones del bloque 4

El 21/12/2026 se revisaron las pantallas con 33 movimientos ficticios a 360,
820 y 1.280 píxeles. Se abrió la compra de 16 € desde Alimentación, se
comprobó la media de Supermercado de 14,50 € a partir de 29 € en dos pagos
y se cambió de mes dentro de una media trimestral. También se verificaron
el teclado, la navegación de vuelta y un saldo de 375 € tras gastar 625 €
de un presupuesto de 1.000 €.

Las [pruebas del detalle](web/tests/Feature/ReportDetailTest.php) cubren
filtros, permisos, paginación, imputaciones, cambios compensados, medias y
límites anuales. También se comprobaron [créditos](web/tests/Feature/LoanManagementTest.php),
[fondos y eventos](web/tests/Feature/AdvancedBudgetIntegrationTest.php) y
[reembolsos entre proyectos](web/tests/Feature/TransferReimbursementTest.php).
Pasaron 398 pruebas con 5.714 aserciones en PHP 8.5 y MySQL 8.4 temporal.
Laravel Pint validó 271 archivos y Vite compiló los recursos. Se usó
exclusivamente la base de pruebas.

## Bloque 5. Indicadores financieros

En **Informes → Indicadores** se puede seleccionar una de las diez tarjetas
para ver la fórmula, sus componentes y la evolución mensual. Las cifras
corresponden al proyecto completo. Los filtros de movimientos de otras
pestañas quedan fuera del cálculo para que ingresos, gastos, liquidez y
presupuesto se refieran al mismo conjunto de datos.

Por defecto se muestran los seis meses que terminan en el mes elegido. Se
puede cambiar a tres o doce meses, un año natural o un intervalo de meses.
El mes en curso termina hoy. Al pulsar un mes de la tabla se actualizan las
diez tarjetas. Los intervalos largos se recorren en tramos de doce meses.
El enlace de vuelta desde el detalle de consumo o de cobertura conserva el
intervalo, el mes y el indicador elegidos.

### Mis objetivos y preferencias

- Cada persona, incluido un lector, puede guardar en su proyecto activo un
  mínimo o máximo por indicador. Dejar el campo vacío quita el objetivo.
  El cero es un valor válido. La tabla distingue objetivos alcanzados,
  incumplidos y pendientes de evaluación por falta de datos.
- La selección de gastos fijos permite combinar categorías, subcategorías y
  series recurrentes. Marcar vivienda y alquiler al mismo tiempo cuenta el
  alquiler una sola vez. Las devoluciones vinculadas reducen el gasto fijo.
- El modo automático incluye cuentas corrientes, ahorro y efectivo activos.
  En modo manual se eligen las cuentas. Si la selección queda vacía se
  explica por qué no se puede evaluar la cobertura.
- Las preferencias actuales se aplican también a los meses anteriores.
  Solo se guarda la configuración personal. Se conservan los movimientos,
  saldos y límites del proyecto. Los proyectos archivados son de solo lectura.

### Fuentes y evolución

[BuildIndicatorTimeline](web/app/Actions/Reports/Statistics/BuildIndicatorTimeline.php)
agrupa por mes los datos del informe, las compras, los pagos de créditos, los
gastos fijos y los días con gasto. [ReportEntries](web/app/Actions/Reports/Statistics/ReportEntries.php)
aplica las mismas reglas a los importes y al listado de operaciones. Un cargo
de adelanto imputado a un mes distinto al del pago afecta al gasto del mes
elegido sin crear otra compra ni otro día de gasto.

[IndicatorLiquidity](web/app/Actions/Reports/Statistics/IndicatorLiquidity.php)
calcula cada saldo a la fecha de corte con el saldo inicial y los apuntes
vigentes de la cuenta. Se restan una vez las reservas disponibles de los
fondos. La tarjeta **Meses cubiertos** muestra las cuentas, los fondos y el
gasto neto de cada uno de los seis meses naturales anteriores. Se identifican
los meses sin histórico. Cuando el dinero libre es negativo se muestra el
déficit y, si el gasto medio es positivo, la cobertura es de cero meses.

Este bloque reutiliza la tabla de preferencias del bloque 1. No requiere
migraciones adicionales ni cambios en el DDL.

### Comprobaciones del bloque 5

El 21/12/2026 se revisó el panel a 360, 820 y 1.280 píxeles con datos
ficticios. Con ingresos de 1.850 € y gastos de 625 €, el ahorro fue de
1.225 € y la tasa del 66,22 % superó el mínimo personal del 60 %. Al marcar
Vivienda, el gasto fijo fue del 92,80 % y el desglose llevó al alquiler
de 580 €. Con 11.975 € libres y un gasto medio de 600 € la cobertura fue
de 19,96 meses. Se verificó la navegación por dos años y la vuelta desde
los 625 € consumidos al 62,50 % del presupuesto de diciembre.

Las [pruebas de indicadores](web/tests/Feature/IndicatorDashboardTest.php)
cubren fechas de corte, años bisiestos, devoluciones, adelantos, fondos,
cuentas archivadas, objetivos privados, permisos y navegación. También se
comprueba que al pasar de tres a doce meses la cantidad de consultas a la
base de datos se mantiene prácticamente constante.

Pasaron 407 pruebas con 5.878 aserciones en PHP 8.5 y MySQL 8.4 temporal.
Laravel Pint validó 276 archivos y Vite compiló los recursos. Se usó
exclusivamente la base de pruebas.

## Bloque 6. Saldo y presupuesto

En **Informes → Saldo y presupuesto**, elige el mes y, si quieres, un día
de corte. Al dejarlo vacío, la consulta llega al último día del mes o a hoy
en el mes en curso. El límite presupuestario sigue siendo mensual.
El selector permite consultar una cuenta o reunir varias. Se puede
restablecer la selección conservando el periodo.

La pantalla responde a «¿Dónde se ha ido mi dinero?» con dos cálculos.

- **Cuentas elegidas.** Al saldo inicial se añaden los saldos de apertura de
  las cuentas que se dieron de alta después del día 1. Luego se suman las
  entradas y se restan las salidas hasta la fecha de corte. El desglose por
  cuenta permite comprobar cada saldo final.
- **Proyecto completo.** Del límite mensual se resta el gasto propio neto
  y se aplica el efecto de los fondos. Al elegir solo una cuenta, el consumo
  del resto aparece en su propia fila y el disponible del proyecto se mantiene.

La selección inicial incluye cuentas corrientes, ahorro, efectivo y tarjetas
del proyecto, incluso si se archivaron. El selector agrupa las archivadas en
un desplegable. Las deudas de tarjetas se restan del saldo conjunto. Se pueden
incluir las inversiones externas. En ese caso, aportar 100 € desde una cuenta
seleccionada a una cartera también seleccionada tiene efecto conjunto de 0 €.
El movimiento sigue disponible para consultar su origen.

### Cómo se interpretan las filas

| Operación | Variación del saldo | Consumo de presupuesto |
|---|---|---|
| Ingreso ordinario o financiación recibida | Aumenta | Ninguno |
| Pago con adelanto | Sale el importe íntegro | Solo la parte propia |
| Cobro de un adelanto | Entra el importe recibido | Ninguno |
| Cuotas y amortizaciones | Sale el pago íntegro | Parte imputable según el crédito |
| Devolución | Recupera el importe devuelto | Reduce el consumo. La reposición de un fondo se muestra aparte |
| Traspaso interno | Se compensa si se incluyen ambos extremos | Ninguno |
| Envío a otro proyecto | Sale el importe enviado | Solo si hay un reembolso con cargo presupuestario en ese mes |
| Imputación de otro mes o sin pago bancario | Sin cambio | Cargo en el mes elegido |
| Reserva, liberación, cobertura o reposición | Sin otro movimiento bancario | Ajuste positivo o negativo en su propia fila |

Al pulsar una fila se abren las operaciones correspondientes con el mes,
el corte y las cuentas elegidas. Los movimientos se presentan en páginas
de 20 y enlazan con el apunte original del proyecto. Los ajustes sin pago
abren la ficha de adelantos o el ciclo del fondo. La consulta de un proyecto
no muestra los movimientos privados ni las cuentas del otro.

[MoneyFlowEntries](web/app/Actions/Reports/Statistics/MoneyFlowEntries.php)
agrupa los apuntes de las cuentas seleccionadas por movimiento antes de
calcular las entradas y salidas. [BuildMoneyFlow](web/app/Actions/Reports/Statistics/BuildMoneyFlow.php)
contrasta la variación con los saldos de las cuentas y la suma del consumo
con el informe financiero del mismo periodo. Se muestra una advertencia si
alguno de los dos resultados difiere. La consulta es de lectura y respeta
los permisos de los proyectos archivados. No requiere migraciones ni cambios
en el DDL.

### Comprobaciones del bloque 6

El 21/12/2026 se reprodujo el [ejemplo de los cinco movimientos](FUTURAS_VERSIONES.md#dónde-se-ha-ido-mi-dinero)
en el navegador a 360, 820 y 1.280 píxeles. La cuenta pasó de 2.000 € a
2.595 €. De los 1.405 € que salieron, 955 € correspondían al envío a casa,
la inversión y el adelanto. El consumo fue de 450 € y quedaron 550 € de
presupuesto. Al incluir la cartera, la variación conjunta aumentó a 695 €
y el consumo se mantuvo en 450 €. También se abrió el pago del antivirus
desde su detalle y se comprobó el corte al día 3.

Las [pruebas de conciliación](web/tests/Feature/MoneyFlowTest.php) cubren
cuentas, tarjetas, fondos, adelantos, papelera, cambios de mes, permisos y
paginación. Se contrastaron además las [cuotas de crédito](web/tests/Feature/LoanManagementTest.php)
y el [reembolso de dos comidas con un único envío](web/tests/Feature/TransferReimbursementTest.php),
tanto con cargo en el mes del pago como con imputación al mes anterior.

La ejecución final en PHP 8.5 y MySQL 8.4 temporal superó 413 pruebas con
6.012 aserciones. Laravel Pint validó 280 archivos y Vite compiló los
recursos. El contador de cuentas se comprobó también con un formulario
simulado en Node. No se usaron datos de la instalación principal.

## Bloque 7. Gráficas y navegación

### Consultar las cifras

| Informe | Qué muestra la gráfica |
|---|---|
| Mensual | Las cinco categorías con mayor importe neto en valor absoluto. El resto de gastos y devoluciones se agrupan por separado para evitar que se compensen. |
| Anual | Ingresos con línea continua y círculos, gasto neto con línea discontinua y rombos. La tabla distingue la planificación de los meses con histórico. |
| Comparar | Presupuesto, gasto e ingresos con la misma escala entre periodos. En los periodos futuros se representa solo el presupuesto. |
| Análisis del gasto | Hasta tres categorías que más explican el cambio. Cada nombre enlaza con las operaciones que lo justifican. |
| Indicadores | Evolución del indicador y, si existe, objetivo personal con línea de puntos. Se conserva la unidad del indicador. |
| Saldo y presupuesto | Una barra para la variación de las cuentas y otra para el consumo del proyecto por cada tipo de operación. |

Las barras parten del cero. Si las devoluciones superan a los gastos, el
importe neto se extiende hacia la izquierda. Los valores exactos aparecen
en texto. Los meses conocidos sin gasto se representan con cero. La línea
se interrumpe si falta histórico o el indicador no se puede calcular.

En **Anual** e **Indicadores** se puede pulsar sobre un mes o recorrer la
gráfica con las flechas. Inicio y Fin seleccionan el primer y último mes.
La cifra cambia sin recargar la página. El enlace del mes abre su detalle.
«Ver tabla de datos» lleva a la tabla, que también está disponible sin
JavaScript. Los controles anterior y siguiente permiten recorrer los meses
en móvil aunque se oculten algunas abreviaturas por falta de espacio.

### Periodos y filtros

Las seis pestañas admiten Tab, flechas izquierda y derecha, Inicio y Fin.
Intro abre la pestaña con foco. En Mensual y Anual se puede ir directamente
a otro mes o año desde «Periodo y filtros del proyecto». Ambos admiten
el intervalo de años del comparador, de 1900 a 2199.

Mensual, Anual, Comparar y Análisis del gasto permiten retirar un filtro
o todos a la vez conservando el periodo. Los filtros de cuenta, categoría,
miembro, etiqueta, fondo y evento se validan en el proyecto activo.
Comparar y Análisis del gasto comparten los intervalos elegidos. Una
cuenta individual se conserva al abrir Saldo y presupuesto. Los indicadores
siguen calculándose sobre el proyecto completo. Las vistas que requieren
datos reales limitan el mes al actual cuando se parte de un mes futuro.

### Comprobaciones del bloque 7

El 21 de diciembre de 2026 se revisaron las seis pestañas con 38 movimientos
ficticios en MySQL temporal. Se probaron los temas claro y oscuro y anchos
de 360, 820 y 1.280 píxeles. En Anual se comprobó también el ancho de 320.
Se quitaron filtros por separado, se recorrió la gráfica con el teclado y
se abrió el informe de enero desde su nombre. Se corrigió una abreviatura
que se partía en dos líneas en Indicadores y se repitió la prueba en móvil.

Las [pruebas de visualización](web/tests/Feature/ReportVisualTest.php)
cubren escalas, devoluciones netas, interrupciones de la serie, objetivos
de valor cero, planificación, conservación de filtros y aislamiento de proyectos.

La suite completa pasó 419 pruebas con 6.077 aserciones en PHP 8.5 y
MySQL 8.4 temporal. Laravel Pint validó 282 archivos. Vite compiló los
recursos y Node verificó la sintaxis del módulo de navegación y gráficas.
No se observaron errores ni advertencias en la consola del navegador.

Se calculó el contraste de los colores base de las gráficas en ambos temas.
El texto secundario alcanzó al menos 4,64 a 1 sobre la superficie, el fondo
atenuado y la selección. Los rellenos sólidos de las barras alcanzaron al
menos 4,47 a 1 sobre la pista. La revisión de accesibilidad del conjunto
de la versión forma parte del bloque 8.

Este bloque no añade migraciones, dependencias externas ni cambios en los
datos financieros. El [bloque 8](ACEPTACION_1_8.md) recoge la comprobación
del conjunto de la versión.
