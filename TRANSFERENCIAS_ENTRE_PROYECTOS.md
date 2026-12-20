# Transferencias entre proyectos · SmartWallet

## Reembolsar adelantos en la 1.7.1

Si adelantas dos comidas de 150 € y 100 € y el hogar te envía 250 € en
una sola transferencia, puedes conservar los dos gastos y los dos apuntes
del envío. La actualización por sí sola mantiene la clasificación anterior.

1. En tu proyecto personal, edita cada gasto. Marca **He adelantado dinero**,
   usa la misma ficha, por ejemplo «Cuenta común», e indica 150 € en el primero
   y 100 € en el segundo. La ficha agrupa los pagos y queda en tu proyecto.
2. En **Movimientos → Entre proyectos** localiza los 250 € y pulsa **Vincular a adelantos**
   desde cualquiera de los dos proyectos. Si el envío todavía no figura en
   SmartWallet, abre el proyecto común, selecciona **Reembolsar adelantos**
   al registrar una transferencia puntual y pulsa **Elegir adelantos**.
3. Selecciona la ficha. Revisa la propuesta por antigüedad o elige **Elegir gastos
   e importes** para excluir otros gastos de esa ficha. Solo cuentan adelantos
   pendientes en la fecha del envío. El reparto tiene que sumar exactamente
   el importe transferido.
4. Marca **Consumir presupuesto** en el origen. Elige el mes de la comida,
   la categoría y, si procede, la subcategoría del proyecto común. El mes
   puede ser anterior a la fecha bancaria. Un envío admite una única imputación
   por el total. La casilla desactivada conserva el presupuesto.
5. Pulsa **Revisar reparto**. Comprueba fechas, importes, efecto en cada
   cuenta y lo que quedará pendiente de cada gasto. Pulsa **Confirmar reembolso**.

| Resultado del ejemplo completo | Personal | Común |
|---|---:|---:|
| Variación bancaria por las dos comidas y el reembolso | 0 € | −250 € |
| Consumo de presupuesto | 0 € | 250 € |
| Ingreso ordinario | 0 € | 0 € |

Si solo se transfieren 200 €, el reparto automático aplica 150 € al primer
gasto y 50 € al segundo. Los otros 50 € siguen pendientes. Se pueden elegir
otras cantidades a mano. Si ya hay un envío registrado, no añadas un segundo
cobro ni uses **Devolver**, que registra una devolución del comercio.

### Correcciones y permisos

**Revisar o desvincular reembolso** permite reabrir el reparto completo y
liberar el presupuesto imputado sin modificar los saldos. Puedes volver a
vincular el mismo envío con un reparto corregido. Para editarlo o enviarlo
a la papelera, desvincúlalo antes. Restaurarlo recupera la transferencia
ordinaria. Las series mantienen su programación y cada aparición ya
registrada puede vincularse por separado.

Hace falta poder registrar movimientos en los dos proyectos al revisar y
al confirmar. Solo se comparte el concepto del envío, su importe y su fecha.
La ficha y el reparto detallado permanecen en el destino. Cada proyecto
conserva su historial y los cambios se guardan juntos.

Las [pruebas locales](web/tests/Feature/TransferReimbursementTest.php) cubren
las dos comidas, pagos parciales, una fecha de imputación distinta, permisos,
dos revisiones del mismo envío, correcciones y restauración.

El 20/12/2026 pasaron 361 pruebas con 5.249 comprobaciones, incluidas las ocho
específicas de reembolsos entre proyectos. Vite compiló los recursos y Pint
validó 254 archivos. El DDL y las 28 migraciones generaron esquemas equivalentes
en MySQL 8.4 temporal. Al aplicar la migración 28 al DDL de la 1.7.0 se
conservaron cinco operaciones ficticias, una de cada tipo anterior. No se
modificaron las bases de datos de uso habitual ni el servidor.

### Revisión en Chrome

Se revisó la interfaz en Chrome 159 con datos ficticios en MySQL temporal.
Se probaron anchos de 360, 768, 1.024 y 1.440 px, con los temas claro y
oscuro. Se acortó la opción **Reembolsar adelantos** para que se leyera
completa en móvil. **Total del envío** identifica el importe original
incluso después de repartirlo.

| Prueba | Resultado |
|---|---|
| Registrar 250 € y repartir manualmente 150 € y 100 € | Ambos gastos saldados. Del presupuesto común de 1.000 € quedan 750 €. |
| Desvincular el envío y volver a vincularlo | Los dos apuntes bancarios se conservan. Se vuelve a aplicar el gasto una sola vez. |
| Vincular 200 € a las dos comidas por antigüedad | Quedan 50 € en la segunda comida y 800 € de presupuesto común. |
| Intentar compensar por encima de lo pendiente | Se muestra un aviso y se conservan los importes anteriores. |

Se verificaron los selectores de ficha, categoría y subcategoría. Los controles
de axe-core 4.14.1 no detectaron infracciones en las vistas probadas y no se
observaron errores de JavaScript ni desbordamiento horizontal de la página.

## Registrar la aportación mensual a la cuenta común

1. Abre tu proyecto personal y entra en **Movimientos → Entre proyectos**.
2. Despliega **Nueva transferencia a otro proyecto**. Elige tu cuenta corriente
   y la cuenta común del proyecto familiar.
3. Escribe «Aportación al hogar» y **800,00 €**. El concepto se comparte con
   ambos proyectos, así que evita incluir información privada.
4. Selecciona la fecha del primer envío y la frecuencia **Mensual**. Puedes
   dejar vacía la fecha final. Si ya registraste aportaciones anteriores, empieza
   por la primera que falte para evitar duplicarlas.
5. Pulsa **Guardar en ambos proyectos**. El envío bancario se hace por separado.

| Efecto del envío | Personal | Hogar |
|---|---:|---:|
| Saldo de la cuenta corriente | −800 € | +800 € |
| Patrimonio financiero | −800 € | +800 € |
| Ingresos, gastos y presupuesto consumido | 0 € | 0 € |

Si después compras comida por 90 € desde la cuenta común, registra ese gasto
solo en Hogar. Allí se consumirán 90 € del presupuesto. Cada integrante puede
registrar su propia aportación si tiene acceso a ambos proyectos.

## Consulta y correcciones

- El periodo muestra lo enviado, lo recibido y la diferencia. Los informes
  separan estos importes de las transferencias internas. El CSV identifica el
  sentido del movimiento con los datos del proyecto exportado.
- El importe y el concepto pueden corregirse para una operación o para las
  próximas fechas de una serie. Para cambiar las cuentas o la fecha de una
  operación, retírala y vuelve a registrarla. Para cambiar la frecuencia,
  pausa la serie y crea otra con la nueva programación.
- Retirar una operación envía ambos apuntes a sus papeleras. Se restauran juntos
  y caducan a los 30 días. Retirar una aparición conserva el resto de la serie.
- La operación admite cuentas activas de la misma moneda a partir de su fecha
  inicial. Una tarjeta de crédito puede recibir un pago que reduce su deuda.

## Permisos y automatización

Desde 1.3.3 el propietario y los administradores gestionan las recurrencias.
Los miembros también pueden registrar transferencias puntuales. Consulta la
[tabla de permisos vigente](ROLES_Y_PERMISOS.md).

| Acción | Acceso necesario |
|---|---|
| Consultar el movimiento local y sus importes | Pertenecer al proyecto. |
| Ver nombres de las dos cuentas y proyectos | Pertenecer a ambos. |
| Registrar una operación, corregirla, retirarla o restaurarla | Poder registrar movimientos en ambos proyectos. |
| Crear, modificar o reanudar una serie | Administrar recurrencias en origen y registrar movimientos en destino. |
| Pausar por seguridad | Poder gestionar la serie o ser propietario o administrador de cualquiera de los dos proyectos activos. |

Las operaciones puntuales aparecen en ambos calendarios si marcas la casilla.
Las series diarias, semanales, mensuales y anuales aparecen automáticamente.
Los importes previstos afectan a los saldos cuando se registran. Si el día 31
no existe en un mes, se usa el último día y se conserva el día de referencia.

Al arrancar se recuperan las fechas vencidas y se avisa en los dos proyectos.
Si al generar falta autorización o una cuenta o proyecto está archivado, la
serie se pausa. Al reanudar se omiten las fechas anteriores a hoy. Si hubo
envíos reales durante la pausa, regístralos como operaciones puntuales.

## Instalación y validación local

En una instalación existente ajusta `APP_VERSION` en `web/.env` al número de `VERSION`.
El arranque habitual de la aplicación en Docker ejecuta las migraciones. Si
ya tienes los contenedores en marcha, aplica la nueva migración con
`docker compose exec app php artisan migrate`. Para instalaciones desde cero
se actualizó la [DDL](web/database/ddl/smartwallet.mysql.sql) y su inicializador.
La DDL es para una base vacía.

El 5 de diciembre de 2026 se comparó la instalación desde DDL con la de
migraciones en MySQL temporal. Coincidieron las 35 tablas y las 21 migraciones.
Las [pruebas de transferencias](web/tests/Feature/ProjectTransferTest.php)
incluyen la reversión de ambos apuntes si falla el segundo, permisos, informes,
calendario, papelera y recuperación. Se comprobó el ancho de los formularios
en los temas claro y oscuro a 360, 720 y 1440 px.

Pasaron las 150 pruebas de la aplicación con 1368 comprobaciones, incluida la
generación durante el cambio de hora en Madrid. Vite compiló los recursos de
producción y Laravel Pint validó los 165 archivos PHP.
