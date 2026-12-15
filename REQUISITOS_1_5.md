# SmartWallet 1.5.0 · Adelantos y compensaciones

**Alcance aprobado el 13 de diciembre de 2026.** Desarrollo iniciado el 14 de
diciembre sobre la 1.4.1. El [bloque 1](#bloque-1-comprobado-en-mysql-aislado)
cubre las reglas internas y el [bloque 2](#bloque-2-adelantos-y-fichas)
incorpora el listado y las fichas. El [bloque 3](#bloque-3-adelantos-en-movimientos)
permite registrar adelantos desde Movimientos. El [bloque 4](#bloque-4-reembolsos-e-ingresos-vinculados)
añade los cobros nuevos y la vinculación de ingresos. El [bloque 5](#bloque-5-aportaciones-y-gasto-propio)
incluye las aportaciones, las diferencias y el gasto propio. El [bloque 6](#bloque-6-presupuestos-cierres-informes-y-patrimonio)
integra sus efectos en presupuestos, cierres, informes y Patrimonio.
El [bloque 7](#bloque-7-historial-y-anulaciones) permite revisar y anular operaciones,
filtrar los movimientos y consultar el historial. El [bloque 8](ACEPTACION_1_5.md)
cerró la aceptación local el 15 de diciembre de 2026.

## Qué problema resuelve

Una persona puede pagar 55 € por el antivirus de otra o adelantar 120 € en
compras para una cuenta común a la que no tiene acceso. SmartWallet debe permitir
consultar por separado cuánto salió de su cuenta, qué parte le corresponde
como gasto y cuánto le queda por recuperar.

En la 1.4.0, **Movimientos → Devolver** permite registrar devoluciones parciales
o totales en la cuenta original. Reducen el gasto neto del mes en que se reciben.
Seguirá siendo útil para devoluciones de compras. En un adelanto, la parte que
se espera recuperar queda fuera del presupuesto desde el pago. Al recuperarla
no se vuelve a descontar del gasto ni se aumenta el ingreso ordinario.

## Las 12 funciones aprobadas

### 1. Apartado de Adelantos

Incorporar **Finanzas → Adelantos** al menú lateral del proyecto y al menú móvil.
Mostrar los totales y el detalle por persona o entidad. Desde cada fila se podrá
consultar el gasto original, revisar las operaciones aplicadas y pulsar
**Compensar**. El saldo pendiente será visible aunque el gasto sea de otro mes.

Ejemplo de una vista con tres destinatarios antes de compensar la aportación.

| Persona o entidad | Adelantado | Recuperado o compensado | Pendiente de recuperar |
|---|---:|---:|---:|
| Cuenta común | 120 € | 0 € | 120 € |
| Juan | 55 € | 30 € | 25 € |
| Familia | 200 € | 150 € | 50 € |
| **Total** | **375 €** | **180 €** | **195 €** |

Si se asume una cantidad como gasto propio, se mostrará por separado para que
el usuario distinga lo que recuperó de lo que decidió pagar.

### 2. Personas y entidades externas

Permitir crear y reutilizar nombres como «Juan», «Familia» o «Cuenta común»
dentro de cada proyecto. Esta referencia sirve para agrupar operaciones. No
requiere alta en SmartWallet, pertenencia al proyecto, una cuenta bancaria
adicional ni acceso a las finanzas del tercero. Tampoco concede permisos.

### 3. Gastos total o parcialmente adelantados

Al crear o editar un gasto, ofrecer **He adelantado dinero**. Mantener fecha,
cuenta, importe, concepto, categoría y subcategoría del pago. Permitir indicar
a quién se adelanta y cuánto se espera recuperar. Proponer inicialmente el
importe completo y permitir reducirlo.

- La cuenta registra una sola salida por el importe total pagado.
- La parte propia inicial es el total pagado menos el importe adelantado.
  Solo esa parte consume presupuesto y se imputa a la categoría del gasto.
- El adelanto debe ser positivo y no superar el pago. Un gasto ordinario
  conserva su funcionamiento actual.

### 4. Reembolsos totales o parciales

En **Compensar → Recibir dinero en una cuenta**, indicar importe, fecha real,
cuenta de recepción y concepto. La cuenta de recepción puede ser distinta de
la de pago dentro del mismo proyecto. Cada cobro aumenta el saldo de esa cuenta
una sola vez y reduce el pendiente. Se admiten varios cobros hasta saldarlo.
El reembolso no consume ni libera presupuesto y tampoco se suma a la nómina
u otros ingresos ordinarios.

### 5. Vinculación de un ingreso existente

En **Compensar → Vincular un ingreso existente**, seleccionar un cobro ya
registrado en el proyecto. Conservar su cuenta, importe y fecha. Mostrar el
vínculo desde ambos movimientos. La parte vinculada se clasifica como
recuperación del adelanto y deja de contar como ingreso ordinario. La operación
no añade un segundo abono bancario. Si queda una parte del ingreso sin vincular,
mantiene su tratamiento original.

### 6. Compensación de una aportación sin movimiento bancario

En **Compensar → Compensar una aportación pendiente**, introducir el importe
total que corresponde aportar, la entidad, la fecha y el concepto. Mostrar
cuánto se cubre con los adelantos y cuánto quedará pendiente en cada sentido.
La parte compensada reduce tanto la aportación debida como el derecho a
recuperar dinero. Conservar el justificante interno de la operación sin generar
un ingreso ni una salida ficticios.

### 7. Cálculo y pago de la diferencia

La pantalla calculará la compensación con los adelantos seleccionados para la
misma entidad. Si se usan todos los disponibles, se aplican estas reglas.

| Cálculo | Regla |
|---|---|
| Importe compensado | El menor entre la aportación y el pendiente seleccionado |
| Aún por recuperar | Pendiente anterior de la entidad menos el importe compensado |
| Aún por ingresar | Aportación menos el importe compensado y los pagos reales ya registrados |

Cuando falte dinero, ofrecer **Registrar el pago de la diferencia**. Solo al
confirmar que se ha pagado se pedirá cuenta de origen y fecha y se registrará
la salida real. Si se paga después, dejar la diferencia pendiente y permitir
completarla sin aplicar de nuevo la compensación. Si ambas cantidades coinciden,
los dos pendientes quedan a cero y el saldo bancario se mantiene.

### 8. Compensación conjunta de varios adelantos

Permitir cubrir una sola aportación con varios adelantos de la misma entidad
y proyecto. Proponer primero los más antiguos y permitir elegirlos manualmente.
Mostrar el reparto antes de confirmar. Cada gasto conservará el importe aplicado,
la operación que lo compensó y su pendiente individual. Un mismo céntimo solo
puede aplicarse una vez.

### 9. Presupuesto y parte asumida como gasto propio

En una aportación, ofrecer **Consumir presupuesto**, desactivado por defecto.
Si se activa, imputar una sola vez el total que corresponde aportar, tanto si
se cubre con adelantos como si hay un pago adicional. Antes de confirmar,
mostrar la categoría, el periodo y el efecto presupuestario. Una diferencia
pagada más tarde no puede duplicar ese consumo.

En **Compensar → Asumir como gasto propio**, permitir que el usuario renuncie
a recuperar todo o parte del pendiente. Confirmar el importe y el mes de
imputación. El pendiente disminuye y esa cantidad pasa a gasto personal y
consume presupuesto. La cuenta mantiene su saldo porque el pago ya se hizo.

### 10. Integración opcional con Patrimonio

Mostrar los adelantos pendientes de recuperar por separado del dinero
disponible. Permitir incluirlos en el [patrimonio financiero](PATRIMONIO_1_3_1.md).
Solo se suma la parte todavía recuperable. Cuando se cobra, disminuye el
pendiente en la misma cuantía que aumenta la cuenta. Nunca se suman ambos por
la misma cantidad.

| Concepto | Importe |
|---|---:|
| Saldo de cuentas | 1.880 € |
| Inversiones | 5.000 € |
| Capital pendiente de créditos | −1.500 € |
| **Patrimonio sin adelantos** | **5.380 €** |
| Adelantos por recuperar | +120 € |
| **Patrimonio estimado al incluirlos** | **5.500 €** |

### 11. Historial, filtros y anulación

En Movimientos, distinguir **Gasto ordinario**, **Pendiente de compensar**,
**Parcialmente compensado** y **Compensado**. En el detalle se verá qué parte
se recuperó mediante cobros, qué parte se compensó con aportaciones y cuál
se asumió como propia. Permitir consultar por persona o entidad y por estado.

Guardar fecha, autor, método, importes, movimientos vinculados y reparto de
cada operación. Antes de anular, mostrar los efectos sobre cuentas, presupuesto
y pendientes. Conservar el rastro de la corrección.

| Operación que se deshace | Resultado esperado |
|---|---|
| Reembolso nuevo registrado por error | Revertir el abono creado con la operación y reabrir el pendiente. |
| Vinculación de un ingreso previo | Mantener el ingreso bancario, restituir su clasificación y reabrir el pendiente. |
| Aportación compensada | Restituir a cada adelanto su parte y revertir la imputación presupuestaria que corresponda. Conservar cualquier pago real independiente. |
| Pago de una diferencia registrado por error | Revertir esa salida y reabrir la diferencia. Conservar la compensación válida. |
| Importe asumido como propio | Restituir el pendiente y corregir el gasto del periodo afectado, sin mover dinero. |

### 12. Informes mensuales y anuales

Distinguir pagos y cobros reales, gasto personal, presupuesto consumido y
adelantos. Mostrar lo adelantado, recuperado, compensado, asumido como propio
y pendiente al cierre del periodo. Permitir seguir el detalle hasta el gasto
original. Los importes se asignan por la fecha de cada operación y por el mes
de imputación presupuestaria cuando corresponda.

El pendiente de cierre se obtiene sumando los nuevos adelantos al pendiente
inicial y restando cobros, compensaciones y cantidades asumidas, con sus
anulaciones. Al cambiar de mes o año se conserva el pendiente. Para el resumen
anual se usa el pendiente a fin de año, sin sumar los saldos de cierre mensuales.

## Casos de uso y resultados esperados

### Antivirus de 55 € y cobro en otro mes

Con 2.000 € en la cuenta y 1.000 € de presupuesto mensual, se paga el antivirus
de Juan en diciembre y se espera recuperar los 55 €. El ejemplo supone que
los cobros llegan a la cuenta original y que no hay otras operaciones.

| Operación | Saldo bancario | Presupuesto disponible del mes | Por recuperar |
|---|---:|---:|---:|
| Antes del pago | 2.000 € | 1.000 € | 0 € |
| Diciembre · pago de 55 € | 1.945 € | 1.000 € | 55 € |
| Diciembre · cobro de 30 € | 1.975 € | 1.000 € | 25 € |
| Enero · cobro de 25 € | 2.000 € | 1.000 € | 0 € |

El informe de diciembre conserva 25 € pendientes al cierre. El de enero parte
de esos 25 € y termina a cero. Si desde el principio se acuerda que Juan
solo devolverá 30 €, se adelantan 30 € y se consumen 25 € del presupuesto de
diciembre. Si la decisión se toma después del primer cobro, se pueden asumir
los 25 € pendientes como gasto propio en el mes confirmado.

### Cuenta común con una aportación de 100 €

Cada escenario parte de 2.000 € en la cuenta personal y de 1.000 € de
presupuesto. La persona paga una compra de supermercado para el grupo y marca
el total como adelanto a «Cuenta común». Después debe aportar 100 €. La
compensación se hace con **Consumir presupuesto** desactivado.

| Escenario y operación | Saldo personal | Por recuperar | Por ingresar al grupo |
|---|---:|---:|---:|
| A · adelanto de 120 € | 1.880 € | 120 € | Aún sin aportación |
| A · se compensan 100 € | 1.880 € | 20 € | 0 € |
| B · adelanto de 80 € | 1.920 € | 80 € | Aún sin aportación |
| B · se compensan 80 € | 1.920 € | 0 € | 20 € |
| B · se pagan los 20 € restantes | 1.900 € | 0 € | 0 € |
| C · adelanto de 100 € | 1.900 € | 100 € | Aún sin aportación |
| C · se compensan los 100 € | 1.900 € | 0 € | 0 € |

En A, los 20 € a favor se pueden cobrar o aplicar a la siguiente aportación.
En B, solo salen otros 20 € cuando se pagan. En los tres casos quedan 1.000 €
de presupuesto. Si se activa **Consumir presupuesto**, la aportación completa
de 100 € deja 900 € disponibles en el mes elegido, incluso en B.

### Cuatro compras para una sola aportación

Se aplican 100 € a los 120 € adelantados en diciembre por orden de antigüedad.

| Fecha | Concepto | Adelantado | Compensado | Pendiente |
|---|---|---:|---:|---:|
| 02/12 | Supermercado | 35 € | 35 € | 0 € |
| 05/12 | Productos de limpieza | 18 € | 18 € | 0 € |
| 09/12 | Herramientas | 42 € | 42 € | 0 € |
| 12/12 | Farmacia | 25 € | 5 € | 20 € |
| **Total** | | **120 €** | **100 €** | **20 €** |

Con selección manual puede cambiar la compra que conserva saldo pendiente.
El total aplicado nunca debe superar 100 € ni el pendiente de cada compra.

## Comprobaciones antes de publicar

La [aceptación local](ACEPTACION_1_5.md) combina recorridos en Edge con pruebas
de integración de Laravel sobre MySQL temporal.

- [x] Reproducir los ejemplos anteriores y verificar los saldos, los pendientes,
      los límites por categoría y los informes mensual y anual.
- [x] Cobrar en otra cuenta del proyecto y vincular un ingreso ya registrado.
      Comprobar que solo cambia el saldo cuando se registra dinero nuevo.
- [x] Verificar el reparto automático y el manual. Rechazar importes inválidos,
      duplicados y compensaciones simultáneas que excedan el pendiente.
- [x] Anular cada método y comprobar el historial, los vínculos y el efecto en
      patrimonio con la opción de inclusión activada y desactivada.
- [x] Comprobar el aislamiento entre proyectos, los [permisos por rol](ROLES_Y_PERMISOS.md)
      y la consulta sin cambios en proyectos archivados.
- [x] Probar las acciones con teclado y en móvil. Mostrar el resultado antes
      de confirmar y distinguir los estados con texto además de color.
- [x] Verificar que los movimientos ordinarios, las devoluciones de comercios y
      las transferencias entre proyectos conservan su comportamiento anterior.

## Decisiones del 14 de diciembre de 2026

- **Permisos.** Propietarios, administradores y miembros pueden crear referencias
  externas, registrar y corregir adelantos, compensar, vincular y anular operaciones.
  Los propietarios y administradores pueden además renombrar o archivar referencias.
  Un lector puede consultar los importes del proyecto sin modificar movimientos ni
  acceder al historial privado. En un proyecto archivado solo se permite consultar.
- **Patrimonio.** Cada usuario elige por proyecto si suma lo que le deben al cierre.
  La opción empieza desactivada. El dinero pendiente se muestra separado del disponible.
  Cambiar la preferencia personal no altera el cálculo de los demás miembros.
- **Meses anteriores.** Se permite corregir un adelanto antiguo. Se recalculan
  la parte propia del pago y los pendientes afectados. La consulta de un cierre
  tiene en cuenta solo las compensaciones existentes a esa fecha. Al registrar
  una corrección se respetan también las cantidades ya aplicadas en fechas posteriores.
  Si el sobrante asignado supera el disponible tras la corrección, el cierre debe
  advertirlo. Se conservan las transferencias reales de ahorro o inversión.
- **Edición y papelera.** El pago debe cubrir el adelanto y las devoluciones del
  comercio. La parte adelantada debe cubrir lo ya compensado. El pago original
  no puede pasar a una fecha posterior a su primera compensación. Antes de borrar
  un adelanto parcialmente o totalmente compensado hay que anular las operaciones
  vigentes. Antes de editar o borrar un ingreso vinculado o un pago de diferencia
  hay que deshacer el vínculo correspondiente. Un adelanto sin compensaciones
  sigue la papelera de 30 días. Mientras esté allí se excluye del pendiente.
  Al restaurarlo se recupera el saldo pendiente sin duplicar movimientos.
  Una devolución comercial solo puede cubrir la parte propia, incluso al restaurarla.

El cálculo general de deudas y el reparto automático entre miembros continúan
como mejoras independientes. La cuenta común descrita en estos ejemplos
puede seguir fuera de SmartWallet.

## Bloque 1 comprobado en MySQL aislado

La [migración incremental](web/database/migrations/2026_12_14_000100_create_advance_tables.php)
añade cinco tablas para entidades, adelantos, operaciones, repartos y preferencias.
Conserva las tablas financieras existentes. Su reversión se detiene antes de
eliminar la primera tabla si cualquiera de las cinco contiene datos.

El [registro de operaciones](web/app/Actions/Advances/AdvanceLedger.php) trabaja
en céntimos, verifica los permisos y conserva un historial. Los cobros y pagos
reales se vinculan a movimientos del proyecto. Los repartos nunca crean apuntes
bancarios. Los formularios que creen un movimiento nuevo deberán guardarlo en
la misma transacción que su operación. Los [cálculos](web/app/Actions/Advances/AdvanceBalances.php)
distinguen el saldo histórico, el importe disponible para compensar, las diferencias
por pagar, el consumo adicional de presupuesto y la parte opcional del patrimonio.

### Comprobaciones del 14 de diciembre

- En un entorno Docker independiente se cargó el esquema de la 1.4.1 con
  248 filas ficticias en 34 tablas anteriores, excluido el registro de migraciones.
  Las huellas de estructuras y filas coincidieron antes y después de migrar y
  de repetir la operación. La segunda ejecución no aplicó cambios.
- En otra instalación vacía, el [DDL](web/database/ddl/smartwallet.mysql.sql)
  dejó 40 tablas, incluida la de migraciones, y 23 migraciones registradas.
  Se comprobó la reversión vacía y el rechazo de la reversión con datos.
- Dos procesos de PHP intentaron compensar simultáneamente 80 € cada uno
  contra el mismo adelanto de 100 €, con reparto explícito. MySQL registró
  una operación, se rechazó la segunda y quedaron 20 € pendientes.
- La suite de Laravel superó 188 pruebas con 1.926 comprobaciones. Incluye
  [10 pruebas de adelantos](web/tests/Feature/AdvanceLedgerTest.php). Pint
  verificó los 19 archivos PHP modificados o añadidos.

Para una instalación en uso se recomienda verificar un respaldo reciente antes
de actualizar. El arranque normal de Docker ejecuta las migraciones pendientes.
El DDL y su inicializador se reservan para instalaciones vacías. Las pruebas
del bloque 1 se hicieron con datos ficticios y sin desplegar la actualización.

## Bloque 2. Adelantos y fichas

En **Finanzas → Adelantos** se puede consultar el dinero pendiente de recuperar
entre todos los meses. La primera cifra descuenta del total adelantado los
cobros, las compensaciones y el gasto asumido. El círculo indica qué porcentaje
se ha resuelto. Las diferencias que aún falte aportar se muestran por separado.

**Añadir persona o entidad** guarda un nombre en el proyecto. El servidor
normaliza los espacios y detecta nombres repetidos incluso si la ficha está
archivada. El mismo nombre se puede utilizar en proyectos diferentes.

**Ver detalle** abre la ficha. Los gastos se muestran de más reciente a más
antiguo, en páginas de 20. Al desplegar un gasto se ven fecha, cuenta,
categoría, importe original, parte propia inicial, adelanto y desglose de las
operaciones aplicadas. Se excluyen los gastos en la papelera y las operaciones
anuladas. El total incluye todas las páginas.

El propietario y los administradores pueden cambiar el nombre, archivar o
reactivar una ficha. Para evitar ocultar importes pendientes, el archivado
requiere que estén saldadas tanto las cantidades por cobrar como las diferencias
por pagar. Se confirma con SweetAlert2. El historial y los totales se conservan.
La lista de archivadas está plegada. Si se restaura un gasto que vuelve a dejar
saldo en una ficha archivada, la lista se abre automáticamente.

### Comprobaciones del bloque 2

- [Pruebas de Laravel](web/tests/Feature/AdvanceDirectoryTest.php) en MySQL
  temporal con datos ficticios. La suite completa superó 194 pruebas con 2.061
  comprobaciones. Los seis casos de este bloque cubren los cuatro roles, el aislamiento entre
  proyectos, el historial, los nombres duplicados, la paginación y la restauración.
- En el navegador se probaron los menús, las fichas y la gestión de nombres,
  incluida la cancelación del archivado. Se revisó la presentación de 360 a
  1.440 px y se comprobaron los dos temas en móvil. Con los tres ejemplos iniciales se mostraron 375 €
  adelantados, 30 € cobrados, 150 € compensados y 195 € pendientes.
- Los datos de los ejemplos se crearon únicamente para las pruebas. Esta
  pantalla no reclasifica gastos antiguos. El bloque 2 utiliza las tablas del
  bloque 1 sin añadir migraciones.

## Bloque 3. Adelantos en Movimientos

En **Movimientos → Nuevo movimiento**, selecciona **Gasto** e indica el pago
completo. Marca **He adelantado dinero** y elige una ficha o **Nueva persona o
entidad**. El formulario propone adelantar todo el importe disponible. Puedes
escribir una cantidad menor o recuperar la propuesta con **Usar total**.

El desglose se actualiza al escribir. Si pagas 55 € y adelantas 30 € a Juan,
la cuenta registra una sola salida de 55 €, quedan 30 € por recuperar y 25 €
consumen presupuesto. Si adelantas los 55 €, el consumo es de 0 €. La parte
adelantada queda vinculada al mismo gasto y se puede consultar desde el
enlace a la ficha en la lista de movimientos.

Al editar un gasto anterior, la parte propia se imputa al mes del pago. Si
solo cambia la clasificación, se conserva el apunte bancario original. Puedes
cambiar de destinatario o desmarcar la casilla mientras no haya compensaciones
vigentes. Una vez aplicados 30 €, el adelanto debe seguir siendo al menos de
30 €. Si lo corriges a 40 €, la ficha conserva los 30 € aplicados y muestra
10 € pendientes. Una devolución del comercio solo puede cubrir la parte
propia y conserva su fecha de recepción.

El aviso de posible duplicado mantiene los datos del adelanto. La ficha nueva,
el gasto, el adelanto, el apunte y el historial se guardan en la misma
transacción. Si falla una validación, se deshacen todos los cambios. La
actualización no reclasifica pagos automáticamente ni requiere nuevas tablas.

### Comprobaciones del bloque 3

- [Pruebas del formulario](web/tests/Feature/ExpenseAdvanceTest.php) en MySQL
  temporal. Cubren altas, edición retroactiva, permisos, duplicados, devoluciones,
  aislamiento, formularios desactualizados y conservación del apunte.
  La suite completa superó 200 pruebas con 2.197 comprobaciones.
- Se probó el formulario en Edge de 360 a 1.440 px, incluidos el tema oscuro,
  la creación de una persona desde el gasto, el aviso de duplicados y la edición
  de un adelanto con un cobro parcial. Los importes de prueba eran ficticios.

## Bloque 4. Reembolsos e ingresos vinculados

En **Finanzas → Adelantos**, abre una ficha y despliega el gasto pendiente.
Pulsa **Compensar**. También puedes hacerlo desde la fila del gasto en
**Movimientos**. El formulario muestra el pendiente de ese gasto y calcula el
resultado antes de guardar.

- **Recibir dinero en una cuenta** permite registrar un cobro nuevo, total o
  parcial. Se propone la cuenta del pago si sigue disponible. Puedes elegir
  otra cuenta corriente, de ahorro o de efectivo activa del proyecto. La
  fecha debe estar entre el día del gasto y hoy, y respetar la fecha de saldo
  inicial de la cuenta. El abono se registra una sola vez, sin categoría de
  ingreso ordinario y sin modificar el presupuesto.
- **Vincular un ingreso existente** permite buscar por concepto entre los
  ingresos del proyecto desde la fecha del gasto hasta hoy. Se excluyen los
  movimientos en papelera, los créditos, las transferencias y los importes
  ya utilizados. Se propone el menor importe entre el pendiente y el dinero
  aún disponible del ingreso. Puedes reducirlo. Se conservan el apunte, la
  fecha, la categoría, el importe y la cuenta originales. La parte libre
  sigue como ingreso ordinario y puede aplicarse a otro adelanto.

Por ejemplo, tras cobrar 30 € de un adelanto de 55 €, quedan pendientes 25 €.
Si ya se registró un Bizum de 40 €, vincular 25 € salda el adelanto y deja
15 € de ingreso ordinario. La cuenta conserva un solo abono por los 40 €.

Los enlaces permiten consultar el gasto desde el cobro y viceversa. El
[registro del cobro](web/app/Actions/Advances/CollectAdvance.php) comprueba
el proyecto, los permisos, el pendiente y los datos del ingreso al guardar.
Si otra persona cambió los importes se pide revisar la operación. El apunte
nuevo, la clasificación, el reparto y el historial se guardan en la misma
transacción. Las solicitudes repetidas se rechazan. Este bloque utiliza el
esquema del bloque 1 sin nuevas migraciones.

Los movimientos vinculados quedan protegidos de cambios incompatibles. El
[bloque 7](#bloque-7-historial-y-anulaciones) permite anularlos o desvincularlos desde la interfaz.

### Comprobaciones del bloque 4

- [Siete pruebas de Laravel](web/tests/Feature/AdvanceCollectionTest.php) en
  MySQL temporal cubren cobros entre años, pagos parciales, saldos, permisos,
  aislamiento, duplicados, formularios desactualizados, límites y enlaces paginados.
  La suite completa superó 207 pruebas con 2.382 comprobaciones.
- En Edge se verificaron los dos formularios de 360 a 1.440 px, el tema
  oscuro, la búsqueda y la navegación entre el gasto, el ingreso y la ficha.
  Se reprodujo el ejemplo de 55 € con datos ficticios en dos cuentas.

## Bloque 5. Aportaciones y gasto propio

En **Finanzas → Adelantos**, abre una ficha, despliega un gasto pendiente y
pulsa **Compensar**. También puedes iniciar la operación desde **Movimientos**.

### Compensar una aportación pendiente

Indica la cuota completa, la fecha de la aportación y el concepto. La ficha,
por ejemplo «Cuenta común», identifica al destinatario. No necesitas registrar
su cuenta bancaria. El formulario muestra el reparto entre los adelantos de
esa ficha, el importe que quedará a tu favor y la diferencia que faltará pagar.

- **Más antiguos primero** aplica el pendiente por fecha del pago. En caso de
  empate, utiliza primero el adelanto que se registró antes.
- **Reparto manual** permite escribir la cantidad que se usará de cada gasto.
  Los campos vacíos o a cero excluyen ese gasto. Debe aplicarse al menos un
  adelanto. El total aplicado no puede exceder la cuota ni el saldo de cada gasto.
- Una fecha anterior excluye del reparto los gastos posteriores a esa fecha.
  También se respetan los importes ya aplicados en operaciones posteriores.
  Si el pendiente cambió mientras el formulario estaba abierto, hay que
  revisar el reparto antes de volver a guardar.
- **Consumir presupuesto** empieza desactivado. Al marcarlo se eligen el mes,
  la categoría y, opcionalmente, una subcategoría de gasto. La imputación
  corresponde a toda la cuota, una sola vez. El bloque 6 aplica estos
  importes a las pantallas generales de presupuesto, cierres e informes.

### Registrar el pago de la diferencia

La sección **Aportaciones** de la ficha conserva el reparto, los enlaces a los
gastos originales y los pagos efectuados. El botón **Registrar el pago de la
diferencia** aparece si queda dinero por aportar. Puedes dejarlo pendiente o
registrar uno o varios pagos reales. Selecciona la cuenta, el importe y la fecha,
y confirma que el dinero ya ha salido. La fecha no puede preceder a la aportación
ni al saldo inicial de la cuenta.

Si la cuota es de 100 € y se compensan 80 €, la cuenta mantiene su saldo.
Un primer pago de 7,50 € deja 12,50 € pendientes. El segundo pago de 12,50 €
salda la cuota. Cada pago genera una sola salida bancaria, sin volver a aplicar
los 80 € ni cargar otra vez la cuota al presupuesto.

### Asumir como gasto propio

Esta opción se refiere únicamente al gasto seleccionado. Indica cuánto dejas
de reclamar y confirma el mes, la categoría y la subcategoría si procede. La
cantidad reduce el pendiente y se registra como gasto personal. Se conserva
el pago original sin generar otro movimiento bancario.

### Comprobaciones del bloque 5

- Las [pruebas de Laravel](web/tests/Feature/AdvanceSettlementTest.php) en MySQL
  temporal cubren reparto, retroactividad, permisos, aislamiento, categorías,
  pagos parciales, duplicados, formularios desactualizados y saldos.
  La suite completa superó 214 pruebas con 2.540 comprobaciones.
- En Edge se probaron los formularios entre 360 y 1.440 px, incluidos el tema
  oscuro, el cambio de subcategorías, la selección manual y los enlaces entre
  gastos, aportaciones y pagos. Se reprodujeron los ejemplos de 120 € y 80 €
  con una cuota de 100 €, y se asumieron 25 € del antivirus de 55 €.
- El [registro](web/app/Actions/Advances/SettleAdvance.php) utiliza las tablas
  del bloque 1. Las comprobaciones se hicieron con datos ficticios.

## Bloque 6. Presupuestos, cierres, informes y Patrimonio

### Cuánto se ha gastado y cuánto queda

El resumen del proyecto, las tarjetas de **Mis proyectos**, el presupuesto,
los informes y el cierre descuentan la parte propia de los pagos y las
imputaciones del mes. Se aplican también a los límites de categoría y
subcategoría. El calendario conserva el importe del pago en la ficha y usa
la parte propia para el consumo. Una imputación interna no crea un evento.

Si compensas 80 € de una cuota de 100 € en enero y marcas **Consumir presupuesto**,
enero registra 100 € de gasto. Al pagar los 20 € restantes en febrero, la cuenta
baja 20 € y el detalle del informe enlaza con la aportación. Febrero no vuelve
a consumir presupuesto por esa cuota. Con la opción desactivada, el consumo
de la cuota es cero en ambos meses.

Si un cierre de diciembre tenía 1.000 € disponibles y ya destinaste 990 € a
ahorro, asumir después 25 € con cargo a diciembre deja 975 € de sobrante.
El cierre avisa de los 15 € de exceso y conserva la transferencia de 990 €.

### Informes mensuales y anuales

**Adelantos y compensaciones** separa los pagos y cobros reales del gasto
personal. El pendiente al cierre parte del saldo inicial, suma los adelantos
y resta los cobros, las compensaciones y la parte asumida por fecha de operación.
El mes de consumo del presupuesto puede ser diferente. El informe anual muestra
el pendiente de cada mes y toma el último saldo para el cierre del año.

En **Ver operaciones e imputaciones** cada fila lleva al gasto o al reparto
de la cuota. Los filtros del pendiente siguen el gasto original, aunque se
cobre en otra cuenta. Los pagos y cobros se filtran por sus propios movimientos.
Las imputaciones internas usan la categoría elegida y el autor que las registró.
Al filtrar por cuenta o etiqueta se excluyen porque carecen de esos datos.
En **Movimientos** aparecen por separado al consultar meses completos.
El CSV sigue exportando únicamente movimientos.

### Patrimonio

Cada participante puede comparar el total con y sin los adelantos pendientes.
**Incluir en mi patrimonio** guarda la elección personal para ese proyecto y
su resumen. Empieza desactivada. Un cobro de 30 € sobre un adelanto de 55 €
deja 25 € por recuperar. Si la opción está activa, los 30 € pasan del pendiente
a la cuenta sin duplicar el patrimonio. La preferencia nunca cambia los saldos.

### Comprobaciones del bloque 6

- Las [pruebas de integración](web/tests/Feature/AdvanceReportingTest.php)
  cubren el cambio de año, el cobro en otra cuenta, los filtros, el reparto,
  las diferencias, los cierres corregidos, el calendario y el aislamiento de
  las preferencias. La suite completa superó 220 pruebas con 2.658 comprobaciones.
- En Edge se verificaron los informes y Patrimonio entre 360 y 1.440 px,
  con el tema oscuro en móvil. Se revisaron la paginación, los enlaces desde
  presupuestos y movimientos, la consulta del cierre y los cambios de preferencia.
- Se usaron datos ficticios en un MySQL temporal con las tablas del bloque 1.
  Este bloque no añade migraciones.

## Bloque 7. Historial y anulaciones

### Revisar una corrección

En **Adelantos → Historial de adelantos** se puede filtrar por persona,
método y estado. Cada operación muestra su fecha, el autor, el reparto y los
movimientos vinculados. Las anuladas conservan el autor y la fecha de la
corrección. Si se retira el adelanto o se purga su movimiento, el historial
conserva los identificadores y los importes del reparto.

Desde el historial o desde la ficha se puede pulsar **Anular operación** o
**Desvincular ingreso**. La pantalla de revisión muestra el efecto sobre la
cuenta, el presupuesto, lo que falta por recuperar y las diferencias por pagar.
**Volver sin cambios** descarta la revisión. Al confirmar, el servidor comprueba
de nuevo el proyecto, los permisos y las cantidades. Si otra persona ha cambiado
el reparto o registrado un pago, será necesario revisar el resultado actualizado.

| Operación | Efecto al confirmar |
|---|---|
| Reembolso nuevo | Retira el abono creado y reabre el importe por recuperar. |
| Ingreso vinculado | Devuelve la parte desvinculada al ingreso ordinario. El saldo bancario y los demás vínculos se conservan. |
| Aportación | Restituye a cada gasto su parte, retira la imputación del mes si la había y elimina la diferencia pendiente de esa cuota. Los pagos independientes siguen en **Pagos conservados**. |
| Pago de diferencia | Revierte solo ese pago. Si la aportación sigue vigente, su diferencia vuelve a aumentar por el mismo importe. |
| Importe asumido | Restituye el pendiente y libera el presupuesto del mes elegido sin modificar la cuenta. |

Por ejemplo, una cuota de 100 € cubierta con 80 € adelantados y 20 € pagados
puede corregirse de dos formas. Si anulas únicamente el pago, vuelves a tener
20 € por pagar. Si anulas únicamente la cuota, recuperas 80 € pendientes de
cobro y la salida real de 20 € sigue en la cuenta sin otro cargo presupuestario.

### Filtros, permisos y papelera

**Movimientos** y **Exportar esta vista CSV** comparten los filtros de persona o
entidad y estado del gasto. La persona incluye sus cobros y pagos vinculados.
El estado se aplica al gasto original y distingue ordinario, pendiente de
compensar, parcialmente compensado y compensado. El desglose de cada gasto en
la ficha separa lo cobrado, lo compensado y lo asumido como propio.

Los [permisos por rol](ROLES_Y_PERMISOS.md) reservan el historial privado a
propietarios, administradores y miembros. Un lector puede filtrar y consultar
el desglose. Para anular se necesita una ficha activa y un proyecto activo.

- Un gasto con compensaciones vigentes queda protegido frente al borrado.
  La edición debe respetar lo compensado, las fechas y las devoluciones del comercio.
- Retirar un gasto sin compensaciones lo excluye del pendiente. Restaurarlo
  dentro de los 30 días recupera el saldo una sola vez. Si la ficha está
  archivada, se mantiene archivada y se muestra el nuevo pendiente.
- Al restaurar una devolución comercial se comprueban la fecha y la parte
  propia disponible, y se usa la cuenta actual del gasto original.
- El abono o pago generado por una operación anulada queda 30 días en la
  papelera. Para volver a registrarlo se usa **Adelantos**. Restaurar el apunte
  por separado dejaría el pendiente sin actualizar.

### Comprobaciones del bloque 7

- Las [pruebas de integración](web/tests/Feature/AdvanceCancellationTest.php)
  cubren las cinco operaciones, los pagos parciales, los vínculos compartidos,
  los cambios posteriores a la revisión, el CSV, el aislamiento y los permisos.
  Incluyen la restauración y la conservación del reparto tras la purga.
  La suite completa superó 228 pruebas con 2.860 comprobaciones.
- En Edge se probaron la revisión con teclado, los filtros, el historial y
  las anulaciones entre 360 y 1.440 px, incluido el tema oscuro en móvil.
  También se editó, retiró y restauró un gasto tras anular sus compensaciones.
- Las pruebas utilizaron datos ficticios en un MySQL temporal. Se reutilizan
  las tablas del bloque 1 sin nuevas migraciones.

## Bloque 8. Aceptación y cierre local

El 15 de diciembre se comprobaron los ocho bloques. La [ficha de aceptación](ACEPTACION_1_5.md)
detalla los casos, las pruebas de concurrencia y de accesibilidad y la comparación
de la instalación desde el DDL con las migraciones de Laravel. La prueba de
actualización utilizó una base temporal con datos ficticios de la 1.4.1.
