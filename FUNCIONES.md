# Funciones · SmartWallet

## Integradas

- Desde `1.0.0` cada proyecto financiero dispone de miembros, cuentas, ingresos, gastos, transferencias, devoluciones, categorías y etiquetas. Incluye presupuestos, cierre mensual, objetivos de ahorro, recurrencias, informes, exportación CSV, papelera y auditoría.
- `1.1.0` añadió el calendario financiero, las planificaciones puntuales y la comparación entre importes reales y previstos. `1.1.1` incorporó el archivo DDL para reconstruir el esquema.
- `1.2.0` añadió los temas claro, oscuro y automático, el presupuesto restante en la tarjeta de proyecto, los límites por subcategoría y los campos personalizados.
- [1.2.1](CHANGELOG.md#121--2026-12-04) incorpora el icono con la S en las pestañas, favoritos, accesos directos y cabeceras, incluidos el inicio de sesión y el registro.
- El 04/12/2026 Pablo confirmó que `1.2.0` funciona en la VM 100 del MSI. Se comprobó el [acceso desde el sobremesa y el móvil y la persistencia en MySQL tras reiniciar](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#6-probar-la-web-y-la-persistencia).
- La [VM que aloja SmartWallet y MySQL](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo) tiene un primer respaldo correcto y copias programadas para los domingos. Pablo lo confirmó el 04/12/2026.

## Pendientes

- [Verificar la primera copia automática y comprobar los datos al restaurar la VM](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo).
- Probar la [guía de actualización en Proxmox](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/ACTUALIZAR-SMARTWALLET.md) con la siguiente entrega.

### Versión 1.3.0

- **Transferencias entre proyectos (prioridad 1).** Presentar esta función en primer lugar al listar mejoras pendientes. Permitir registrar una transferencia puntual o recurrente entre dos proyectos con acceso autorizado. Vincular la salida y la entrada, actualizar ambos saldos y permitir consultar el total transferido por periodo. La operación tiene efecto cero en ingresos, gastos y consumo presupuestario de ambos proyectos.
- **Calculadora de patrimonio por proyecto.** Sumar los saldos de cuentas corrientes, efectivo y ahorro, añadir el importe registrado de las inversiones y restar la deuda de tarjetas y el capital pendiente de los créditos. Cada saldo se cuenta una sola vez. La parte ya amortizada se refleja en la menor deuda pendiente.
- **Gestión de créditos.** Dar de alta un crédito, consultar cuánto capital queda por pagar y calcular los intereses según el tipo pactado. Registrar cuotas y amortizaciones parciales o totales, distinguiendo los intereses del capital amortizado. Solo este último reduce la deuda que utiliza la calculadora de patrimonio.
- **Ocultar las cuentas archivadas por defecto.** Al entrar en `Cuentas`, mostrar solo las activas. Si hay cuentas archivadas, ofrecer el botón `Mostrar cuentas archivadas` para desplegarlas y `Ocultar cuentas archivadas` para volver a plegarlas. Los propietarios podrán pulsar `Reactivar` para devolver una cuenta al listado principal con todo su historial.

## Para una versión futura

- `2.0.0` está planificada para el despliegue seguro, con HTTPS, gestión de secretos, copias, monitorización y doble factor antes del acceso por Internet.
- Entre las candidatas sin versión asignada figuran importar CSV, avisar de vencimientos, dividir gastos, gestionar inversiones, sincronizar con el banco y reconocer recibos. La lista completa se conserva en [Mejoras y futuras versiones](FUTURAS_VERSIONES.md).

[Registro de entregas](CHANGELOG.md) · [Aceptación de 1.2.0](ACEPTACION_1_2.md)
