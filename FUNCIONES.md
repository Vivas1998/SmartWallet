# Funciones · SmartWallet

## Integradas

- Desde `1.0.0` cada proyecto financiero dispone de miembros, cuentas, ingresos, gastos, transferencias, devoluciones, categorías y etiquetas. Incluye presupuestos, cierre mensual, objetivos de ahorro, recurrencias, informes, exportación CSV, papelera y auditoría.
- `1.1.0` añadió el calendario financiero, las planificaciones puntuales y la comparación entre importes reales y previstos. `1.1.1` incorporó el archivo DDL para reconstruir el esquema.
- `1.2.0` añadió los temas claro, oscuro y automático, el presupuesto restante en la tarjeta de proyecto, los límites por subcategoría y los campos personalizados.
- [1.2.1](CHANGELOG.md#121--2026-12-04) incorpora el icono con la S en las pestañas, favoritos, accesos directos y cabeceras, incluidos el inicio de sesión y el registro.
- [1.2.2](CHANGELOG.md#122--2026-12-04) oculta las cuentas archivadas en el panel y permite mostrarlas u ocultarlas desde `Cuentas`. Los propietarios pueden reactivarlas con su historial.
- El 04/12/2026 Pablo confirmó que `1.2.0` funciona en la VM 100 del MSI. Se comprobó el [acceso desde el sobremesa y el móvil y la persistencia en MySQL tras reiniciar](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#6-probar-la-web-y-la-persistencia).
- El 12/12/2026 Pablo confirmó la instalación de `1.4.0` en la VM 100. Desde Windows se verificó que [la página de acceso volvió a responder HTTP 200](../../PROBLEMAS_Y_SOLUCIONES.md#p-025--smartwallet-rechaza-el-servidor).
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
- [1.5.0 · Adelantos y compensaciones](CHANGELOG.md#150--2026-12-15) permite registrar la parte adelantada de un gasto, corregir meses anteriores y consultar fichas de personas o entidades. Admite reembolsos, vinculación de ingresos, aportaciones con reparto automático o manual, pago de diferencias y gasto asumido.
- La [1.5.0](REQUISITOS_1_5.md) distingue pagos, gasto propio y pendientes en presupuestos, resumen, calendario, cierres e informes. Incluye la preferencia personal de patrimonio, filtros y CSV, historial de operaciones, anulaciones y protección de la edición y la papelera. [Ocho bloques comprobados en desarrollo local](ACEPTACION_1_5.md), incluida la migración desde 1.4.1.
- [1.5.1 · Saldo tras cada movimiento](CHANGELOG.md#151--2026-12-15) muestra el saldo histórico bajo el importe, incluidos los dos saldos de una transferencia interna y la deuda o el importe a favor de una tarjeta. Se comprobaron los filtros, el cambio de página, las correcciones y el [rendimiento del listado](PRUEBAS_RENDIMIENTO.md#saldo-tras-cada-movimiento-en-151).
- [1.6.0 · Movimientos avanzados](ACEPTACION_1_6.md). [Favoritos](REQUISITOS_1_6.md#bloque-2-favoritos), [borradores](REQUISITOS_1_6.md#bloque-3-borradores) y [filtros guardados](REQUISITOS_1_6.md#bloque-4-filtros-guardados) privados por persona y proyecto. La [edición en lote](REQUISITOS_1_6.md#bloque-5-selección-y-revisión-de-lotes) permite revisar y corregir hasta 30 operaciones ordinarias de la misma página, con control de cambios simultáneos, protección ante reintentos y [auditoría por movimiento](REQUISITOS_1_6.md#bloque-6-confirmación-y-auditoría). Se comprobaron la actualización, la instalación limpia y el rendimiento con 100.000 movimientos.
- [1.7.0 · Presupuestos avanzados](ACEPTACION_1_7.md). [Fondos y ciclos](REQUISITOS_1_7.md#bloque-2-gestión-de-fondos), [cuotas y recuperación al arrancar](REQUISITOS_1_7.md#bloque-3-cuotas-y-renovación-de-fondos), [pagos y devoluciones](REQUISITOS_1_7.md#bloque-4-pagos-con-fondos-y-presupuesto-mensual), [eventos y viajes](REQUISITOS_1_7.md#bloque-5-eventos-y-viajes) con límites, etiquetas y [asignación individual y en lote](REQUISITOS_1_7.md#bloque-6-gastos-vinculados-a-eventos-y-fondos). El [cierre y los informes](REQUISITOS_1_7.md#bloque-7-integración-de-fondos-y-eventos) distinguen gasto y consumo. Se puede reservar sobrante para fondos y trasladar saldo entre ciclos. Los ocho bloques se comprobaron en desarrollo local, incluida la actualización desde 1.6.0 y la prueba con 100.000 movimientos.
- [1.7.1 · Reembolsos entre proyectos](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171). Una transferencia nueva o existente compensa uno o varios adelantos. Incluye reparto manual o por antigüedad, imputación opcional al presupuesto de origen, revisión y desvinculación conjunta. [Pruebas con dos comidas](web/tests/Feature/TransferReimbursementTest.php) y [revisión en Chrome](TRANSFERENCIAS_ENTRE_PROYECTOS.md#revisión-en-chrome).
- En Proxmox, el 17/12/2026 se comprobó que el planificador de SmartWallet 1.4.0 recuperó una operación pendiente con la fecha original del 16/12. [Registro del servidor](../../infraestructura/2026-servidor-pruebas/FUNCIONES.md#integradas).
- [1.8.0 · Bloque 1](REQUISITOS_1_8.md#bloque-1-comprobado-en-mysql-temporal). Consultas internas hasta un día concreto, fórmulas de diez indicadores y preferencias privadas por persona y proyecto. Probado en MySQL temporal, sin cambios visibles en la web.
- [1.8.0 · Bloque 2](REQUISITOS_1_8.md#bloque-2-comparaciones-entre-periodos). Informes permite comparar hasta el mismo día, con el año anterior, con las medias de 3 o 6 meses y con intervalos elegidos. Conserva los meses y años completos. [Pruebas del comparador](web/tests/Feature/PeriodComparisonTest.php) y revisión en navegador con datos ficticios.
- [1.8.0 · Bloque 3](REQUISITOS_1_8.md#bloque-3-análisis-del-gasto). En Informes, «Análisis del gasto» compara el gasto neto, la frecuencia y el importe medio por categoría y subcategoría. Separa el efecto de comprar más veces, el cambio del importe medio, las devoluciones y otros cargos. [Pruebas del análisis](web/tests/Feature/SpendingAnalysisTest.php) y revisión en navegador con datos ficticios.
- [1.8.0 · Bloque 4](REQUISITOS_1_8.md#bloque-4-explicaciones-y-detalle-de-importes). «Análisis del gasto» explica el cambio de la categoría que más varió. Las cifras de «Comparar» y «Análisis del gasto» permiten consultar pagos, devoluciones, imputaciones, límites y ajustes de fondos con sus fuentes. [Pruebas del detalle](web/tests/Feature/ReportDetailTest.php) y revisión en navegador con datos ficticios.
- [1.8.0 · Bloque 5](REQUISITOS_1_8.md#bloque-5-indicadores-financieros). «Informes → Indicadores» muestra diez indicadores mensuales con su cálculo y evolución. Cada persona puede fijar objetivos y elegir gastos fijos y cuentas líquidas por proyecto. [Pruebas de indicadores](web/tests/Feature/IndicatorDashboardTest.php) y revisión en navegador con datos ficticios.
- [1.8.0 · Bloque 6](REQUISITOS_1_8.md#bloque-6-saldo-y-presupuesto). «Informes → Saldo y presupuesto» explica la variación de una o varias cuentas y el consumo mensual del proyecto. Permite consultar los movimientos, las imputaciones y los ajustes de fondos que justifican las diferencias. [Pruebas de conciliación](web/tests/Feature/MoneyFlowTest.php) y revisión en navegador con datos ficticios.
- [1.8.0 · Bloque 7](REQUISITOS_1_8.md#bloque-7-gráficas-y-navegación). Las seis pestañas de Informes incluyen gráficas con sus cifras en tablas. Anual e Indicadores permiten explorar cada mes con teclado o controles táctiles. Los filtros se pueden quitar por separado. [Pruebas de visualización](web/tests/Feature/ReportVisualTest.php) y revisión en navegador con ambos temas.
- [1.8.0 · Bloque 8](ACEPTACION_1_8.md). Se comprobaron los importes de los seis informes, la actualización desde 1.7.1, la instalación por DDL y por migraciones y la [accesibilidad de las vistas con zoom al 200 %](ACEPTACION_1_8.md#interfaz-y-accesibilidad). El [banco de rendimiento](PRUEBAS_RENDIMIENTO.md#estadísticas-en-180) incluye los cuatro recorridos nuevos y superó los 17 objetivos con 100.000 movimientos.
- [1.9.0 · Bloque 1](REQUISITOS_1_9.md#comprobaciones-del-bloque-1). Se comprobaron en MySQL temporal la distribución privada del panel, el almacenamiento de escenarios de los cuatro roles, los cortes del patrimonio y el cálculo de la referencia mensual.
- [1.9.0 · Bloque 2](REQUISITOS_1_9.md#bloque-2-personalización-del-resumen). Cada persona puede ordenar, ocultar y ajustar el ancho de los bloques del resumen de cada proyecto. Incluye vista previa, guardado conjunto, cancelación y restablecimiento. Comprobado en navegador y MySQL temporal.
- [1.9.0 · Bloque 3](REQUISITOS_1_9.md#bloque-3-tarjetas-del-resumen). El resumen ofrece doce bloques. Añadidas las tarjetas de presupuesto, próximos pagos, categorías, indicadores, créditos, ahorro, adelantos y fondos. Se comprobó la selección privada de indicadores, los importes, el teclado y el editor a 360 px en ambos temas.
- [1.9.0 · Bloque 4](REQUISITOS_1_9.md#bloque-4-patrimonio-histórico). Se reconstruyen activos, deudas y adelantos al cierre de cada día, mes o año. Se identifican los periodos sin datos o con créditos incompletos. [Comprobado en MySQL temporal con 100.000 movimientos ficticios](REQUISITOS_1_9.md#comprobaciones-del-bloque-4).
- [1.9.0 · Bloque 5](REQUISITOS_1_9.md#bloque-5-evolución-del-patrimonio). En **Patrimonio → Evolución** se consultan la gráfica, los extremos y el detalle de cada cierre con las variaciones del mes y del año. Comprobado en escritorio, a 360 px y con [pruebas en MySQL temporal](web/tests/Feature/NetWorthEvolutionTest.php).
- [1.9.0 · Bloque 6](REQUISITOS_1_9.md#bloque-6-motor-del-simulador). El motor proyecta de 1 a 120 meses y resume cada año natural. Incluye cambios de ingresos, gastos, ahorro, inversión, financiación y amortizaciones, con avisos de saldo negativo. [Comprobado en MySQL temporal](REQUISITOS_1_9.md#comprobaciones-del-bloque-6).
- [1.9.0 · Bloque 7](REQUISITOS_1_9.md#bloque-7-simulador-de-escenarios). En **Finanzas → Simulador** cada persona puede previsualizar, guardar, editar, duplicar y eliminar sus escenarios. Permite comparar hasta tres con su referencia sin cambios, explorar el gráfico y consultar el detalle mensual y anual. [Comprobado en navegador y MySQL temporal](REQUISITOS_1_9.md#comprobaciones-del-bloque-7).
- [1.9.0 · Bloque 8](ACEPTACION_1_9.md). Se comprobó la actualización desde 1.8.0 sin pérdida de datos de prueba, el DDL de 52 tablas, el uso del teclado y los 20 objetivos de rendimiento con 100.000 movimientos. La [prueba de aceptación](web/tests/Feature/PlanningAcceptanceTest.php) contrasta los importes de Resumen, Patrimonio y Simulador al corregir un gasto.

## Pendientes

### Comprobaciones de accesibilidad en otros entornos

- [1.9.0 · Interfaz y accesibilidad](ACEPTACION_1_9.md#interfaz-y-accesibilidad). Comprobar el zoom nativo al 200 %, el contraste de los elementos que requieren revisión manual, el uso de lector de pantalla y el comportamiento en un móvil físico. La prueba automatizada cubrió 56 combinaciones de tamaño y tema.

### Comprobaciones del despliegue

- [Comprobar los datos al restaurar la VM](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/01-SMARTWALLET.md#7-guardar-un-respaldo).
- Registrar las [comprobaciones de datos y acceso móvil tras actualizar a 1.4.0](../../infraestructura/2026-servidor-pruebas/tutoriales/proxmox/ACTUALIZAR-SMARTWALLET.md#6-comprobar-la-actualización) en Proxmox.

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
- Validar los cambios antes de ampliar el acceso. Las mejoras de despliegue
  quedan aplazadas hasta nuevo aviso.

## Para una versión futura

### Serie 2.x

- **2.0.0 · [Gestor de inversiones](INVERSIONES_PROPUESTA.md).** Tras la 1.9.0 comenzará el módulo opcional por proyecto con la cartera, compras, ventas, efectivo, coste medio y migración del historial del Excel.
- **[Continuación propuesta](FUTURAS_VERSIONES.md#gestor-de-inversiones).** Cotizaciones y rentabilidad (2.1.0), rebalanceo y alertas de salida (2.2.0) y planes alternativos de duración libre (2.3.0). Completar la sustitución del Excel tras comprobar el ciclo completo.
- **2.4.0 propuesta · Importación general.** Plantilla CSV, vista previa, detección de duplicados y categorización automática modificable.

### Sin versión asignada

- [Supervisión del planificador](FUTURAS_VERSIONES.md#supervisión-del-planificador). Indicador de estado, fecha y hora de la última ejecución correcta, advertencia tras más de cinco minutos sin éxito y aviso de recurrencias vencidas pendientes. Ubicación por decidir entre SmartWallet y una VM del HomeLab.

- **Saldo por fecha.** Queda aplazada la consulta del saldo de una cuenta en una fecha concreta. La [mejora 19](FUTURAS_VERSIONES.md#propuestas-aplazadas) ya incluye el saldo por movimiento en la 1.5.1.
- [Seguridad y despliegue](FUTURAS_VERSIONES.md#seguridad-y-despliegue) aplazados hasta nuevo aviso. Se conservan la verificación del correo al registrarse y cambiarlo, HTTPS, gestión de secretos, copias cifradas, restauración, monitorización y doble factor antes de abrir el acceso por Internet.
- Los [11 bloques de la propuesta original 2.6.0 a 2.16.0](FUTURAS_VERSIONES.md#bloques-por-revisar) quedan pendientes de valorar. Se mantienen aparte las [7 ideas aplazadas](FUTURAS_VERSIONES.md#propuestas-aplazadas).

[Registro de entregas](CHANGELOG.md) · [Aceptación de 1.2.0](ACEPTACION_1_2.md)
