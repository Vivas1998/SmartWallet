# Patrimonio financiero · SmartWallet 1.3.1

Abre **Patrimonio** dentro de un proyecto o pulsa **Ver desglose** junto al
importe del resumen. Todos los roles pueden consultar el cálculo,
incluso en proyectos archivados. Cada proyecto tiene un total independiente.

## Qué suma y qué resta

SmartWallet calcula la diferencia entre los saldos a favor y las deudas o
saldos negativos. Utiliza los apuntes confirmados hasta hoy, según la zona
horaria del proyecto. Al volver a abrir la pantalla se recalcula el importe.

| Concepto | Ejemplo | Tratamiento |
|---|---:|---|
| Cuenta corriente y efectivo | 5.000 € | Se suman los saldos. Un descubierto resta. |
| Ahorro | 10.000 € | Se cuenta una vez, aunque tenga objetivos asociados. |
| Inversión | 15.000 € | Saldo inicial más aportaciones menos retiradas. |
| Tarjeta de crédito | −250 € | Se resta la deuda. Un saldo a favor suma. El límite queda fuera. |
| Préstamo | −12.000 € | Se resta únicamente el capital pendiente. |
| **Patrimonio financiero neto** | **17.750 €** | **30.000 € a favor menos 12.250 € pendientes.** |

La inversión representa el capital registrado. La aplicación todavía no sigue
las cotizaciones ni valora otros bienes como una vivienda o un vehículo.

## Por qué una amortización cambia el total

Si pagas una cuota de 281,82 € con 60 € de intereses, la cuenta baja 281,82 €
y la deuda baja 221,82 €. El patrimonio disminuye 60 €. El capital devuelto ya
se refleja en la menor deuda. Añadirlo de nuevo duplicaría ese importe.

Una amortización sin intereses ni comisión desde una cuenta incluida deja el
patrimonio igual. También lo hace una transferencia entre dos cuentas incluidas.
La modalidad presupuestaria del préstamo no modifica estos cálculos.

## Cuentas archivadas y fechas

El resumen utiliza las cuentas activas. Si hay cuentas archivadas con saldo,
**Incluir archivadas en el cálculo** permite ver cómo cambia el total, incluidas
las deudas de tarjetas archivadas. El cambio solo afecta a esa consulta. Para
volver al cálculo habitual pulsa **Excluir archivadas**.

Las cuentas empiezan a contar en la fecha de su saldo inicial. Las previsiones
de calendario, el presupuesto sin gastar, los intereses futuros y los movimientos
en la papelera quedan fuera del cálculo.

## Instalación y pruebas

Esta función usa el mismo esquema que el bloque de créditos. Se conservan las
34 tablas y 20 migraciones de la DDL. En una instalación existente actualiza
`APP_VERSION` en `web/.env` al número de `VERSION` y sigue la [guía de actualización](INSTALACION_EN_OTRO_EQUIPO.md).

Las [pruebas de patrimonio](web/tests/Feature/NetWorthTest.php) comprueban
saldos, transferencias, archivos, fechas y permisos. Las [pruebas de créditos](web/tests/Feature/LoanManagementTest.php)
comprueban también el desembolso, los intereses, las comisiones, la liquidación
y la corrección de pagos.

El 5 de diciembre de 2026 se completó la validación local de la versión 1.3.1.
Pasaron las 141 pruebas de la aplicación, con 1238 comprobaciones en MySQL de
pruebas. Laravel Pint validó los 159 archivos PHP y Vite compiló los recursos
de producción. Se revisó la vista con datos de ejemplo a 360, 720 y 1440 px
en los temas claro y oscuro, sin desbordamiento horizontal.
