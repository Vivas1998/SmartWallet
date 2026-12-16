# SmartWallet 1.6.0 · Movimientos avanzados

**Doce decisiones confirmadas el 16 de diciembre de 2026.** La versión de partida fue la
[1.5.1](CHANGELOG.md#151--2026-12-15). El [plan de entregas](FUTURAS_VERSIONES.md#plan-de-entregas)
incluye las mejoras 2, 4, 5 y 18. Se han comprobado en desarrollo los bloques
de [datos privados](#bloque-1-comprobado-en-mysql-aislado), [favoritos](#bloque-2-favoritos),
[borradores](#bloque-3-borradores), [filtros guardados](#bloque-4-filtros-guardados),
[selección y revisión de lotes](#bloque-5-selección-y-revisión-de-lotes) y
[confirmación y auditoría](#bloque-6-confirmación-y-auditoría). El
[bloque 7 de aceptación](ACEPTACION_1_6.md) cerró la 1.6.0 en desarrollo local.

## Un ejemplo de uso

Pablo compra fruta con frecuencia, aunque cambia el importe y el día.
Guarda **Frutería** como favorito con Efectivo y Alimentación → Frutería.
En la siguiente compra abre el favorito y escribe 8 €. Si parte de 100 €,
el formulario anticipa 92 € y la cuenta sigue en 100 € hasta que confirma.

Si le falta el importe, guarda un borrador y lo retoma desde el móvil.
Cuando lo confirma, el movimiento entra una sola vez en la cuenta, el
presupuesto y los informes. La vista guardada **Alimentación · últimos
30 días** le permite localizarlo en otra ocasión.

Si descubre que dos compras de 8 € y 12 € se pagaron con la cuenta corriente,
puede corregirlas juntas. Con 80 € en Efectivo y 500 € en la cuenta corriente
antes de corregirlas, la revisión muestra lo siguiente.

| Resultado | Antes | Después |
|---|---:|---:|
| Efectivo | 80,00 € | 100,00 € |
| Cuenta corriente | 500,00 € | 480,00 € |
| Consumo del presupuesto por ambas compras | 20,00 € | 20,00 € |

La corrección cambia la cuenta de los dos gastos y recalcula sus saldos
posteriores. No crea una transferencia ni dos nuevos gastos.

## Doce decisiones confirmadas

### Acceso y organización

1. **Mantener una única sección Movimientos.** Junto al alta aparecen
   **Favoritos** y **Borradores** con su contador. **Mis filtros** se integra
   en los filtros existentes. **Seleccionar** muestra las casillas solo durante
   la edición masiva. En móvil los cuatro accesos se distribuyen en dos filas.
   Se mantiene el saldo posterior bajo el importe.
2. **Separar las preferencias por usuario y proyecto.** Un favorito, un borrador
   o una búsqueda guardada pertenece a quien lo creó. Las demás personas del
   proyecto ven el movimiento una vez confirmado. Cada solicitud comprueba
   la pertenencia activa, el rol actual y el proyecto de todas las referencias.

| Acción en un proyecto activo | Propietario | Administrador | Miembro | Lector |
|---|:---:|:---:|:---:|:---:|
| Guardar, modificar y usar sus propios filtros | Sí | Sí | Sí | Sí |
| Gestionar sus favoritos y borradores | Sí | Sí | Sí | No |
| Confirmar un movimiento desde un favorito o borrador | Sí | Sí | Sí | No |
| Modificar en lote movimientos ordinarios de cualquier participante | Sí | Sí | Sí | No |
| Consultar los borradores o preferencias de otra persona | No | No | No | No |

Al perder acceso se bloquean también los enlaces y formularios abiertos.
El proyecto archivado sigue en modo consulta. Se pueden aplicar filtros
propios existentes, sin crear ni modificar preferencias. Guardar una búsqueda
no concede permiso para exportar. Véanse los [roles vigentes](ROLES_Y_PERMISOS.md).

### Favoritos · Mejora 2

3. **Empezar con gastos e ingresos manuales.** Desde una operación ordinaria
   o desde el formulario se puede crear un favorito con nombre. Elegirlo abre
   el formulario editable con la fecha de hoy. Modificar el nuevo gasto no
   cambia la plantilla. Renombrar, editar o eliminar la plantilla deja intactos
   los movimientos registrados. Un favorito nunca genera pagos por sí solo.
4. **Dejar el importe vacío por defecto.** Activar **Recordar importe** para
   gastos de cuantía fija. Guardar tipo, concepto, cuenta, categoría, subcategoría,
   pagador y etiquetas. Permitir elegir qué notas y campos personalizados
   reutilizar para evitar repetir números de factura o garantías. No arrastrar
   fechas anteriores, enlaces a adelantos, calendario, recurrencias ni identificadores
   del pago original. Las referencias que ya no sean válidas requieren revisión.

### Borradores · Mejora 5

5. **Guardado explícito.** Permitir **Guardar borrador** con datos parciales
   de un nuevo gasto o ingreso, incluso sin importe. Conservar la fecha elegida,
   notas, etiquetas, campos personalizados y opciones pendientes. Guardar en el
   servidor para continuar en otro dispositivo. Mostrar concepto, fecha de última
   edición y datos que faltan. Conservar hasta confirmar o descartar expresamente.
   Un borrador no crea una ficha de adelanto, una etiqueta ni un movimiento.
6. **Confirmar una sola vez.** Al retomar, validar permisos y datos actuales
   y aplicar el aviso de duplicados por categoría, subcategoría, fecha e importe.
   **Guardar igualmente** permite una compra repetida intencionada. Confirmar
   desde dos pestañas el mismo borrador debe producir un único movimiento.
   Si hay un error, el borrador se conserva. Mientras esté pendiente se excluye
   de cuentas, presupuestos, patrimonio, cierres, calendario, informes y CSV.

### Filtros guardados · Mejora 18

7. **Guardar los criterios con un nombre.** Admitir tipo, cuenta, categoría,
   miembro, etiqueta, búsqueda por concepto, persona o entidad, estado del
   adelanto y campos personalizados. Ofrecer aplicar, actualizar expresamente,
   guardar con otro nombre, renombrar y eliminar. Cambiar un filtro al consultar
   deja intacta la búsqueda original. No guardar páginas, selecciones, enlaces
   a un único movimiento ni resultados financieros.
8. **Distinguir fechas fijas y relativas.** Ofrecer un mes o intervalo fijo,
   este mes, mes anterior, últimos 30 días y año actual. Recalcular los periodos
   relativos en Europe/Madrid al abrir la búsqueda. El 15/12/2026, los últimos
   30 días abarcan del 16/11 al 15/12, ambos incluidos. Mostrar el rango y
   conservarlo al paginar y exportar esa consulta. Permitir referencias
   archivadas que el listado histórico admita. Si un criterio deja de estar
   disponible, pedir su corrección antes de ampliar los resultados.

### Edición masiva · Mejora 4

9. **Seleccionar hasta 30 filas de la página visible.** Permitir selección
   individual o de todas las filas compatibles, con contador y opción de cancelar.
   Al cambiar de página, periodo o filtros, pedir confirmación antes de perder
   una selección. No seleccionar implícitamente otras páginas.
10. **Limitar los cambios a campos concretos.** Permitir categoría, subcategoría,
    cuenta, pagador, añadir o quitar etiquetas y establecer o vaciar campos
    personalizados compatibles. Cada campo empieza en **Sin cambios**. Mostrar
    si al cambiar la categoría debe retirarse la subcategoría. En una selección
    mixta de ingresos y gastos ofrecer solo opciones comunes. Mantener la edición
    individual para importe, fecha, concepto, notas y retirada a papelera.
    Como en la 1.5.1, pasar de gasto a ingreso requiere un movimiento nuevo.
11. **Proteger las operaciones vinculadas.** Admitir en lote gastos e ingresos
    manuales ordinarios sin vínculos. Mostrar el motivo de exclusión en créditos,
    transferencias, inversiones, devoluciones y sus gastos de origen, adelantos,
    compensaciones, movimientos generados por recurrencias o planificaciones y
    operaciones de cierre. Mantener las rutas de corrección ya existentes.
12. **Revisar antes de aplicar.** Mostrar los valores anteriores y nuevos por
    movimiento, las cuentas y los presupuestos afectados, los posibles duplicados
    dentro y fuera de la selección y los registros sin cambios. Al confirmar,
    volver a comprobar permisos, referencias, saldos y versiones de las filas.
    Si cambia algún dato relevante, cancelar todo el lote y ofrecer actualizar
    la revisión. Registrar el autor y los cambios por movimiento con una
    referencia común. Evitar dobles envíos.

## Integración acordada

- **Datos.** Añadir mediante migraciones nuevas tablas para favoritos, borradores
  y filtros guardados vinculadas a la persona y al proyecto. Mantener los datos
  provisionales fuera de `movements` y `account_entries`. Actualizar el DDL y
  su comprobación en la misma entrega. Conservar los datos previos al actualizar.
- **Altas.** Reutilizar [el formulario de creación](web/resources/views/movements/create.blade.php)
  y sus validaciones. El borrador y la creación efectiva se resuelven en una
  transacción. Guardar un borrador privado no incorpora sus datos al historial
  compartido. Prevenir que una pestaña sobrescriba silenciosamente otra edición.
- **Consultas.** Compartir la normalización y aplicación de filtros entre el
  [listado](web/app/Http/Controllers/MovementController.php) y el
  [CSV](web/app/Http/Controllers/MovementExportController.php). El saldo de
  [cada movimiento](web/app/Actions/Movements/BuildMovementBalances.php) sigue
  incluyendo los apuntes ocultos por los filtros.
- **Cambios conjuntos.** Reutilizar las reglas de edición individual, bloquear
  las filas en orden estable y verificar el estado revisado en el servidor.
  Reconstruir los [apuntes bancarios](web/app/Actions/Movements/RebuildMovementEntries.php)
  solo cuando cambie la cuenta. Para cambios de clasificación, verificar límites
  por categoría y subcategoría sin alterar el saldo del banco.

## Orden de desarrollo y aceptación

| Bloque | Trabajo previsto | Comprobación para cerrarlo |
|---|---|---|
| 1 | Datos privados, permisos y migraciones | [Comprobado en MySQL aislado](#bloque-1-comprobado-en-mysql-aislado) el 16/12/2026. |
| 2 | Favoritos | [Comprobado en Laravel y Chrome](#bloque-2-favoritos) el 16/12/2026. |
| 3 | Borradores | [Comprobado en dos sesiones de Chrome y MySQL aislado](#bloque-3-borradores) el 16/12/2026. |
| 4 | Filtros guardados | [Comprobado en Laravel, Chrome y MySQL aislado](#bloque-4-filtros-guardados) el 16/12/2026. |
| 5 | Selección y revisión de lotes | [Comprobado en Laravel, Chrome y MySQL aislado](#bloque-5-selección-y-revisión-de-lotes) el 16/12/2026. |
| 6 | Confirmación y auditoría | [Comprobado en Laravel, Chrome y MySQL aislado](#bloque-6-confirmación-y-auditoría) el 16/12/2026. |
| 7 | Aceptación y documentación | [Comprobados los diez recorridos con 100.000 movimientos, accesibilidad, instalación y actualización](ACEPTACION_1_6.md) el 16/12/2026. |

La versión visible es la [1.6.0](CHANGELOG.md#160--2026-12-16).

## Bloque 1 comprobado en MySQL aislado

La [migración 24](web/database/migrations/2026_12_16_000100_create_personal_movement_tables.php)
crea `movement_favorites`, `movement_drafts` y `saved_movement_filters`.
Cada fila pertenece a una combinación de proyecto y usuario presente en
`project_members`. Si alguna tabla tiene datos, la reversión se detiene antes de
eliminar la primera. El [DDL](web/database/ddl/smartwallet.mysql.sql) queda
reservado a instalaciones vacías. Al arrancar una instalación anterior, Laravel
aplica la migración incremental.

El [servicio de datos privados](web/app/Actions/Movements/PersonalMovementItems.php)
obtiene el propietario del usuario autenticado y limita todas las consultas a
esa persona y proyecto. Antes de escribir bloquea el proyecto y vuelve a comprobar
los [permisos](web/app/Policies/ProjectPolicy.php). Una baja bloquea el acceso
y conserva los datos privados. Si vuelve a entrar, se aplican los permisos de
su nuevo rol. En un proyecto archivado solo se permite consultar los filtros
propios ya guardados.

La [validación](web/app/Actions/Movements/PersonalMovementInput.php) distingue
los campos de cada tipo. Permite borradores parciales y referencias históricas
en búsquedas. Los datos se guardan fuera del historial compartido y de las tablas
contables. Cada modificación incrementa una revisión. Para editar o eliminar se
exige la revisión vigente. Los bloques 2 a 4 comprueban las referencias al usar
los datos. Los bloques 5 y 6 verifican los permisos durante la edición en lote.

### Comprobaciones del 16 de diciembre de 2026

Se usó un proyecto temporal de Docker Compose con MySQL 8.4 en memoria y
datos ficticios. Las bases y los volúmenes habituales quedaron intactos.

| Prueba | Resultado |
|---|---|
| Actualización desde el DDL de la 1.5.1 (`d84a649`) | Se compararon las 127 filas de las 39 tablas anteriores al margen del historial técnico. Se conservaron todos los valores y las 23 migraciones previas. La migración 24 creó tres tablas vacías. Al repetirla no hubo trabajo pendiente. |
| Cuenta con 100 € iniciales, gastos de 8 € y 12 €, ingreso de 40 € y adelanto de 5,50 € incluido en el segundo gasto | El saldo se mantuvo en 120 € y se conservó el adelanto. |
| Instalación por DDL frente a instalación por migraciones y actualización | Coincidieron 43 tablas con sus índices, 120 claves foráneas, 3 restricciones `CHECK` y 24 migraciones. |
| [Ocho pruebas de datos privados](web/tests/Feature/PersonalMovementItemsTest.php) | Verifican los cuatro roles, la separación entre usuarios y proyectos, las referencias, la revocación, el archivo, las revisiones y la protección de la reversión. Se conservaron el saldo, el informe mensual, la auditoría y el CSV. |
| Dos procesos de PHP editaron el mismo borrador desde la revisión 1 | Solo una escritura alcanzó la revisión 2. La otra recibió un conflicto. La cuenta permaneció en 100 € con cero movimientos. La confirmación del gasto se comprobó en el bloque 3. |
| Regresión y estilo | Pasaron 243 pruebas con 3.118 comprobaciones y Laravel Pint revisó 213 archivos sin incidencias. |

## Bloque 2 Favoritos

En **Movimientos → Favoritos** puedes ver el contador de tus plantillas privadas,
crear una desde cero y usar, editar o eliminar las existentes. También puedes
elegir **☆ Favorito** en un gasto o ingreso manual ordinario, o **Guardar como
favorito…** al rellenar un alta. Se abre un editor para revisar los datos.
Guardar la plantilla no registra la compra.

- **Importe variable.** La opción **Recordar importe** está desactivada al crear
  un favorito. Si la activas al partir de una compra anterior, se recupera el
  importe original para que lo revises.
- **Datos opcionales.** Las notas y cada campo de información adicional tienen
  su propia casilla. Las etiquetas se eligen en el selector habitual. El favorito
  conserva los datos elegidos sin vincularse al movimiento de origen.
- **Usar.** Se abre el alta normal con la fecha de hoy en Madrid. El saldo
  estimado parte del saldo actual al abrir el formulario y cambia con la cuenta,
  el tipo o el importe. En una tarjeta se indica la deuda o el importe a favor.
  La fecha elegida afecta al saldo histórico que se consulta tras registrar la
  operación. Solo **Guardar movimiento** o **Guardar igualmente** registra el pago.
- **Revisión.** Si una referencia ha dejado de estar disponible, la tarjeta y
  el formulario lo indican. Una cuenta archivada o un pagador retirado quedan
  sin seleccionar hasta que elijas un sustituto. La plantilla solo cambia
  cuando guardas desde **Editar**.

El [controlador](web/app/Http/Controllers/MovementFavoriteController.php) usa la
[validación de plantillas](web/app/Actions/Movements/MovementFavorites.php) y los
[campos del alta](web/resources/views/movements/_standard-fields.blade.php).
Este bloque utiliza las tablas del bloque 1. El DDL y las 24 migraciones siguen vigentes.

El 16/12/2026 se ejecutaron [seis pruebas de Favoritos](web/tests/Feature/MovementFavoritesTest.php)
en MySQL temporal. Cubren la privacidad, la pérdida de acceso, las referencias
archivadas, la edición simultánea, el importe opcional, la selección de campos,
el aviso de duplicados y la conservación de los originales. Pasaron las 249
pruebas de Laravel con 3.257 comprobaciones, Pint sobre 217 archivos y la compilación de Vite.

En Chrome se probó el alta desde el formulario y desde una compra registrada,
la selección de importe por teclado, la edición y la eliminación con SweetAlert2.
El ejemplo de **Frutería** anticipó 92 € al introducir un gasto de 8 € sobre
100 € y confirmó el mismo saldo tras guardar. Eliminar el favorito conservó
los 92 €. Se revisaron vistas de 360, 768 y 1.366 px y los temas claro y oscuro.
La [aceptación del bloque 7](ACEPTACION_1_6.md) incluye accesibilidad y rendimiento.

## Bloque 3 Borradores

En el alta de un gasto o ingreso, **Guardar borrador** conserva el trabajo aunque
falte el importe. El guardado es manual. Los borradores son privados de cada
usuario y proyecto. Se conservan en el servidor hasta que se confirman o descartan.

1. En **Movimientos → Borradores**, consulta la última edición en horario de
   Madrid, la fecha de la operación, el importe disponible y los datos pendientes.
2. Pulsa **Retomar** para continuar en otra sesión. Se recuperan la fecha elegida,
   cuenta, categoría, subcategoría, pagador, notas, etiquetas, campos personalizados,
   calendario y opciones de adelanto. Las referencias que ya no están disponibles
   se señalan para su revisión. **Guardar borrador** actualiza la misma entrada.
3. Pulsa **Confirmar movimiento** cuando hayas completado los datos. Si coinciden
   categoría, subcategoría, fecha e importe con una operación anterior, podrás
   revisarla y pulsar **Guardar igualmente**. Esta aceptación solo vale para la
   coincidencia revisada y la versión actual del borrador.
4. **Descartar** pide confirmación y elimina definitivamente el borrador privado.
   No pasa por la papelera de movimientos.

El [guardado](web/app/Http/Controllers/MovementDraftController.php) usa la tabla
`movement_drafts` del bloque 1. No requiere migraciones adicionales. La
[confirmación](web/app/Http/Controllers/MovementController.php) comprueba los
permisos actuales y la revisión del borrador. El movimiento, sus apuntes, los
datos asociados, la auditoría y la retirada del borrador forman una única
transacción. Si falla, se conserva la última versión guardada.

### Pruebas del bloque 3

- En dos sesiones independientes de Chrome se guardó una compra sin importe desde
  escritorio, se completó en una ventana de 360 px y se confirmó simultáneamente
  desde ambas sesiones. Solo se registró un gasto de 8 € y el saldo pasó de 100 €
  a 92 €. Una segunda compra intencionada, aceptada tras el aviso, dejó 84 €.
  Se comprobó también el descarte con SweetAlert2 y se revisaron las vistas de
  360, 768 y 1.366 px y los temas claro y oscuro.
- Las [seis pruebas de Borradores](web/tests/Feature/MovementDraftsTest.php)
  comprueban los permisos, las ediciones antiguas, las coincidencias, la
  conservación de datos y la reversión de un alta si se archivó la ficha de
  adelanto. Se compararon el saldo, el informe mensual, el cierre, el patrimonio,
  el calendario, la auditoría y el CSV antes y después de guardar un borrador.
- El 16/12/2026 pasaron 255 pruebas con 3.393 comprobaciones en MySQL temporal,
  la revisión de 220 archivos con Pint y la compilación de Vite.

## Bloque 4 Filtros guardados

En **Movimientos**, elige los criterios y pulsa **Guardar filtro**. Por ejemplo,
selecciona la categoría Alimentación, escribe «Frutería» en el concepto y guarda
la búsqueda como «Fruta de los últimos 30 días». El editor propone el mes o
intervalo fijo que estabas consultando. Si seleccionas **Últimos 30 días**, te
muestra qué fechas cubriría la consulta hoy. Pulsa **Guardar y aplicar**.

Desde **Mis filtros** puedes volver a aplicar la búsqueda. Si cambias la cuenta
en el listado y pulsas **Aplicar filtros**, el original queda intacto. Usa
**Editar** para renombrarlo o cambiar sus criterios, y **Actualizar filtro**
para confirmarlo. Si prefieres conservar ambas búsquedas, escribe un nombre
distinto y pulsa **Guardar con otro nombre**. Eliminar un filtro solo borra
esa preferencia.

- **Fechas.** Este mes, mes anterior, últimos 30 días y año actual se calculan
  al abrir la búsqueda según la hora de Madrid. Un mes fijo o un intervalo fijo
  conserva sus fechas. El [listado y el CSV](web/app/Actions/Movements/MovementFilters.php)
  comparten los criterios y el periodo resuelto. Las páginas siguientes mantienen
  esas fechas aunque cambie el día. Los saldos incluyen los movimientos ocultos.
- **Privacidad.** El [controlador](web/app/Http/Controllers/MovementFilterController.php)
  usa las preferencias privadas del bloque 1. Un lector puede guardar sus
  búsquedas y sigue sin acceso al CSV. En proyectos archivados solo se pueden
  aplicar filtros existentes. El filtro conserva los criterios, sin guardar
  resultados, números de página, selecciones ni enlaces a movimientos individuales.
- **Revisión.** Se admiten referencias históricas archivadas. Si ya no existe
  un campo o un miembro ha salido del proyecto, se abre el editor con un aviso
  antes de mostrar resultados. En proyectos archivados la corrección queda
  pendiente hasta la restauración.

### Pruebas del bloque 4

- Las [pruebas de filtros guardados](web/tests/Feature/SavedMovementFiltersTest.php)
  cubren el cambio de año en Madrid, febrero bisiesto, criterios caducados,
  permisos y ediciones simultáneas. Una consulta con 31 coincidencias conservó
  el periodo del 16/11/2026 al 15/12/2026 al abrir la segunda página y descargar
  el CSV después de medianoche. Al volver a aplicar el filtro, pasó al periodo
  del 17/11/2026 al 16/12/2026.
- En dos sesiones de Chrome se guardó una búsqueda, se comprobó su CSV, se
  creó una copia con fechas fijas y se probó el cambio de nombre y el borrado
  con SweetAlert2. Se revisaron las vistas de 360, 768 y 1.366 px, los temas
  claro y oscuro y la apertura de **Mis filtros** con el teclado.
- El 16/12/2026 pasaron 262 pruebas con 3.518 comprobaciones en MySQL temporal,
  la revisión de 223 archivos con Pint y la compilación de Vite. El bloque usa
  la migración 24 del bloque 1 y mantiene el DDL existente.

## Bloque 5 Selección y revisión de lotes

1. En **Movimientos**, pulsa **Seleccionar**. Marca filas sueltas o pulsa
   **Todas las compatibles**. El contador solo incluye la página actual, con
   un máximo de 30 filas. Si cambias de página, periodo o filtros con filas
   marcadas, puedes conservar la selección cancelando el aviso.
2. En **Editar selección**, cada campo empieza en **Sin cambios**. Puedes
   elegir cuenta y miembro, añadir o quitar etiquetas y establecer o vaciar
   información adicional. En un lote de un solo tipo también puedes cambiar
   la categoría y la subcategoría. Se avisa si hay que retirar una subcategoría
   incompatible. En lotes mixtos se ofrecen únicamente opciones comunes.
3. **Revisar cambios** compara los valores por movimiento, distingue las filas
   sin cambios y señala coincidencias tanto dentro como fuera del lote según
   categoría, subcategoría, fecha e importe. La comparación usa la clasificación
   propuesta y excluye de la búsqueda externa las filas de la selección.
4. **Modificar propuesta** conserva lo introducido. **Cancelar lote** vuelve
   al listado original. Para guardar la propuesta, sigue los pasos del
   [bloque 6](#bloque-6-confirmación-y-auditoría).

La [selección](web/app/Actions/Movements/BulkMovementSelection.php) está ligada a
la página mostrada, la persona y el proyecto. El servidor comprueba de nuevo los
permisos y las relaciones al abrir el editor y al revisar. Una operación vinculada
muestra el motivo de exclusión. Un gasto con una devolución en la papelera sigue
protegido mientras se pueda recuperar la devolución.

La [propuesta](web/app/Actions/Movements/PreviewMovementBatch.php) mantiene intactos
los movimientos originales. El [cálculo del impacto](web/app/Actions/Movements/MovementBatchImpact.php)
usa los mismos signos que los apuntes bancarios, incluido el aumento de deuda
en tarjetas. Para cada mes afectado consulta los límites sin crear presupuestos
y comparte el [cálculo de consumo](web/app/Actions/Budgets/MonthlySpending.php)
con la página de Presupuesto, incluidas las devoluciones y las imputaciones de adelantos.

### Pruebas del bloque 5

- En dos sesiones de Chrome con datos ficticios se revisaron las compras de
  8 € y 12 €. La propuesta pasó de 80 € a 100 € en Efectivo y de 500 € a
  480 € en Banco. El consumo mensual se mantuvo en 20 €. Tras cancelar y
  recargar, Efectivo conservó los 80 € originales.
- Se probaron vistas de 360, 768 y 1.366 px, temas claro y oscuro, teclado,
  avisos al cambiar de filtro o mes, actualización de subcategorías, información
  adicional y regreso desde la revisión al editor.
- Las [pruebas de Laravel](web/tests/Feature/MovementBatchTest.php) verifican los
  límites de página, el aislamiento, las referencias y permisos vigentes, las
  operaciones vinculadas, los duplicados y la ausencia de escrituras durante
  la revisión.
- El 16/12/2026 pasaron 270 pruebas con 3.650 comprobaciones en MySQL temporal,
  la revisión de 229 archivos con Pint y la compilación de Vite. Este bloque
  no requiere cambios de esquema.

## Bloque 6 Confirmación y auditoría

En **Movimientos**, sigue los pasos del [bloque 5](#bloque-5-selección-y-revisión-de-lotes).
El botón **Confirmar cambios** indica cuántas filas se modificarán y solo
aparece si hay cambios. Cuando la revisión avisa de posibles duplicados,
comprueba las coincidencias y marca la casilla si quieres conservarlos.

- Si alguien modifica los datos revisados, el lote se cancela. **Actualizar
  revisión** vuelve a calcular la propuesta con los datos actuales. Puedes
  modificarla, cancelarla o confirmarla de nuevo. Si una fila ya está vinculada
  a otra operación, vuelve al listado y selecciona las compatibles.
- Al guardar se vuelve al listado con la misma página y filtros. Una fila puede
  desaparecer si deja de cumplirlos. Pulsa **Ver lote en Auditoría** para
  consultar los valores anteriores y nuevos de cada movimiento modificado,
  el autor y la referencia común. Las filas sin cambios conservan su historial.
- Si se interrumpe la conexión tras confirmar, puedes reenviar la misma revisión.
  La aplicación reconoce la referencia del lote y evita repetir la operación.

### Cómo se protege la confirmación

La [revisión](web/app/Actions/Movements/MovementBatchReview.php) vincula la
propuesta a una persona, un proyecto y una selección. La
[confirmación](web/app/Actions/Movements/ConfirmMovementBatch.php) bloquea las
filas en orden estable y vuelve a comprobar permisos, vínculos, referencias,
saldos, presupuestos y duplicados. Si cambia un dato relevante se devuelve un
conflicto (409). Si se revoca el permiso, se deniega el acceso (403).

Los movimientos, sus apuntes y la auditoría se guardan en una única transacción.
Solo se reconstruyen los apuntes al cambiar de cuenta. La auditoría mantiene
las restricciones de acceso del proyecto y la [reducción de datos del historial](web/app/Actions/Audit/MinimizeMovementHistory.php)
al eliminar definitivamente un movimiento. El bloque no necesita cambios de
esquema.

### Comprobaciones del 16/12/2026

- Al pasar dos compras de 8 € y 12 € de Efectivo a Banco, Efectivo pasó de
  80 € a 100 € y Banco de 500 € a 480 €. Los saldos bajo los dos importes
  fueron 492 € y 480 €. El gasto mensual se mantuvo en 20 €.
- En Chrome, con dos personas y tres sesiones, se bloqueó una propuesta
  desactualizada tras cambiar el pagador desde el móvil. Una vez actualizada
  la revisión, dos envíos simultáneos de la misma confirmación generaron un
  único lote con dos registros de auditoría. Se comprobaron vistas de 360,
  768 y 1.366 px y los temas claro y oscuro.
- Las [10 pruebas de confirmación](web/tests/Feature/ConfirmMovementBatchTest.php)
  incluyen un fallo provocado al registrar el segundo movimiento. Se revirtieron
  todos los cambios, incluidos los apuntes y el primer registro de auditoría.
  También se comprobaron cambios de saldo y de tipo de campo personalizado
  durante la revisión, pérdida de permiso, aislamiento y reintentos.
- Pasaron 280 pruebas con 3.789 comprobaciones en MySQL temporal, la revisión
  de 233 archivos con Pint y la compilación con Vite. Se utilizaron datos
  ficticios sin modificar las bases ni los volúmenes habituales.
