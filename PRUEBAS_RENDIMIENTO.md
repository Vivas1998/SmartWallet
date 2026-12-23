# Pruebas de rendimiento y escala

Última ejecución completa el 22 de diciembre de 2026 con SmartWallet 1.9.0.

## Objetivo

SmartWallet se diseña para un uso doméstico habitual de dos personas y tres
proyectos, pero debe seguir siendo utilizable con hasta 100.000 movimientos en
un único proyecto. Este banco comprueba las consultas que más crecen con el
histórico sin imponer ese número como límite visible.

## Seguridad de la prueba

El banco solo puede ejecutarse cuando Laravel está en `testing` y el nombre de
la base termina en `_test`. Además, exige una base vacía antes de generar datos.
El lanzador utiliza `smartwallet_test`, alojada en memoria temporal, y detiene el
contenedor al finalizar incluso si se produce un error. Nunca consulta ni
modifica la base persistente `smartwallet`.

Desde PowerShell se ejecuta con:

```powershell
.\scripts\benchmark.ps1 -Movements 100000
```

Para una comprobación rápida durante el desarrollo se puede indicar una cifra
entre 1.000 y 100.000. La validación del objetivo final siempre se realiza con
100.000.

## Datos representativos

La prueba crea un usuario, un proyecto, tres cuentas y el catálogo inicial de
categorías. Distribuye 100.000 movimientos durante algo más de cuatro años con
esta mezcla:

- 70 % de gastos;
- 18 % de ingresos;
- 8 % de transferencias;
- 4 % de aportaciones a inversión;
- una etiqueta presente en el 10 % de los movimientos.

Después actualiza las estadísticas de MySQL. La tabla final distingue el tiempo
total, el de base de datos, la consulta más lenta y el número de consultas. Se
realiza una pasada de calentamiento salvo en el recorrido para CSV y la escritura
del lote.

## Planificación en 1.9.0

El 22/12/2026 se ejecutaron los **20 recorridos** con 1.000 y con 100.000
movimientos ficticios en MySQL 8.4.11 temporal, PHP 8.5.13 y Laravel 13.45.0.
Los dos tamaños cumplieron todos los objetivos. Se adoptó el límite local
de 2.500 ms de los informes agregados para los tres recorridos nuevos.

| Operación | 1.000 movimientos | 100.000 movimientos | Consultas con 100.000 | Objetivo |
|---|---:|---:|---:|---:|
| Panel mensual | 6,5 ms | 44,1 ms | 4 | 1.000 ms |
| Tarjetas adicionales del resumen | 74,7 ms | 532,4 ms | 37 | 2.500 ms |
| Patrimonio de 60 meses | 14,2 ms | 301,6 ms | 6 | 2.500 ms |
| Tres escenarios de 120 meses | 31,1 ms | 522,4 ms | 18 | 2.500 ms |
| Recorrido de exportación CSV | 102,0 ms | 9.827,6 ms | 2.401 | 30.000 ms |

El [banco de escala](web/app/Console/Commands/BenchmarkProjectScale.php)
mide la carga de las tarjetas opcionales por separado del resumen mensual.
Comprueba que se recuperan los indicadores elegidos y el fondo de prueba.
El historial debe devolver 60 cierres y su último valor debe coincidir con
el patrimonio actual.

La comparación usa tres alternativas con idéntica referencia histórica.
La primera aumenta los ingresos 100 € al mes, la segunda aumenta la inversión
100 € al mes y la tercera simula 12.000 € de financiación al 3,5 % durante
60 meses. Se comprueban los importes, el periodo y el capital pendiente.
Las definiciones se crean fuera del tiempo medido y se revierten al finalizar.
Los resultados son tiempos de servidor local. Excluyen el renderizado del
navegador y la red del HomeLab.

## Estadísticas en 1.8.0

El [banco de escala](web/app/Console/Commands/BenchmarkProjectScale.php)
incorpora cuatro recorridos para los informes de estadísticas. El 21/12/2026
los 17 recorridos cumplieron sus objetivos en los dos tamaños con PHP 8.5.13,
Laravel 13.45.0 y MySQL 8.4.11 en memoria. Las consultas corresponden a
la ejecución con 100.000 movimientos.

| Operación | 1.000 movimientos | 100.000 movimientos | Consultas | Objetivo máximo |
|---|---:|---:|---:|---:|
| Panel mensual | 2,5 ms | 41,2 ms | 4 | 1.000 ms |
| Listado mensual paginado | 8,8 ms | 125,5 ms | 13 | 1.200 ms |
| Listado filtrado por categoría | 0,9 ms | 2,4 ms | 2 | 1.200 ms |
| Listado filtrado por etiqueta | 1,1 ms | 5,8 ms | 2 | 1.500 ms |
| Informe anual | 9,9 ms | 218,0 ms | 9 | 2.500 ms |
| Comparación de cinco años | 33,5 ms | 739,0 ms | 40 | 8.000 ms |
| Saldos de cuentas | 1,6 ms | 84,8 ms | 1 | 1.200 ms |
| Saldo de fondo y evento | 2,9 ms | 60,6 ms | 4 | 1.200 ms |
| Informe anual por fondo y evento | 74,1 ms | 320,3 ms | 9 | 2.500 ms |
| Cierre mensual | 6,2 ms | 48,3 ms | 9 | 1.200 ms |
| Gasto frente a la media de 6 meses | 49,7 ms | 352,1 ms | 69 | 2.500 ms |
| Detalle paginado del gasto | 47,1 ms | 356,2 ms | 69 | 2.500 ms |
| Indicadores de 12 meses | 18,4 ms | 504,0 ms | 18 | 2.500 ms |
| Saldo, presupuesto y gastos | 14,2 ms | 323,1 ms | 15 | 1.200 ms |
| Recorrido para CSV completo | 81,5 ms | 7.596,1 ms | 2.401 | 30.000 ms |
| Revisar 30 gastos | 44,7 ms | 215,6 ms | 28 | 2.500 ms |
| Confirmar 30 gastos | 170,4 ms | 343,9 ms | 343 | 2.500 ms |

La muestra de estadísticas utiliza el último mes completo. El análisis y
el detalle comparan los primeros 28 días con los mismos días de los seis
meses anteriores. El detalle vuelve a generar la comparación y carga la
primera página de operaciones. El importe de ambos se contrasta con la
suma de gastos del periodo en el conjunto ficticio.

La serie anual calcula diez indicadores por mes. Se contrasta el último mes
con el informe de saldo, el gasto registrado y el consumo de presupuesto.
El informe de saldo incluye el detalle paginado de gastos propios. Se
comprueba que el saldo inicial, las altas y la variación explican el saldo
final. El banco falla si alguna de estas comprobaciones falla.

Los límites nuevos siguen las referencias del informe anual (2.500 ms)
y los saldos de cuentas (1.200 ms). Se mide la lógica de la aplicación y
el acceso a MySQL en Docker local. La generación de HTML, el navegador,
la descarga del CSV y la latencia del servidor real quedan fuera de la
medición. Son muestras individuales y pueden variar según el equipo.

## Presupuestos avanzados en 1.7.0

El [banco de escala](web/app/Console/Commands/BenchmarkProjectScale.php)
vincula uno de cada diez gastos a un evento y a un fondo con saldo inicial
suficiente. En el proyecto grande son 7.000 de los 70.000 gastos. Se comprueba
que el evento suma esos pagos una sola vez, que el fondo queda a cero y que los
pagos cubiertos del año no vuelven a consumir presupuesto.

El 20/12/2026 las trece mediciones cumplieron sus objetivos en los dos tamaños,
con PHP 8.5.14, Laravel 13.45.0 y MySQL 8.4.11 temporal. La columna de consultas
corresponde a la ejecución con 100.000 movimientos.

| Operación | 1.000 movimientos | 100.000 movimientos | Consultas | Objetivo máximo |
|---|---:|---:|---:|---:|
| Panel mensual | 3,5 ms | 44,8 ms | 4 | 1.000 ms |
| Listado mensual paginado | 9,6 ms | 99,4 ms | 13 | 1.200 ms |
| Listado filtrado por categoría | 1,0 ms | 1,9 ms | 2 | 1.200 ms |
| Listado filtrado por etiqueta | 1,7 ms | 4,4 ms | 2 | 1.500 ms |
| Informe anual | 13,4 ms | 243,9 ms | 9 | 2.500 ms |
| Comparación de cinco años | 50,2 ms | 905,5 ms | 40 | 8.000 ms |
| Saldos de cuentas | 2,5 ms | 96,8 ms | 1 | 1.200 ms |
| Saldo de fondo y evento | 3,4 ms | 78,3 ms | 4 | 1.200 ms |
| Informe anual por fondo y evento | 98,9 ms | 336,6 ms | 9 | 2.500 ms |
| Cierre mensual | 10,2 ms | 53,3 ms | 9 | 1.200 ms |
| Recorrido para CSV completo | 98,5 ms | 9.021,5 ms | 2.401 | 30.000 ms |
| Revisar 30 gastos | 51,8 ms | 259,0 ms | 28 | 2.500 ms |
| Confirmar 30 gastos | 270,9 ms | 405,7 ms | 343 | 2.500 ms |

El recorrido para CSV carga relaciones en lotes de 500 y calcula el desglose
de fondos y eventos. Quedan fuera la escritura del archivo, la red y el navegador.
En la primera ejecución se superaron los 30 segundos. Se limitó el cálculo de las
devoluciones anteriores a las filas que las necesitan. Con esa corrección el
recorrido completo tardó 9,02 segundos. Las cifras son mediciones locales de
una ejecución por tamaño. El hardware y la actividad del servidor pueden variar.

## Movimientos avanzados en 1.6.0

El 16/12/2026 se ejecutó el [banco de escala](web/app/Console/Commands/BenchmarkProjectScale.php)
en un entorno Docker independiente con MySQL 8.4.11 en memoria. Para que las
pruebas cortas incluyan movimientos del mes medido, el generador empieza por
la fecha de hoy y retrocede un día por operación, repitiendo el ciclo cuando
llega al comienzo del intervalo. Pasaron las diez mediciones con 1.000 y
100.000 movimientos. Esta tabla recoge la medición de la 1.6.0 con 100.000.

| Operación | Tiempo | Consultas | Objetivo máximo |
|---|---:|---:|---:|
| Panel mensual | 3,3 ms | 3 | 1.000 ms |
| Listado mensual con saldos posteriores | 93,4 ms | 9 | 1.200 ms |
| Listado por categoría | 2,0 ms | 2 | 1.200 ms |
| Listado por etiqueta | 3,1 ms | 2 | 1.500 ms |
| Informe anual | 195,4 ms | 8 | 2.500 ms |
| Comparación de cinco años | 538,6 ms | 35 | 8.000 ms |
| Saldos de cuentas | 88,0 ms | 1 | 1.200 ms |
| Recorrido para CSV completo | 5.090,7 ms | 1.401 | 30.000 ms |
| Revisión de 30 gastos | 181,3 ms | 21 | 2.500 ms |
| Confirmación de 30 gastos | 334,7 ms | 336 | 2.500 ms |

Las dos operaciones nuevas usan un objetivo local de 2.500 ms por paso,
la referencia empleada para el informe anual. Se midieron los servicios de
Laravel y MySQL. Quedan fuera el renderizado del navegador, la transmisión
y, en el caso del CSV, la generación y descarga del archivo. El listado mensual
utilizó `movements_project_active_date`, con 896 filas estimadas.

El banco revisa los 30 gastos manuales más recientes y los cambia de cuenta
después de medir el resto de recorridos. Comprueba el traslado de los 30 gastos,
el saldo exacto de ambas cuentas y los 30 registros de auditoría con la misma
referencia. Fuera del tiempo medido, reenvía la confirmación y verifica que se
reconoce el reintento sin repetir la operación.

## Primera medición con 100.000 movimientos

Medición realizada en el entorno Docker local. Los tiempos pueden variar según
el equipo, por lo que el criterio automático es el objetivo máximo y no un valor
exacto.

| Recorrido | Resultado | Objetivo máximo |
| --- | ---: | ---: |
| Panel mensual | 3,2 ms | 1.000 ms |
| Listado mensual paginado | 5,6 ms | 1.200 ms |
| Filtro por categoría | 1,4 ms | 1.200 ms |
| Filtro por etiqueta | 3,8 ms | 1.500 ms |
| Informe anual | 128,5 ms | 2.500 ms |
| Comparación de cinco años | 487,1 ms | 8.000 ms |
| Saldos de cuentas | 84,5 ms | 1.200 ms |
| Recorrido completo para CSV | 4.513,4 ms | 30.000 ms |

Todos los recorridos cumplieron el objetivo. El recorrido CSV carga los datos y
sus relaciones en lotes reales de 500 registros; no incluye el tiempo de
descarga del archivo desde el navegador.

## Saldo tras cada movimiento en 1.5.1

El 15 de diciembre de 2026 se volvió a ejecutar el banco completo en MySQL
temporal con 100.000 movimientos ficticios. El listado mensual paginado
incluye ahora el [cálculo de saldos](web/app/Actions/Movements/BuildMovementBalances.php).
La consulta agrupa el histórico anterior al primer día visible y acumula los
apuntes por cuenta, fecha y movimiento antes de seleccionar las filas de la página.

El recorrido de 30 movimientos tardó **96,1 ms** frente al objetivo de 1.200 ms.
De sus nueve consultas, una calcula los saldos de toda la página. La medición
incluye la carga de las relaciones indicadas en el banco y excluye la
representación de la vista en el navegador. Los ocho recorridos cumplieron
sus objetivos.

## Optimizaciones aplicadas

- Los índices de movimientos comienzan por proyecto y estado de papelera antes
  de los campos de filtro y fecha.
- El listado mensual usa el índice `movements_project_active_date` y estimó 928
  filas para el mes medido.
- El índice compuesto de movimiento original, estado e importe evita recorrer
  el histórico al calcular devoluciones. El listado mensual pasó de unos 411 ms
  en la referencia inicial a 5,6 ms.
- El panel calcula gastos, devoluciones e ingresos en una sola consulta; junto a
  los últimos movimientos utiliza dos consultas en vez de cuatro.
- El presupuesto agrupa gastos y devoluciones por categoría en una sola lectura.
- La papelera dispone de índices separados para su vista por proyecto y para la
  purga global de registros vencidos.

## Repetición y aceptación

El comando devuelve un código de error si procesa menos movimientos de los
esperados o si cualquier recorrido supera su objetivo. Antes de una entrega se
ejecutarán tanto este banco como la suite funcional completa. Esta prueba evita
regresiones evidentes, pero no sustituye la revisión de experiencia real en el
navegador ni una futura prueba en el hardware definitivo del homelab.
