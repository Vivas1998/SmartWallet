# Funciones · SmartWallet

## Integradas

- Desde `1.0.0` cada proyecto financiero dispone de miembros, cuentas, ingresos, gastos, transferencias, devoluciones, categorías y etiquetas. Incluye presupuestos, cierre mensual, objetivos de ahorro, recurrencias, informes, exportación CSV, papelera y auditoría.
- `1.1.0` añadió el calendario financiero, las planificaciones puntuales y la comparación entre importes reales y previstos. `1.1.1` incorporó el archivo DDL para reconstruir el esquema.
- `1.2.0` añadió los temas claro, oscuro y automático, el presupuesto restante en la tarjeta de proyecto, los límites por subcategoría y los campos personalizados.
- [1.2.1](CHANGELOG.md#121--2026-12-04) incorpora el icono con la S en las pestañas, favoritos, accesos directos y cabeceras, incluidos el inicio de sesión y el registro.
- [1.2.2](CHANGELOG.md#122--2026-12-04) oculta las cuentas archivadas en el panel y permite mostrarlas u ocultarlas desde `Cuentas`. Los propietarios pueden reactivarlas con su historial.
- El 04/12/2026 Pablo confirmó que `1.2.0` funciona en la VM 100 del MSI. Se comprobó el [acceso desde el sobremesa y el móvil y la persistencia en MySQL tras reiniciar](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#6-probar-la-web-y-la-persistencia).
- La [VM que aloja SmartWallet y MySQL](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo) cuenta con una copia manual y respaldos programados para los domingos. Pablo confirmó que la primera copia automática se completó correctamente el 06/12/2026.
- El [bloque de créditos de 1.3.0](CREDITOS_1_3.md) incluye cuotas manuales y automáticas, vinculación de gastos, calendario, presupuesto, liquidaciones y simulaciones. Se comprobó en Docker local y se subió a GitHub como [avance de desarrollo](https://github.com/Vivas1998/SmartWallet/commit/0299ede726fe9d02e1cc5493f8a174e651146e80).
- [1.3.1](PATRIMONIO_1_3_1.md) añade la calculadora de patrimonio por proyecto, comprobada en desarrollo local. El resumen enlaza al desglose de cuentas, inversiones, tarjetas y capital pendiente. Las cuentas archivadas con saldo pueden incluirse en la consulta.
- [1.3.2](TRANSFERENCIAS_ENTRE_PROYECTOS.md) incorpora transferencias entre proyectos, comprobadas en desarrollo local. Incluyen operaciones puntuales y recurrentes, consulta por periodo, calendario, auditoría y corrección conjunta de ambos apuntes. Mantienen separados los presupuestos.
- [1.3.3](ROLES_Y_PERMISOS.md) incorpora Propietario, Administrador, Miembro y Lector. Se comprobaron la conversión de propietarios secundarios, los permisos por proyecto, los cambios con sesión abierta y la salida voluntaria.
- [1.3.4](CHANGELOG.md#134--2026-12-07) protege credenciales de instalaciones nuevas y reduce datos en los registros.
- [1.3.5](CHANGELOG.md#135--2026-12-07) corrige los enlaces de recuperación, la revocación del acceso persistente y la conservación de contraseñas en formularios.
- [1.3.6](CHANGELOG.md#136--2026-12-07) actualiza dependencias y limita los archivos accesibles por Vite.
- [1.3.7](CHANGELOG.md#137--2026-12-07) reduce el historial al vencer la papelera y protege las exportaciones, confirmaciones y tareas con atrasos.
- [1.3.8](CHANGELOG.md#138--2026-12-07) separa la red y las dependencias de pruebas y reduce privilegios de los procesos locales.
- [1.4.0](CHANGELOG.md#140--2026-12-08) incorpora el [menú lateral](FUTURAS_VERSIONES.md#menú-del-proyecto) fijo en escritorio y desplegable en móvil, con selector de proyecto, sección activa y grupos plegables.
- Desde `1.4.0`, los propietarios y administradores pueden [ordenar categorías y subcategorías](FUTURAS_VERSIONES.md#orden-de-las-categorías) mediante arrastre o flechas, cancelar y guardar varios cambios sin recargar. El servidor detecta conflictos entre editores.
- [1.4.1](CHANGELOG.md#141--2026-12-14) integra en desarrollo local las [confirmaciones y avisos de SweetAlert2](FUTURAS_VERSIONES.md#alertas-y-confirmaciones-con-sweetalert2). El diálogo identifica la acción, explica sus consecuencias y enfoca **Cancelar**. Los avisos de éxito duran cuatro segundos y omiten importes. Se mantienen los errores y avisos que requieren revisión.

## Pendientes

### Comprobaciones del despliegue

- [Comprobar los datos al restaurar la VM](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo).
- Probar la [guía de actualización en Proxmox](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/ACTUALIZAR-SMARTWALLET.md) con la siguiente entrega.

### Revisión de seguridad

El 06/12/2026 se revisó el código de `1.3.3` y su configuración de desarrollo.
Pasaron 158 pruebas con 1.610 aserciones en MySQL de pruebas. Las comprobaciones
adicionales identificaron correcciones pendientes. El informe detallado se
conserva fuera del repositorio público.

El 07/12/2026 se comprobó 1.3.8 con 169 pruebas y 1.688 aserciones.
También se verificaron una instalación limpia desde el DDL, el acceso con
dos sesiones HTTP independientes y la recuperación mediante Mailpit en un
puerto distinto del habitual. Consulta la [guía de actualización](SEGURIDAD_LOCAL.md).

- Validar en la VM la actualización, el dominio de recuperación, las claves y permisos efectivos de MySQL, el acceso desde la red y la restauración aislada. La [guía local](SEGURIDAD_LOCAL.md) describe las diferencias de entorno.
- Revisar las cuentas de demostración y registros previos. Evaluar la vista previa del historial ya purgado antes de aplicar su reducción irreversible.
- Comprobar las exportaciones en Excel y LibreOffice y la revocación en navegadores reales. Mantener las auditorías periódicas de dependencias.
- Validar los cambios antes de ampliar el acceso. Mantener separadas las
  mejoras de despliegue previstas para 2.0.0.

## Para una versión futura

- **[Gestor de inversiones](FUTURAS_VERSIONES.md#gestor-de-inversiones).** Incorporar el seguimiento de la cartera por proyecto, su valoración y sus rendimientos. Quedan por decidir el alcance y la versión.
- Verificar el correo al registrarse y al cambiarlo. Por ahora se permite el registro abierto. HTTPS se abordará con el despliegue seguro.
- `2.0.0` está planificada para el despliegue seguro, con HTTPS, gestión de secretos, copias, monitorización y doble factor antes del acceso por Internet.
- Entre las demás candidatas figuran importar CSV, avisar de vencimientos, dividir gastos, gestionar adelantos y reembolsos, sincronizar con el banco y reconocer recibos. La lista completa se conserva en [Mejoras y futuras versiones](FUTURAS_VERSIONES.md#mejoras-candidatas-sin-versión-asignada).

[Registro de entregas](CHANGELOG.md) · [Aceptación de 1.2.0](ACEPTACION_1_2.md)
