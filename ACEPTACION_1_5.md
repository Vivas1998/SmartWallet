# SmartWallet 1.5.0 · Aceptación de adelantos y compensaciones

**15 de diciembre de 2026 · Bloque 8 de 8 completado en desarrollo local.**
Se verificaron los [casos de uso aprobados](REQUISITOS_1_5.md#casos-de-uso-y-resultados-esperados)
con datos ficticios en un proyecto Docker independiente, con MySQL temporal
en memoria. La prueba dejó intactos los volúmenes de usuario. La publicación
en GitHub y la actualización de la instalación habitual son pasos separados.

## Resultados de los casos de uso

Cada caso de la tabla parte de 2.000 € en la cuenta y 1.000 € de presupuesto
mensual. La aportación se deja fuera del presupuesto salvo que se indique lo contrario.

| Operación | Resultado comprobado |
|---|---|
| Antivirus de 55 € en diciembre | El saldo baja a 1.945 €. Quedan 1.000 € de presupuesto y 55 € por cobrar. |
| Cobro de 30 € en diciembre y 25 € en enero | El saldo pasa por 1.975 € y vuelve a 2.000 €. Los 25 € pendientes al cierre pasan a enero y se saldan. Ambos meses conservan su presupuesto y registran 0 € de ingreso propio. |
| Adelanto de 120 € para una cuota de 100 € | Quedan 1.880 € en la cuenta y 20 € a favor. La cuota está saldada. |
| Adelanto de 80 € para una cuota de 100 € | Quedan 1.920 € en la cuenta y 20 € por pagar. El saldo baja a 1.900 € cuando se paga la diferencia. |
| Adelanto y cuota de 100 € | Quedan 1.900 € en la cuenta. Tanto el pendiente de cobro como el de pago quedan a cero. |
| Cuota imputada al presupuesto de enero con 80 € adelantados | Los 100 € consumen presupuesto en enero. Pagar 20 € en febrero deja intacto el presupuesto de febrero. |

Las [pruebas de aceptación](web/tests/Feature/AdvanceAcceptanceTest.php) recorren
las rutas de alta, compensación y pago. Estas comprobaciones adicionales cubren
los casos que combinan varias operaciones.

- **Reparto.** Se aplicaron 100 € a compras de 35, 18, 42 y 25 €. Por antigüedad
  quedan 20 € en la última. Con el reparto manual de 15, 18, 42 y 25 € quedan
  los mismos 20 € en la primera. Véanse las [pruebas de aportaciones](web/tests/Feature/AdvanceSettlementTest.php).
- **Cobro y vinculación.** Se comprobó el cobro en otra cuenta del proyecto.
  En Edge se vincularon 25 € de un ingreso existente de 38 €. Quedaron 13 €
  de ingreso propio y se conservó el único abono bancario de 38 €.
  Véanse las [pruebas de cobros](web/tests/Feature/AdvanceCollectionTest.php).
- **Operaciones simultáneas.** Dos procesos PHP intentaron asumir 40 € cada uno
  sobre los mismos 55 € pendientes en MySQL. Se guardó una operación, se rechazó
  la otra y quedaron 15 € pendientes. También se probaron envíos repetidos,
  pantallas desactualizadas e importes fuera del límite.
- **Patrimonio.** En el escenario combinado del navegador quedaban 20 € por cobrar.
  Al incluirlos, el patrimonio pasó de 1.738 € a 1.758 €. La preferencia persistió
  al recargar y pudo desactivarse. Las [pruebas de informes](web/tests/Feature/AdvanceReportingTest.php)
  comprueban también los límites por categoría, el cambio de año y los cierres corregidos.
- **Correcciones y permisos.** Se verificaron los cinco tipos de anulación o
  desvinculación, los pagos conservados, la restauración, el historial y el CSV.
  Se comprobaron los [permisos por rol](ROLES_Y_PERMISOS.md#adelantos-de-la-150),
  los proyectos archivados y el aislamiento entre proyectos. Véanse las
  [pruebas de anulación](web/tests/Feature/AdvanceCancellationTest.php).

## Actualización e instalación limpia

Se compararon tres caminos en MySQL 8.4.11.

1. Se cargó el esquema de 1.4.1 con sus 22 migraciones en una base temporal.
   Tras crear un proyecto ficticio con dos cuentas y tres movimientos, se aplicó
   únicamente [la migración de adelantos](web/database/migrations/2026_12_14_000100_create_advance_tables.php).
   La comparación por tabla de los recuentos y las huellas SHA-256 confirmó que
   se conservaron las 125 filas de las 34 tablas anteriores ajenas al historial.
   Se mantuvieron los 22 registros previos de migración y el saldo de 1.983 €.
   Una segunda ejecución encontró cero migraciones pendientes.
2. Se importó el [DDL de 1.5.0](web/database/ddl/smartwallet.mysql.sql) en otra
   base vacía del mismo servidor temporal.
3. La suite de Laravel creó el esquema desde cero mediante las 23 migraciones.

Los tres esquemas coincidieron en **40 tablas, 117 claves foráneas y 3 restricciones
de importe positivo**, además de columnas, índices y nombres de las 23 migraciones.
En la comparación se ignoraron los contadores de autoincremento y la escritura
redundante del juego de caracteres de la misma intercalación.

La [prueba del instalador](web/tests/Feature/InstallationSchemaTest.php) comprueba
en cada ejecución la lista de tablas, el historial y los destinos de las inserciones
leyendo el DDL como texto. La importación y la comparación completa de los esquemas
se hicieron por separado en esta aceptación.

## Interfaz y accesibilidad

En Edge 159 se revisaron el acceso y 18 vistas de proyecto, incluidos el alta,
las compensaciones, las anulaciones, el historial, los informes y la papelera.

- Se completaron 37 análisis con axe-core 4.14.1, incluido el acceso y las
  vistas a 1.440 px en claro y a 360 px en oscuro. Las reglas automáticas
  de nivel A y AA ejecutadas no detectaron infracciones.
- Se comprobaron encabezado principal, región principal, identificadores únicos,
  etiquetas, referencias ARIA y ausencia de desbordamiento horizontal de página.
- Con el zoom nativo al 200 %, el ancho disponible pasó de 1.408 a 704 px.
  Las 18 vistas de proyecto conservaron el contenido dentro del ancho de página.
- Con Tab se alcanzó el botón de alta con foco visible. Intro abrió el formulario
  con el foco en el nombre y Escape devolvió el foco al botón.

Se usaron ventanas de navegador con anchos de móvil. Queda fuera de esta prueba
la evaluación humana con lector de pantalla y dispositivos físicos.

## Repetir las comprobaciones

Con Docker Desktop iniciado, desde la raíz de SmartWallet se puede ejecutar
la suite en el perfil de pruebas. Utiliza `smartwallet_test`.

```powershell
docker compose --profile testing config --quiet
.\scripts\test.ps1
```

Resultado con PHP 8.5.13 y Laravel 13.45.0 — **233 pruebas superadas y 2.934
comprobaciones**. Incluye los movimientos ordinarios, devoluciones comerciales
y transferencias entre proyectos. Pint validó 206 archivos PHP. Se compilaron
las vistas Blade y los recursos de Vite. El manifiesto, el CSS y el JavaScript
coincidieron con la compilación local.

Las comprobaciones de navegador, concurrencia y actualización requieren un
entorno desechable y se realizaron aparte. Para actualizar una instalación
con datos, sigue el [procedimiento de actualización](INSTALACION_EN_OTRO_EQUIPO.md#7-actualizar-smartwallet-en-ese-equipo).
El DDL está reservado para bases vacías.
