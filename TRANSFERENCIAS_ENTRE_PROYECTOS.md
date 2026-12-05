# Transferencias entre proyectos · SmartWallet 1.3.2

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
