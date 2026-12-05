# Funciones · SmartWallet

## Integradas

- Desde `1.0.0` cada proyecto financiero dispone de miembros, cuentas, ingresos, gastos, transferencias, devoluciones, categorías y etiquetas. Incluye presupuestos, cierre mensual, objetivos de ahorro, recurrencias, informes, exportación CSV, papelera y auditoría.
- `1.1.0` añadió el calendario financiero, las planificaciones puntuales y la comparación entre importes reales y previstos. `1.1.1` incorporó el archivo DDL para reconstruir el esquema.
- `1.2.0` añadió los temas claro, oscuro y automático, el presupuesto restante en la tarjeta de proyecto, los límites por subcategoría y los campos personalizados.
- [1.2.1](CHANGELOG.md#121--2026-12-04) incorpora el icono con la S en las pestañas, favoritos, accesos directos y cabeceras, incluidos el inicio de sesión y el registro.
- [1.2.2](CHANGELOG.md#122--2026-12-04) oculta las cuentas archivadas en el panel y permite mostrarlas u ocultarlas desde `Cuentas`. Los propietarios pueden reactivarlas con su historial.
- El 04/12/2026 Pablo confirmó que `1.2.0` funciona en la VM 100 del MSI. Se comprobó el [acceso desde el sobremesa y el móvil y la persistencia en MySQL tras reiniciar](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#6-probar-la-web-y-la-persistencia).
- La [VM que aloja SmartWallet y MySQL](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo) tiene un primer respaldo correcto y copias programadas para los domingos. Pablo lo confirmó el 04/12/2026.
- El [bloque de créditos de 1.3.0](CREDITOS_1_3.md) incluye cuotas manuales y automáticas, vinculación de gastos, calendario, presupuesto, liquidaciones y simulaciones. Se comprobó en Docker local y se subió a GitHub como [avance de desarrollo](https://github.com/Vivas1998/SmartWallet/commit/0299ede726fe9d02e1cc5493f8a174e651146e80).
- [1.3.1](PATRIMONIO_1_3_1.md) añade la calculadora de patrimonio por proyecto, comprobada en desarrollo local. El resumen enlaza al desglose de cuentas, inversiones, tarjetas y capital pendiente. Las cuentas archivadas con saldo pueden incluirse en la consulta.
- [1.3.2](TRANSFERENCIAS_ENTRE_PROYECTOS.md) incorpora transferencias entre proyectos, comprobadas en desarrollo local. Incluyen operaciones puntuales y recurrentes, consulta por periodo, calendario, auditoría y corrección conjunta de ambos apuntes. Mantienen separados los presupuestos.
- [1.3.3](ROLES_Y_PERMISOS.md) incorpora Propietario, Administrador, Miembro y Lector. Se comprobaron la conversión de propietarios secundarios, los permisos por proyecto, los cambios con sesión abierta y la salida voluntaria.

## Pendientes

- [Verificar la primera copia automática y comprobar los datos al restaurar la VM](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo).
- Probar la [guía de actualización en Proxmox](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/ACTUALIZAR-SMARTWALLET.md) con la siguiente entrega.

### Revisión de seguridad

Pendiente de realizar tras la incorporación de los cuatro roles.

- Comprobar autenticación, recuperación de contraseña, sesiones y revocación de acceso.
- Probar permisos en el servidor, incluidos enlaces directos, cambios de rol, proyectos archivados e intentos de acceso a otro proyecto.
- Revisar la privacidad de transferencias, automatizaciones, exportaciones CSV, historial, papelera y datos personales.
- Revisar validaciones, protección de formularios, dependencias, secretos, registros y configuración de Docker.
- Documentar hallazgos, prioridad, correcciones y pruebas de regresión. Mantener separadas las tareas de despliegue previstas para 2.0.0.

## Para una versión futura

- **Replantear el menú del proyecto.** Valorar cómo organizar el acceso a Resumen, Cuentas, Movimientos, Presupuestos y las demás secciones en móvil y escritorio. Propuesta pendiente de diseño y sin versión asignada.
- `2.0.0` está planificada para el despliegue seguro, con HTTPS, gestión de secretos, copias, monitorización y doble factor antes del acceso por Internet.
- Entre las candidatas sin versión asignada figuran importar CSV, avisar de vencimientos, dividir gastos, gestionar inversiones, sincronizar con el banco y reconocer recibos. La lista completa se conserva en [Mejoras y futuras versiones](FUTURAS_VERSIONES.md).

[Registro de entregas](CHANGELOG.md) · [Aceptación de 1.2.0](ACEPTACION_1_2.md)
