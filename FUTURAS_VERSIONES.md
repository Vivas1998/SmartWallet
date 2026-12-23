# Mejoras y futuras versiones

Creado el 13 de septiembre de 2026. Plan revisado el 22 de diciembre de 2026.

## Plan de entregas

La versión local es la [1.9.0](CHANGELOG.md#190--2026-12-22).
La [validación local](ACEPTACION_1_9.md) se realizó en un entorno de pruebas
independiente del servidor.
Se trabaja en la serie 1.x, una entrega cada vez. Antes de programar cada
bloque se revisarán su comportamiento y sus pruebas. Las versiones indican
el orden previsto, sin fechas de entrega.

| Versión | Contenido | Situación |
|---|---|---|
| 1.4.1 | [Alertas y confirmaciones con SweetAlert2](#alertas-y-confirmaciones-con-sweetalert2) | Comprobada en desarrollo local |
| 1.5.0 | [Adelantos y compensaciones](REQUISITOS_1_5.md) | [Ocho bloques comprobados en desarrollo local](ACEPTACION_1_5.md) |
| 1.5.1 | [Saldo tras cada movimiento](CHANGELOG.md#151--2026-12-15) | Comprobada en desarrollo local |
| 1.6.0 | [Movimientos avanzados](REQUISITOS_1_6.md). Favoritos, edición masiva, borradores y filtros guardados (2, 4, 5 y 18) | [Siete bloques comprobados en desarrollo local](ACEPTACION_1_6.md) |
| 1.7.0 | [Presupuestos avanzados](REQUISITOS_1_7.md). Fondos para gastos anuales y presupuestos de eventos o viajes (9 y 10) | [Ocho bloques comprobados en desarrollo local](ACEPTACION_1_7.md) |
| 1.7.1 | [Reembolso de varios adelantos con una transferencia entre proyectos](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171) | [Comprobada en Chrome y MySQL de pruebas](TRANSFERENCIAS_ENTRE_PROYECTOS.md#revisión-en-chrome) |
| 1.8.0 | [Estadísticas](REQUISITOS_1_8.md). Comparaciones parciales, explicación del gasto, indicadores y diferencias entre saldo y presupuesto (13, 14, 16 y 20) | [Ocho bloques comprobados en desarrollo local](ACEPTACION_1_8.md) |
| 1.9.0 | [Panel personalizable, evolución del patrimonio y simulación de cambios económicos](REQUISITOS_1_9.md) (17, 12 y 11) | [Ocho bloques comprobados en desarrollo local](ACEPTACION_1_9.md) |

Las [13 mejoras seleccionadas](#mejoras-elegidas-para-próximas-versiones)
conservan sus identificadores originales. El [gestor de inversiones](#gestor-de-inversiones)
abrirá la serie 2.x al terminar los bloques anteriores. El [despliegue seguro](#seguridad-y-despliegue)
queda aplazado hasta nuevo aviso.

## Versión 1.1 publicada

### Calendario financiero selectivo

- Mostrar automáticamente recurrencias y planificaciones con vencimiento.
- Mostrar otros movimientos solo cuando tengan activada la opción
  `Mostrar en el calendario`.
- Mantener los eventos realizados en su fecha prevista y mostrar por separado la
  fecha efectiva y si fueron anticipados, puntuales o tardíos.
- Separar importes reales y previstos sin contabilizar anticipadamente las
  planificaciones.
- Utilizar cuadrícula mensual en escritorio y agenda cronológica en móvil.
- Conservar avisos exclusivamente visuales; las notificaciones externas siguen
  aplazadas.

El alcance y los criterios completos están en
[Requisitos de SmartWallet 1.1](REQUISITOS_1_1.md).

Esta mejora se publicó como `1.1.0` el 23 de septiembre de 2026. Se mantiene en
este documento como historial; ya no forma parte de las funciones pendientes.

## Versión 1.2.0 publicada — Interfaz y presupuestos

- Tema oscuro completo.
- Mostrar el presupuesto restante del mes actual de cada proyecto en
  `Mis proyectos` mediante la tarjeta equilibrada aprobada, sin sumar ni mezclar
  los importes.
- Presupuestos y límites específicos para subcategorías.
- Campos personalizados configurables por proyecto.

Estos cuatro elementos se publicaron como `1.2.0` el 24 de septiembre de 2026
tras superar la validación funcional, visual y de accesibilidad definida en
[REQUISITOS_1_2.md](REQUISITOS_1_2.md). Se mantienen aquí como historial y ya no
forman parte de las funciones pendientes.

## Ajustes de la versión 1.2

- [1.2.1](CHANGELOG.md#121--2026-12-04) incorpora el icono de SmartWallet para
  pestañas, favoritos y accesos directos en toda la aplicación.
- [1.2.2](CHANGELOG.md#122--2026-12-04) oculta las cuentas archivadas por
  defecto. En `Cuentas` se pueden desplegar y los propietarios pueden reactivarlas.

## Serie 1.3 — Créditos, patrimonio y transferencias

El primer bloque de [créditos, intereses y amortizaciones](CREDITOS_1_3.md)
está implementado y comprobado en desarrollo local. Incluye el simulador
de aportaciones periódicas y la vinculación de recibos anteriores.

La [calculadora de patrimonio por proyecto](PATRIMONIO_1_3_1.md) se ha integrado
en desarrollo como 1.3.1.

Las [transferencias entre proyectos](TRANSFERENCIAS_ENTRE_PROYECTOS.md) ya están
disponibles en la versión local 1.3.2. Admiten operaciones puntuales y recurrentes,
vinculan origen y destino y permiten consultar los totales por periodo.

Como ejemplo, una aportación mensual de 800 € desde la cuenta personal a la
común debe restar 800 € en origen y sumar 800 € en destino. El efecto en
ingresos, gastos y presupuestos debe ser de 0 € en ambos proyectos. Las compras
de la casa consumirán presupuesto familiar cuando se registren.

Los [cuatro roles y permisos](ROLES_Y_PERMISOS.md) se incorporaron en 1.3.3.

## Versión 1.4.0 publicada

El menú y las dos mejoras para ordenar categorías se publicaron en
[1.4.0](CHANGELOG.md#140--2026-12-08). Se conserva el esquema de MySQL.

### Menú del proyecto

El menú lateral permanece fijo desde 1024 px. En pantallas más estrechas se
abre desde la cabecera, que también ofrece acceso directo al selector de
proyecto. La sección **Día a día** reúne Resumen, Movimientos, Calendario,
Presupuesto e Informes. **Finanzas**, **Organización** y **Proyecto** se pueden
plegar. El navegador recuerda la elección por usuario y por tipo de pantalla.
Al entrar en una sección se abre automáticamente el grupo que la contiene.

El nombre del usuario abre el perfil. La flecha contigua permite cambiar la
apariencia y cerrar sesión. Se mantienen los permisos de cada rol, incluida
la restricción de Historial y Papelera para el lector.

Comprobación local del 07/12/2026 con datos ficticios. Las pruebas de Laravel
cubren la sección activa, los enlaces del lector y el selector en las pantallas
generales. En Edge se comprobó el desplazamiento, el cambio de proyecto, la
navegación con teclado, la apertura y cierre del panel móvil y el cambio de tema.

### Orden de las categorías

En **Organización → Categorías**, los propietarios y administradores de un
proyecto activo pueden arrastrar desde los seis puntos o usar las flechas.
**Plegar subcategorías** acorta la lista para desplazamientos largos. Cada
principal lleva consigo sus subcategorías. Las subcategorías se ordenan dentro
de su principal. Gastos e ingresos se mantienen separados y las archivadas
aparecen al final, fuera de la ordenación.

La barra indica **Cambios sin guardar**. **Cancelar** recupera el último orden
confirmado. **Guardar orden** aplica los cambios al proyecto en una transacción,
sin recargar la página. El navegador avisa al intentar salir con cambios pendientes.
Sin JavaScript, las flechas siguen guardando cada desplazamiento por separado.

Si falla la conexión, la propuesta sigue en pantalla. Si otra persona ha cambiado
la lista, el servidor evita sobrescribirla. **Recargar catálogo** permite consultar
el orden vigente y volver a aplicar los cambios. La propuesta solo se conserva
mientras la página siga abierta.

Comprobación local del 08/12/2026 en Edge con datos ficticios. Se probaron el
arrastre de extremo a extremo, el teclado, la entrada táctil simulada, la cancelación,
el guardado único, la persistencia en los selectores, un fallo de red y la edición
simultánea en dos pestañas. Las [pruebas de Laravel](web/tests/Feature/CategoryManagementTest.php)
cubren permisos, jerarquía, aislamiento y conservación de los datos financieros.

## Versión 1.4.1 en desarrollo local

### Alertas y confirmaciones con SweetAlert2

Las doce decisiones de interfaz se aprobaron el 14 de diciembre de 2026.
Así se confirma el archivado de una categoría con dos subcategorías activas.

> **¿Archivar «Alimentación»?**
>
> No podrás elegir esta categoría ni sus 2 subcategorías activas en
> movimientos nuevos. Los movimientos anteriores conservarán su clasificación.
> Podrás reactivarla más adelante.
>
> **Cancelar** · **Archivar categoría**

El texto se adapta al número de subcategorías activas y al nivel de la
categoría. Los nombres se muestran como texto y los botones identifican la
acción. Los avisos de precaución usan ámbar, las acciones destructivas
usan rojo y la reactivación de proyectos usa azul.

| Situación | Comportamiento integrado |
|---|---|
| Decisión que requiere confirmación | El diálogo centra la atención en la acción y sus consecuencias. El foco inicial está en **Cancelar**. Solo la confirmación explícita envía el formulario. |
| Operación sencilla completada | Tras la respuesta del servidor aparece un aviso verde sin importes durante 4 segundos, arriba a la derecha en escritorio y centrado en móvil. Tiene barra de tiempo, pausa con puntero o foco y cierre manual. |
| Error de validación, posible duplicado o aviso que requiere revisión | Permanece visible junto a los datos afectados con las opciones para corregir, revisar o continuar. |
| Salida con cambios de orden sin guardar | Se conserva la protección del navegador al cerrar o recargar la pestaña. |

El [componente común](web/resources/js/alerts.js) atiende las confirmaciones
de 12 plantillas y las transferencias recurrentes con fechas vencidas.
Los [estilos](web/resources/css/alerts.css) utilizan los colores del tema
activo. La opción de movimiento reducido desactiva las animaciones y oculta
la barra animada. Sin JavaScript se conserva el mensaje de éxito en la página.

#### Comprobaciones en desarrollo

En Docker se comprobaron las migraciones, el formato de PHP, la compilación,
la suite en MySQL de pruebas y el acceso HTTP. Las pruebas de
[categorías](web/tests/Feature/CategoryManagementTest.php),
[transferencias](web/tests/Feature/ProjectTransferTest.php) y
[recuperación de acceso](web/tests/Feature/AuthenticationTest.php) cubren
el contenido de los avisos, permisos y mensajes persistentes.

En Edge con datos ficticios se comprobó la cancelación con botón, Escape
y clic fuera, el retorno del foco, el doble clic, los temas claro y oscuro,
el zoom al 200 %, una pantalla simulada de 360 px y el movimiento reducido.
Se probó el guardado de orden sin recarga y el reintento tras cancelar
la salida con cambios pendientes.

Se verificaron el archivado y la reactivación, la eliminación de un campo
vacío y la papelera de movimientos. En transferencias entre proyectos
se comprobaron las fechas vencidas y las acciones separadas de actualizar
y retirar los dos apuntes, incluso con un importe de edición vacío.

## Versión 1.5.0 comprobada en local — Adelantos y compensaciones

El 13 de diciembre de 2026 se aprobaron las doce funciones de esta mejora.
El [documento de requisitos de la 1.5.0](REQUISITOS_1_5.md) recoge los flujos,
los ejemplos con importes y las pruebas realizadas. El 14 de diciembre se cerraron
las [decisiones sobre permisos, patrimonio, meses anteriores y papelera](REQUISITOS_1_5.md#decisiones-del-14-de-diciembre-de-2026).
El bloque 1 incluye la migración incremental y las reglas internas. El [bloque 2](REQUISITOS_1_5.md#bloque-2-adelantos-y-fichas)
incorpora la consulta de Adelantos y la gestión de personas y entidades.
El [bloque 3](REQUISITOS_1_5.md#bloque-3-adelantos-en-movimientos) incorpora adelantos
totales y parciales al crear o editar un gasto. El [bloque 4](REQUISITOS_1_5.md#bloque-4-reembolsos-e-ingresos-vinculados)
permite registrar reembolsos y vincular ingresos existentes. El [bloque 5](REQUISITOS_1_5.md#bloque-5-aportaciones-y-gasto-propio)
incluye el reparto de aportaciones, el pago de diferencias y el gasto asumido.
El [bloque 6](REQUISITOS_1_5.md#bloque-6-presupuestos-cierres-informes-y-patrimonio)
integra estos datos en presupuestos, cierres, informes y Patrimonio. El [bloque 7](REQUISITOS_1_5.md#bloque-7-historial-y-anulaciones)
incorpora las anulaciones, los filtros y el historial, y completa los permisos, la edición y la papelera.
El [bloque 8](ACEPTACION_1_5.md) cerró las pruebas de aceptación, accesibilidad,
actualización e instalación con el DDL en un entorno temporal.

### Adelantos y reembolsos de terceros

1. Añadir **Finanzas → Adelantos** con los importes pendientes por proyecto.
2. Crear personas y entidades externas sin darles acceso a SmartWallet.
3. Marcar un pago como adelanto total o parcial y separar la parte propia.
4. Registrar reembolsos totales o parciales en la cuenta que recibe el dinero.
5. Vincular un ingreso ya registrado sin duplicar el abono.
6. Compensar una aportación pendiente sin movimiento bancario.
7. Calcular la diferencia y registrar su pago cuando se produzca.
8. Aplicar varios adelantos por antigüedad o selección manual.
9. Configurar el consumo de presupuesto y permitir asumir un resto como gasto propio.
10. Incluir opcionalmente los adelantos pendientes en el patrimonio.
11. Consultar el historial, filtrar y anular compensaciones.
12. Reflejar las operaciones y los pendientes en los informes mensuales y anuales.

Los [casos de uso](REQUISITOS_1_5.md#casos-de-uso-y-resultados-esperados)
incluyen el antivirus de 55 €, la aportación de 100 € con adelantos de 120 €,
80 € o 100 €, y la compensación de cuatro compras en una sola operación.

## Seguimiento de seguridad

La [revisión de seguridad](FUNCIONES.md#revisión-de-seguridad) de 1.3.3
se realizó en desarrollo local. Los ajustes 1.3.4 a 1.3.8 incluyen correcciones y pruebas de regresión. Queda por comprobar el despliegue en la VM.

## Identidad y transporte

- Mantener el registro abierto por ahora. Incorporar la verificación del correo al registrarse y al cambiar de dirección en una versión futura.
- Aplazar HTTPS hasta la revisión del despliegue. Mantener el acceso limitado a redes de confianza mientras se use HTTP.

## Mejoras elegidas para próximas versiones

Selección del 13/12/2026. El [plan de entregas](#plan-de-entregas) distribuye
estas 13 mejoras entre la 1.6.0 y la 1.9.0. Las mejoras 2, 4, 5 y 18 se
comprobaron en la [1.6.0](ACEPTACION_1_6.md) y las mejoras 9 y 10 en la
[1.7.0](ACEPTACION_1_7.md). La [1.8.0](ACEPTACION_1_8.md) incorpora la
mejora 13 de [comparaciones entre periodos](REQUISITOS_1_8.md#bloque-2-comparaciones-entre-periodos).
La mejora 14 reúne el [análisis por categorías](REQUISITOS_1_8.md#bloque-3-análisis-del-gasto)
y las [explicaciones con acceso a operaciones](REQUISITOS_1_8.md#bloque-4-explicaciones-y-detalle-de-importes).
La mejora 16 incorpora los [indicadores financieros y objetivos personales](REQUISITOS_1_8.md#bloque-5-indicadores-financieros).
La mejora 20 explica las [diferencias entre saldo y presupuesto](REQUISITOS_1_8.md#bloque-6-saldo-y-presupuesto).
La mejora 17 ya se ha comprobado en el [resumen personalizable de la 1.9.0](REQUISITOS_1_9.md#bloque-3-tarjetas-del-resumen).
La mejora 12 incluye el [cálculo histórico del patrimonio](REQUISITOS_1_9.md#bloque-4-patrimonio-histórico)
y su [gráfica y desglose por cierre](REQUISITOS_1_9.md#bloque-5-evolución-del-patrimonio).
La mejora 11 incluye el [motor de proyecciones](REQUISITOS_1_9.md#bloque-6-motor-del-simulador)
y la [gestión y comparación de escenarios](REQUISITOS_1_9.md#bloque-7-simulador-de-escenarios).

| N.º | Mejora | Comportamiento previsto |
|---:|---|---|
| 2 | Movimientos favoritos | Guardar movimientos frecuentes sin periodicidad fija. Precargar cuenta, concepto, categoría, subcategoría y demás campos para revisar el importe y confirmar. |
| 4 | Edición masiva de movimientos | Seleccionar varios registros y cambiar en conjunto la clasificación, etiquetas, cuenta, pagador o campos personalizados. Mostrar los cambios antes de aplicarlos. |
| 5 | Borradores de movimientos | Guardar datos incompletos y terminar de registrarlos después. Hasta la confirmación, excluirlos de saldos, presupuestos e informes de operaciones reales. |
| 9 | Fondos para gastos anuales | Reservar cada mes una parte de un gasto periódico. Por ejemplo, reservar 40 € al mes para un seguro de 480 €. Registrar el pago bancario en su fecha real sin duplicar el consumo presupuestario. |
| 10 | Presupuestos para eventos y viajes | Fijar fechas, etiqueta y límites por categoría dentro del proyecto. Comparar lo previsto y lo gastado durante el evento, incluso si abarca varios meses, contando cada pago una sola vez. |
| 11 | Simulador de cambios económicos | Probar cambios de sueldo, gastos, alquiler, compras o aportaciones y comparar su impacto mensual y anual en el ahorro sin alterar los datos reales. |
| 12 | Evolución histórica del patrimonio | Consultar por fecha las cuentas, inversiones, deudas y adelantos incluidos. Mostrar la evolución, los máximos y mínimos y el cambio mensual y anual por proyecto. |
| 13 | Comparación hasta el mismo día del mes | Comparar, por ejemplo, los días 1 a 13 de diciembre con los días 1 a 13 de meses anteriores. Mostrar la diferencia en euros y porcentaje y aclarar los periodos comparados. |
| 14 | Explicación de los cambios en el gasto | Identificar las categorías y operaciones que explican el aumento o descenso. Distinguir cambios en la frecuencia de compra y en el importe medio mediante cálculos locales. |
| 16 | Indicadores financieros personales | Consultar tasas de ahorro e inversión, cuotas respecto a ingresos, peso de gastos fijos, gasto diario y por compra, meses de gastos cubiertos y días sin gasto. Definir objetivos y ver su evolución. |
| 17 | Panel principal personalizable | Permitir que cada usuario elija, oculte y ordene los bloques del resumen de cada proyecto sin modificar el panel del resto de miembros. |
| 18 | Filtros guardados y búsquedas favoritas | Reutilizar combinaciones de filtros y periodos relativos, como los últimos 30 días o el año actual, aplicando los permisos vigentes en cada consulta. |
| 20 | Diferencias entre saldo y presupuesto | [¿Dónde se ha ido mi dinero?](#dónde-se-ha-ido-mi-dinero) permite distinguir los movimientos de dinero del consumo del presupuesto y consultar los apuntes que explican cada importe. |

### Dónde se ha ido mi dinero

La [mejora 20](REQUISITOS_1_8.md#bloque-6-saldo-y-presupuesto) explica cómo
se pasa del saldo inicial al final y qué operaciones han consumido presupuesto.
Cada fila permite abrir los movimientos o ajustes correspondientes del proyecto
y periodo seleccionados.

Ejemplo de un proyecto personal con una aportación a otro proyecto y un
adelanto íntegramente recuperable. La columna bancaria refleja la cuenta
corriente de origen.

| Operación | Variación de la cuenta | Presupuesto consumido |
|---|---:|---:|
| Nómina | +2.000 € | 0 € |
| Gastos personales | −450 € | 450 € |
| Aportación al proyecto común | −800 € | 0 € |
| Aportación a inversiones | −100 € | 0 € |
| Adelanto a otra persona | −55 € | 0 € |
| **Total** | **+595 €** | **450 €** |

De los 1.405 € que salieron de la cuenta, 955 € corresponden a la aportación
común, la inversión y el adelanto. Los 450 € restantes consumen presupuesto.
Si se consultan varias cuentas del mismo proyecto, las transferencias entre
las cuentas seleccionadas se compensan en la variación conjunta.

## Serie 2.x tras la 1.9.0

### Gestor de inversiones

El [gestor de inversiones](INVERSIONES_PROPUESTA.md) sustituirá por completo
al Excel tras migrar y verificar los datos. Se podrá activar de forma
independiente en cada proyecto. La antigua propuesta 2.1.0 pasa a la
2.0.0. Se propone desplazar también un puesto las siguientes cuatro
entregas de interés, conservando el orden para revisarlas por separado.

| Versión prevista | Bloque | Alcance |
|---|---|---|
| 2.0.0 | Cartera y migración del Excel | Activación por proyecto, brókeres, activos, compras, ventas, comisiones, efectivo, coste medio e importación con comprobación del historial. |
| 2.1.0 | Cotizaciones y rentabilidad | Precios automáticos y manuales, valoración, rendimiento, cierres históricos e integración con el patrimonio. |
| 2.2.0 | Rebalanceo y alertas | Pesos objetivo, propuestas de compra y venta, avisos por precio y revisión de la reserva táctica. |
| 2.3.0 | Planificación a largo plazo | Planes alternativos con plazos libres, aportaciones y comparación entre proyecciones y resultados reales. |
| 2.4.0 | Importación general de movimientos | Plantilla CSV, vista previa, detección de duplicados y categorización automática modificable. Es independiente de la migración del Excel de inversiones. |

### Criterios para sustituir el Excel

- Recuperar el historial desde el inicio. Registrar compras y ventas, fecha,
  unidades, precio, comisiones y si la compra fue automática o manual.
- Actualizar automáticamente las cotizaciones y consultar su histórico, el
  precio medio de compra, las posiciones y la evolución de la cartera.
- Definir avisos por activo al alcanzar un objetivo superior o un límite
  inferior de pérdida (*stop loss*). Mostrar el precio y la hora observados.
- Calcular el rebalanceo con propuestas de compra y venta y reglas editables.
  Los avisos y las propuestas quedan separados de las órdenes en el bróker.
- Crear, editar y comparar planes alternativos con plazos elegidos por el
  usuario. El plan a 30 años será una opción entre otras.
- Revisar por separado las funciones que siguen en pruebas en el Excel,
  en particular los cierres diarios y el control de la reserva táctica.

Actualmente, [Patrimonio](PATRIMONIO_1_3_1.md) calcula el capital registrado
en cada cuenta de inversión a partir del saldo inicial, las aportaciones y las
retiradas. El gestor permitirá seguir la cartera de cada proyecto y distinguir
el capital aportado, el valor actual y el rendimiento.

Como ejemplo, si se aportan 1.000 € y la cartera pasa a valer 1.120 € sin otras
operaciones, el gestor mostraría una ganancia de 120 €. Al integrar la valoración
en Patrimonio, esa cartera contaría una sola vez por 1.120 €. La variación de
valor tampoco consumiría presupuesto ni generaría un ingreso en efectivo.

Queda por concretar el método de importación, los activos y brókeres admitidos,
las reglas de valoración, los dividendos y el origen de las cotizaciones.

## Mejoras candidatas sin versión asignada

### Supervisión del planificador

Propuesta del 17/12/2026, sin versión asignada. Queda por decidir si se
implementará en SmartWallet, en una máquina virtual del HomeLab o repartida
entre ambos entornos.

- Mostrar un indicador del estado del planificador.
- Mostrar la fecha y hora de su última ejecución correcta, incluso cuando
  no hubiese operaciones que procesar.
- Advertir cuando hayan transcurrido más de cinco minutos desde la última
  ejecución correcta.
- Avisar si hay movimientos recurrentes vencidos que siguen pendientes de
  procesar, incluso cuando el planificador esté activo.

Al decidir dónde implementarlo, conviene comprobar que las tareas se ejecutan
aunque la web siga accesible y que la alerta pueda emitirse si el planificador
se detiene. Si se usa una VM externa, se propone mostrar allí solo el estado,
la hora y el número de pendientes, sin exponer conceptos, cuentas ni importes.

### Propuestas aplazadas

El 13/12/2026 se decidió conservar estas siete posibilidades fuera de la
selección para próximas versiones.

| N.º | Mejora | Posible uso |
|---:|---|---|
| 1 | Desglosar un gasto en varias categorías | Repartir el importe de un solo pago entre varias categorías, con posibles devoluciones parciales por concepto. |
| 3 | Duplicar movimientos | Abrir una copia editable de un movimiento anterior y confirmarla con nuevos datos. |
| 6 | Pagos combinados | Distribuir una compra entre efectivo, tarjeta y otras cuentas con un solo gasto presupuestario. |
| 7 | Presupuesto diario disponible | Dividir el presupuesto restante entre los días que quedan y ofrecer una segunda cifra descontando los pagos pendientes. |
| 8 | Redistribución de presupuestos entre categorías | Mover parte de un límite a otra categoría sin cambiar el presupuesto global, conservando el historial. |
| 15 | Estadísticas por establecimiento | Registrar el comercio y comparar frecuencia, gasto total e importe medio por establecimiento. |
| 19 | Saldo de una cuenta en una fecha concreta | Queda aplazada la consulta directa por fecha, incluso en días sin movimientos. El saldo después de cada operación ya aparece en [Movimientos desde la 1.5.1](CHANGELOG.md#151--2026-12-15). |

### Bloques por revisar

Estas once ideas quedan fuera del plan de entregas hasta evaluar si son
necesarias. La primera columna identifica la propuesta original y no
reserva números de versión.

| Referencia anterior | Funciones por valorar |
|---|---|
| 2.6.0 | Facturas, vencimientos, suscripciones y notificaciones por correo, navegador o móvil. |
| 2.7.0 | Informes personalizados PDF y Excel y comparaciones avanzadas. |
| 2.8.0 | División de gastos, deudas y liquidaciones entre miembros. |
| 2.9.0 | Permisos personalizados y aprobación de gastos. |
| 2.10.0 | Fotografías de recibos, almacenamiento y reconocimiento OCR. |
| 2.11.0 | Varias monedas, tipos de cambio y conversión de divisas. |
| 2.12.0 | Previsiones financieras a partir del historial. |
| 2.13.0 | Aplicación instalable, funcionamiento sin conexión y sincronización. |
| 2.14.0 | API, webhooks e integraciones externas. |
| 2.15.0 | Conexión, sincronización y conciliación bancaria. |
| 2.16.0 | Clasificación fiscal e informes de apoyo. |

## Seguridad y despliegue

Bloque aplazado hasta nuevo aviso, sin versión asignada. Se mantienen
las comprobaciones de las instalaciones actuales y la corrección de fallos
de seguridad en las versiones que corresponda.

- Completar el despliegue seguro de SmartWallet en el homelab a partir de la
  instalación de pruebas.
- Incorporación obligatoria de HTTPS, gestión de secretos, copias cifradas,
  restauración probada, monitorización y endurecimiento del servidor y del acceso
  remoto.
- Incorporación de doble factor antes de exponer datos financieros a través de
  Internet.
- La opción preferida será un código TOTP generado por una aplicación
  autenticadora o una alternativa resistente al phishing. Como opción secundaria
  podrá integrarse un proveedor externo para enviar códigos SMS, con teléfono
  verificado, límites de reintentos, códigos de un solo uso, caducidad breve y un
  método alternativo de recuperación.

## Normas de esta lista

- El plan indica el orden de trabajo. Antes de implementar una mejora se
  revisan sus requisitos y criterios de aceptación.
- La prioridad se decidirá con la experiencia de uso de la versión estable.
- Las mejoras no deben romper el aislamiento entre proyectos ni la exactitud del
  historial financiero.

## Historial

| Fecha | Cambio | Motivo |
|---|---|---|
| 13-09-2026 | Creación de la lista, reserva del calendario de pagos para 1.1 y registro del modo oscuro y demás funciones aplazadas. | Conservar las ideas sin ampliar silenciosamente el alcance de 1.0. |
| 13-09-2026 | Añadida la autenticación multifactor futura con TOTP preferido y SMS opcional mediante proveedor externo. | Preparar la verificación de inicios de sesión sin añadir coste ni dependencias a la versión local. |
| 22-09-2026 | Definido el calendario selectivo de 1.1, sus fuentes, estados, permisos y relación entre vencimiento y fecha efectiva. | Evitar saturar el calendario y separar previsión de contabilidad real. |
| 23-09-2026 | Publicada la versión 1.1.0 con calendario selectivo, planificaciones puntuales y resumen real frente a estimado. | Cerrar el alcance aprobado y comenzar su validación mediante uso real. |
| 23-09-2026 | Reservada la versión 1.2.0 para interfaz y presupuestos, y la versión 2.0.0 para despliegue y seguridad. | Concentrar la siguiente iteración en mejoras locales y separar el salto operativo del homelab. |
| 24-09-2026 | Publicada la versión 1.2.0 con tema oscuro, tarjetas presupuestarias, límites por subcategoría y campos personalizados. | Cerrar el alcance local validado antes de definir el despliegue 2.0.0. |
| 04-12-2026 | Asignada la primera prioridad de 1.3.0 a las transferencias entre proyectos, por delante de patrimonio y créditos. | Registrar aportaciones al fondo común manteniendo el presupuesto de cada proyecto independiente. |
| 04-12-2026 | Se decide empezar 1.3.0 por los créditos y las amortizaciones. | Acordar el tratamiento de la deuda y las cuotas antes de implementar el primer bloque. |
| 04-12-2026 | Completado el bloque de créditos en desarrollo. Se reserva la revisión de roles para el cierre de 1.3.0. | Continuar con transferencias y patrimonio antes de decidir permisos. |
| 04-12-2026 | Se adelanta el patrimonio como 1.3.1, con el número solicitado expresamente para este bloque. | Quedan las transferencias y después la revisión de roles. |
| 07-12-2026 | Se concreta la propuesta del gestor de inversiones y se recoge el caso de los adelantos compensados. | Mantener ambas mejoras pendientes sin asignarles versión. |
| 07-12-2026 | Se planifica la versión 1.4.0 con el rediseño del menú, el arrastre de categorías y el guardado conjunto sin recargas. | Facilitar la navegación y evitar guardar cada cambio de posición por separado. |
| 07-12-2026 | Se integra el menú lateral en desarrollo para 1.4.0. | Mantener accesibles las secciones al desplazarse y aprovechar el ancho del móvil. |
| 08-12-2026 | Se integran el arrastre y el guardado conjunto de categorías para 1.4.0. | Permitir varios cambios sin recargas y evitar sobrescribir el trabajo de otro usuario. |
| 13-12-2026 | Se apuntan las alertas y confirmaciones con SweetAlert2 sin asignarles versión. | Unificar los avisos, empezando por el archivado de categorías. |
| 13-12-2026 | Se concreta la propuesta de adelantos y cobros vinculados. | Distinguir el gasto propio del dinero pendiente de recuperar, incluso entre meses. |
| 13-12-2026 | Se aprueban las [12 funciones de la versión 1.5.0](REQUISITOS_1_5.md). | Planificar los adelantos y las compensaciones de aportaciones para su desarrollo posterior. |
| 13-12-2026 | Se eligen 12 mejoras para próximas versiones, se aplazan 7 y queda una por decidir. | Conservar la selección original sin asignar versiones todavía. |
| 13-12-2026 | Se amplía la propuesta de inversiones con el seguimiento del Excel, el rebalanceo y el plan plurianual. | Conservar el historial y distinguir operaciones confirmadas, simulaciones y funciones en pruebas. |
| 13-12-2026 | Se acepta la mejora 20. Quedan 13 elegidas y 7 aplazadas. | Explicar la diferencia entre las salidas bancarias y el consumo de presupuesto. |
| 13-12-2026 | Se confirma la sustitución del Excel por un módulo opcional por proyecto. | Incorporar cotizaciones automáticas, avisos de salida, rebalanceo con compras y ventas y planes de duración libre. |
| 13-12-2026 | Se organiza la serie 1.x hasta 1.9.0 y comienza la revisión de 1.4.1. La cartera pasa a 2.0.0 y el despliegue seguro queda aplazado. | Trabajar por bloques y revisar la utilidad de las propuestas originales 2.6.0 a 2.16.0 antes de reservar versiones. |
| 14-12-2026 | Se aprueban las 12 decisiones de la 1.4.1 y se comprueba SweetAlert2 en desarrollo local. | Unificar confirmaciones y avisos conservando visibles los mensajes que requieren atención. |
| 14-12-2026 | Se comprueba el [bloque 1 de la 1.5.0](REQUISITOS_1_5.md#bloque-1-comprobado-en-mysql-aislado). | Probar el cambio de esquema con datos ficticios y conservar las bases existentes. |
| 14-12-2026 | Se comprueba el [bloque 2 de la 1.5.0](REQUISITOS_1_5.md#bloque-2-adelantos-y-fichas). | Consultar saldos por persona o entidad y conservar las fichas archivadas. |
| 14-12-2026 | Se comprueba el [bloque 3 de la 1.5.0](REQUISITOS_1_5.md#bloque-3-adelantos-en-movimientos). | Separar la parte propia de un pago y el adelanto, también al corregir meses anteriores. |
| 14-12-2026 | Se comprueban los [cobros](REQUISITOS_1_5.md#bloque-4-reembolsos-e-ingresos-vinculados) y las [aportaciones](REQUISITOS_1_5.md#bloque-5-aportaciones-y-gasto-propio) de la 1.5.0. | Recuperar dinero, compensar cuotas y asumir parte de un gasto. |
| 14-12-2026 | Se comprueba el [bloque 6 de la 1.5.0](REQUISITOS_1_5.md#bloque-6-presupuestos-cierres-informes-y-patrimonio). | Separar el gasto personal, los pagos reales y el pendiente de recuperar en cada periodo. |
| 15-12-2026 | Se comprueba el [bloque 7 de la 1.5.0](REQUISITOS_1_5.md#bloque-7-historial-y-anulaciones). | Revisar el efecto de cada corrección, conservar los pagos independientes y consultar el historial. |
| 15-12-2026 | Se completa la [aceptación local de la 1.5.0](ACEPTACION_1_5.md). | Verificar los casos de uso, la accesibilidad y la equivalencia del DDL con la instalación limpia y la actualización desde 1.4.1. |
| 15-12-2026 | La [1.5.1](CHANGELOG.md#151--2026-12-15) incorpora parte de la mejora 19. | Consultar el saldo tras cada movimiento. La consulta directa por fecha sigue sin versión asignada. |
| 16-12-2026 | Se confirman las doce decisiones y se comprueba el [bloque 1 de la 1.6.0](REQUISITOS_1_6.md#bloque-1-comprobado-en-mysql-aislado). | Guardar datos privados por persona y proyecto sin alterar los movimientos registrados. |
| 16-12-2026 | Se comprueba el [bloque 2 de la 1.6.0](REQUISITOS_1_6.md#bloque-2-favoritos). | Reutilizar compras e ingresos desde Favoritos y anticipar el saldo de la cuenta antes de confirmar. |
| 16-12-2026 | Se comprueba el [bloque 3 de la 1.6.0](REQUISITOS_1_6.md#bloque-3-borradores). | Retomar un gasto o ingreso incompleto en otra sesión y evitar que dos confirmaciones registren dos operaciones. |
| 16-12-2026 | Se comprueba el [bloque 4 de la 1.6.0](REQUISITOS_1_6.md#bloque-4-filtros-guardados). | Repetir búsquedas privadas y mantener las mismas fechas al paginar y exportar. |
| 16-12-2026 | Se comprueba el [bloque 5 de la 1.6.0](REQUISITOS_1_6.md#bloque-5-selección-y-revisión-de-lotes). | Seleccionar filas de la página y comparar valores, cuentas y presupuestos antes de aplicar cambios. |
| 16-12-2026 | Se comprueba el [bloque 6 de la 1.6.0](REQUISITOS_1_6.md#bloque-6-confirmación-y-auditoría). | Confirmar los cambios una sola vez, detectar revisiones desactualizadas y consultar el lote en Auditoría. |
| 16-12-2026 | Se completa la [aceptación de la 1.6.0](ACEPTACION_1_6.md) en desarrollo local. | Movimientos avanzados comprobados con 100.000 movimientos, instalación limpia y actualización desde 1.5.1. |
| 17-12-2026 | Se aprueban las [14 decisiones de la 1.7.0](REQUISITOS_1_7.md#decisiones-confirmadas) y se comprueba el [bloque 1](REQUISITOS_1_7.md#bloque-1-comprobado-en-mysql-temporal). | Esquema, permisos, reservas y cálculo de fondos y eventos en MySQL temporal. |
| 17-12-2026 | Se comprueba el [bloque 2 de la 1.7.0](REQUISITOS_1_7.md#bloque-2-gestión-de-fondos). | Planificar fondos con saldo inicial, objetivo, fechas y previsión de cuotas sin mover el saldo bancario. |
| 17-12-2026 | Se anota la [supervisión del planificador](#supervisión-del-planificador) para una versión futura. | Detectar interrupciones y avisar de recurrencias vencidas. La ubicación queda por decidir. |
| 17-12-2026 | Se comprueba el [bloque 3 de la 1.7.0](REQUISITOS_1_7.md#bloque-3-cuotas-y-renovación-de-fondos). | Reservar las cuotas de cada mes, renovar ciclos y consultar lo recuperado tras una interrupción. |
| 17-12-2026 | Se comprueba el [bloque 4 de la 1.7.0](REQUISITOS_1_7.md#bloque-4-pagos-con-fondos-y-presupuesto-mensual). | Pagar con lo reservado, recuperar el saldo en devoluciones y revisar el consumo de cada mes. |
| 17-12-2026 | Se comprueba el [bloque 5 de la 1.7.0](REQUISITOS_1_7.md#bloque-5-eventos-y-viajes). | Planificar eventos y viajes, fijar límites por categoría y gestionar las fechas y el historial de cada evento. |
| 17-12-2026 | Se comprueba el [bloque 6 de la 1.7.0](REQUISITOS_1_7.md#bloque-6-gastos-vinculados-a-eventos-y-fondos). | Vincular gastos a eventos y fondos, revisar la cobertura y editar una selección sin duplicar el consumo. |
| 17-12-2026 | Se comprueba el [bloque 7 de la 1.7.0](REQUISITOS_1_7.md#bloque-7-integración-de-fondos-y-eventos). | Consultar gasto y consumo en todas las vistas, filtrar y exportar por fondo y evento, reservar sobrante y trasladar saldo entre ciclos. |
| 20-12-2026 | Se completa la [aceptación de la 1.7.0](ACEPTACION_1_7.md) en desarrollo local. | Se han comprobado las mejoras 9 y 10, la actualización, la accesibilidad y el rendimiento. La siguiente entrega prevista es la 1.8.0. |
| 20-12-2026 | Se integra la [1.7.1](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171) en desarrollo local. | Se pueden vincular varias comidas a un solo reembolso y cargar el presupuesto común. La 1.8.0 conserva su alcance de estadísticas. |
| 20-12-2026 | Se aprueban las [14 decisiones de la 1.8.0](REQUISITOS_1_8.md#decisiones-confirmadas). | El bloque 1 incorpora la base de cálculo y las preferencias. El siguiente paso son las comparaciones de periodos. |
| 21-12-2026 | Se integra la mejora 13 en el [bloque 2 de la 1.8.0](REQUISITOS_1_8.md#bloque-2-comparaciones-entre-periodos). | Comparaciones parciales, medias e intervalos personalizados. Sigue el análisis por categorías y compras. |
| 21-12-2026 | Se comprueba el [bloque 3 de la 1.8.0](REQUISITOS_1_8.md#bloque-3-análisis-del-gasto). | El análisis separa el número de compras, el importe medio, las devoluciones y otros cargos por categoría. |
| 21-12-2026 | Se completa la mejora 14 en el [bloque 4 de la 1.8.0](REQUISITOS_1_8.md#bloque-4-explicaciones-y-detalle-de-importes). | Explicaciones locales del cambio y detalle de importes con acceso a las operaciones de origen. |
| 21-12-2026 | Se integra la mejora 16 en el [bloque 5 de la 1.8.0](REQUISITOS_1_8.md#bloque-5-indicadores-financieros). | Diez indicadores, objetivos privados por proyecto, evolución mensual y consulta de los datos de origen. Sigue «¿Dónde se ha ido mi dinero?». |
| 21-12-2026 | Se integra la mejora 20 en el [bloque 6 de la 1.8.0](REQUISITOS_1_8.md#bloque-6-saldo-y-presupuesto). | El informe compara los saldos de las cuentas seleccionadas con el consumo mensual del proyecto y enlaza cada grupo con su origen. |
| 21-12-2026 | Se comprueba el [bloque 7 de la 1.8.0](REQUISITOS_1_8.md#bloque-7-gráficas-y-navegación). | Gráficas con tablas, filtros individuales y navegación por teclado en las seis pestañas de Informes. Queda la validación final. |
| 22-12-2026 | Se documenta la [validación local de la 1.8.0](ACEPTACION_1_8.md). | Se contrastan las seis pestañas, las tres vías de instalación y los 17 recorridos con hasta 100.000 movimientos. |
| 22-12-2026 | Se aprueban las [14 decisiones de la 1.9.0](REQUISITOS_1_9.md#decisiones-confirmadas). | Se comprueban los permisos, las tablas privadas, las fechas de corte y la referencia del simulador. Sigue la personalización del panel. |
| 22-12-2026 | Se comprueba el [bloque 2 de la 1.9.0](REQUISITOS_1_9.md#bloque-2-personalización-del-resumen). | El editor personaliza los cuatro bloques actuales del resumen. El bloque 3 incorporará las ocho tarjetas restantes. |
| 22-12-2026 | Se comprueba el [bloque 3 de la 1.9.0](REQUISITOS_1_9.md#bloque-3-tarjetas-del-resumen). | El resumen incluye doce bloques, selección de indicadores y pagos con acceso al calendario. El bloque 4 reconstruirá el patrimonio histórico. |
| 22-12-2026 | Se comprueba el [bloque 4 de la 1.9.0](REQUISITOS_1_9.md#bloque-4-patrimonio-histórico). | Los cierres diarios, mensuales y anuales reconstruyen el patrimonio desde los movimientos. El bloque 5 incorporará la gráfica y el desglose por fecha. |
| 22-12-2026 | Se completa la mejora 12 en el [bloque 5 de la 1.9.0](REQUISITOS_1_9.md#bloque-5-evolución-del-patrimonio). | Patrimonio permite explorar los cierres, los extremos y los cambios mensuales y anuales. El siguiente bloque calculará las proyecciones del simulador. |
| 22-12-2026 | Se comprueba el [bloque 6 de la 1.9.0](REQUISITOS_1_9.md#bloque-6-motor-del-simulador). | El simulador calcula proyecciones mensuales y anuales, financiación y amortizaciones. El bloque 7 permitirá gestionar y comparar los escenarios desde la web. |
| 22-12-2026 | Se completa la mejora 11 en el [bloque 7 de la 1.9.0](REQUISITOS_1_9.md#bloque-7-simulador-de-escenarios). | Cada persona puede comparar hasta tres alternativas privadas con la referencia sin cambios. Queda la aceptación del conjunto en el bloque 8. |
| 22-12-2026 | Se completa la [aceptación local de la 1.9.0](ACEPTACION_1_9.md). | Se comprueban las 13 mejoras de la serie 1.6.0 a 1.9.0. La primera entrega de la serie 2.x sigue reservada para la cartera de inversiones. |
