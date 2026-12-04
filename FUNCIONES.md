# Funciones · SmartWallet

## Integradas

- Desde `1.0.0` cada proyecto financiero dispone de miembros, cuentas, ingresos, gastos, transferencias, devoluciones, categorías y etiquetas. Incluye presupuestos, cierre mensual, objetivos de ahorro, recurrencias, informes, exportación CSV, papelera y auditoría.
- `1.1.0` añadió el calendario financiero, las planificaciones puntuales y la comparación entre importes reales y previstos. `1.1.1` incorporó el archivo DDL para reconstruir el esquema.
- `1.2.0` añadió los temas claro, oscuro y automático, el presupuesto restante en la tarjeta de proyecto, los límites por subcategoría y los campos personalizados.
- [1.2.1](CHANGELOG.md#121--2026-12-04) incorpora el icono con la S en las pestañas, favoritos, accesos directos y cabeceras, incluidos el inicio de sesión y el registro.
- [1.2.2](CHANGELOG.md#122--2026-12-04) oculta las cuentas archivadas en el panel y permite mostrarlas u ocultarlas desde `Cuentas`. Los propietarios pueden reactivarlas con su historial.
- El 04/12/2026 Pablo confirmó que `1.2.0` funciona en la VM 100 del MSI. Se comprobó el [acceso desde el sobremesa y el móvil y la persistencia en MySQL tras reiniciar](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#6-probar-la-web-y-la-persistencia).
- La [VM que aloja SmartWallet y MySQL](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo) tiene un primer respaldo correcto y copias programadas para los domingos. Pablo lo confirmó el 04/12/2026.
- En desarrollo para `1.3.0`, [créditos y amortizaciones](CREDITOS_1_3.md) comprobados en Docker local. Incluye cuotas manuales y automáticas, vinculación de gastos, integración con el calendario y el presupuesto, liquidaciones y simulación de aportaciones únicas y periódicas. La entrega estable y el despliegue en la VM siguen pendientes.

## Pendientes

- [Verificar la primera copia automática y comprobar los datos al restaurar la VM](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo).
- Probar la [guía de actualización en Proxmox](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/ACTUALIZAR-SMARTWALLET.md) con la siguiente entrega.

### Versión 1.3.0

- **Transferencias entre proyectos.** Permitir registrar una transferencia puntual o recurrente entre dos proyectos con acceso autorizado. Vincular la salida y la entrada, actualizar ambos saldos y permitir consultar el total transferido por periodo. La operación tiene efecto cero en ingresos, gastos y consumo presupuestario de ambos proyectos.
- **Calculadora de patrimonio por proyecto.** Sumar los saldos de cuentas corrientes, efectivo y ahorro, añadir el importe registrado de las inversiones y restar la deuda de tarjetas y el capital pendiente de los créditos. Cada saldo se cuenta una sola vez. La parte ya amortizada se refleja en la menor deuda pendiente.

### Revisión de roles antes de publicar 1.3.0

Después de créditos, transferencias entre proyectos y patrimonio, revisar los permisos. Se propone un rango con las facultades del propietario que pueda ser expulsado y otro inferior a miembro con acceso de consulta. Quedan por decidir los nombres, quién podrá cambiar cada rol y el alcance de la consulta. Se mantiene la protección del creador.

## Para una versión futura

- `2.0.0` está planificada para el despliegue seguro, con HTTPS, gestión de secretos, copias, monitorización y doble factor antes del acceso por Internet.
- Entre las candidatas sin versión asignada figuran importar CSV, avisar de vencimientos, dividir gastos, gestionar inversiones, sincronizar con el banco y reconocer recibos. La lista completa se conserva en [Mejoras y futuras versiones](FUTURAS_VERSIONES.md).

[Registro de entregas](CHANGELOG.md) · [Aceptación de 1.2.0](ACEPTACION_1_2.md)
