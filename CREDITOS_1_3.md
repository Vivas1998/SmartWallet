# Créditos y amortizaciones

Primer bloque de SmartWallet 1.3.0 en desarrollo. Cada proyecto tiene su propia
pestaña **Créditos**. Los importes se expresan en euros y las fechas de vencimiento
siguen la hora de Madrid.

## Incorporar un préstamo

1. Entra en **Créditos → Nuevo crédito**. Elige la cuenta de pago y una categoría
   de gasto. La subcategoría es opcional.
2. Para un crédito existente indica el capital original, lo que debes hoy, los
   meses restantes y el próximo vencimiento. El saldo inicial de tus cuentas se
   conserva. El porcentaje amortizado incluye lo que ya habías devuelto.
3. Para uno nuevo puedes añadir el desembolso a la cuenta si recibiste ese
   dinero y todavía no figura en su saldo. El desembolso queda fuera de los
   ingresos ordinarios. Si la entidad pagó directamente al comercio, deja la
   casilla desmarcada.
4. Introduce el TIN anual, incluido el 0 %. SmartWallet estima la cuota con el
   sistema francés. Puedes introducir la cuota del banco. La última absorbe el
   saldo pendiente y los ajustes por redondeo. Revisa la última fila si indicas
   una cuota distinta de la calculada.
5. En los préstamos variables, actualiza manualmente el TIN en **Configuración**
   cuando se revise. Los pagos confirmados mantienen su desglose.

El cuadro supone meses completos a tipo constante hasta la siguiente revisión.
El recibo puede diferir por fechas de valor, días reales o condiciones del
contrato. Puedes corregir los importes al registrar cada pago.

## Registrar una cuota una sola vez

El calendario muestra las fechas previstas. Por defecto confirmas los recibos
manualmente en orden de vencimiento. Puedes cambiar la fecha efectiva, la cuenta,
el total, los intereses y la comisión. La diferencia reduce el capital pendiente.

Si activas el registro automático, el programador contabiliza los vencimientos,
incluidos los atrasados. Al recuperar pagos se muestra un aviso en el proyecto.
Ante un posible duplicado o datos incompatibles se pausa el registro automático.
Revisa el recibo y vuelve a activarlo en la configuración cuando corresponda.
SmartWallet no envía órdenes al banco.

### Si ya existe el gasto

- Para la próxima cuota, usa **Registrar cuota → Vincular un gasto existente**.
  Puedes buscar por mes o concepto. Se conserva el apunte bancario y se reduce
  la deuda una sola vez.
- Si la cuota ya estaba descontada del capital pendiente que introdujiste al dar
  de alta el crédito, usa **Vincular recibo histórico**. Se registra el desglose
  sin volver a reducir la deuda. Puede cambiar el presupuesto histórico según la
  modalidad elegida. Los intereses pagados solo incluyen recibos registrados.
- Puedes vincular recibos recurrentes de uno en uno. El propietario puede pausar
  su serie desde el formulario. Evita mantener a la vez dos automatizaciones
  para el mismo pago. Los gastos con devoluciones quedan fuera del selector.

## Cuenta, presupuesto y patrimonio

Para una cuota de 281,82 € con 60 € de intereses y sin comisión, el banco baja
281,82 € y la deuda baja 221,82 €. La modalidad elegida determina qué se incluye
en gastos y presupuesto.

| Modalidad | Consumo del ejemplo |
|---|---:|
| Cuota completa, predeterminada | 281,82 € |
| Solo intereses y comisiones | 60,00 € |
| Excluir del presupuesto | 0,00 € |

Si ya registraste la compra completa como gasto, considera computar solo el coste
financiero para evitar contar otra vez el capital. En los informes mensuales y
anuales puedes consultar por separado el capital, los intereses, las comisiones
y lo incluido en presupuesto. El CSV conserva el importe bancario y añade el
desglose. La [calculadora de patrimonio](PATRIMONIO_1_3_1.md) descuenta el capital pendiente.

## Simular y amortizar

En **Simular amortización** compara mantener el préstamo, reducir la cuota o
acortar el plazo. Prueba una aportación única, mensual, trimestral, semestral o
anual. Puedes empezar ahora o tras una cuota concreta, por ejemplo cada diciembre.
La simulación limita la última aportación al saldo pendiente y descuenta la
comisión fija o porcentual de cada operación para estimar el ahorro neto.

Las simulaciones son de consulta. Para registrar una amortización real entra en
**Amortizar** y confirma el capital, los intereses devengados y la comisión real.
Por defecto solo los intereses y la comisión consumen presupuesto. Puedes incluir
también el capital. Si liquidas la deuda, el crédito pasa a **Mostrar finalizados**
y conserva el historial.

## Permisos y correcciones

Los miembros pueden consultar, simular y registrar cuotas ordinarias. Los
propietarios administran las condiciones, las amortizaciones extraordinarias,
la vinculación histórica y las correcciones. Los proyectos archivados son de
consulta. Las operaciones quedan en el historial del proyecto.

Para corregir un pago, el propietario puede deshacer el último registro desde el
historial del crédito. Un gasto vinculado recupera su tratamiento original. Un
cargo creado desde Créditos pasa a la papelera y, si se restaura, se recupera
como gasto independiente. Para corregir pagos anteriores, deshaz primero los
posteriores. Revisa las condiciones recuperadas y la automatización antes de
volver a registrar los recibos.

## Instalación y comprobación en desarrollo

En una instalación existente, conserva los archivos de entorno y realiza una
copia antes de actualizar. El arranque habitual con `.\scripts\start.ps1`
reconstruye los servicios, inicia Vite y aplica la migración pendiente.
La [DDL consolidada](web/database/ddl/smartwallet.mysql.sql) se reserva para una
base vacía.

El 04/12/2026 se compararon en MySQL 8.4 temporal tres recorridos de instalación.
Las migraciones desde cero, la DDL completa y la actualización desde el esquema
de 1.2.2 coincidieron en las 34 tablas, columnas, índices, claves y 20 migraciones.
Se comprobaron las cinco pantallas en Chrome a 360 y 1440 px con datos ficticios.
Las [pruebas de créditos](web/tests/Feature/LoanManagementTest.php) cubren cálculos,
permisos, aislamiento, calendario, recuperación, vinculación, informes y correcciones.
La validación en la VM queda pendiente del despliegue.
