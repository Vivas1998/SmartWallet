# SmartWallet

**Nombre:** SmartWallet, definitivo
**Año objetivo:** 2026; adelantado respecto a la planificación inicial de 2027
**Versión:** 1.9.0
**Estado:** versión del repositorio comprobada en desarrollo local. La actualización del servidor se realiza por separado.

Antes de actualizar un volumen existente, consulta la [configuración privada](SEGURIDAD_LOCAL.md).
**Fecha de cierre de 1.1:** 23 de septiembre de 2026
**Fecha de cierre de 1.2:** 24 de septiembre de 2026
**Inicio de la preparación:** 13 de septiembre de 2026
**Fecha máxima de la versión 1.0:** 31 de diciembre de 2026
**Presupuesto de desarrollo:** 0 €

## Novedades de 1.9.0

En cada proyecto puedes [personalizar el resumen](#personalización-patrimonio-y-simulación),
consultar el patrimonio en fechas anteriores y comparar hasta tres escenarios
privados. Las simulaciones conservan los saldos y presupuestos reales.

Consulta la [actualización desde 1.8.0](INSTALACION_LOCAL.md#actualizar-a-190-con-datos-existentes)
y las [pruebas de aceptación](ACEPTACION_1_9.md).

## Novedades de 1.8.0

En **Informes** puedes comparar periodos hasta el mismo día, averiguar qué
compras explican la variación del gasto y consultar diez indicadores con
objetivos personales. **Saldo y presupuesto** explica por qué una salida
de tu cuenta puede dejar intacto tu presupuesto.

Consulta la [guía de estadísticas](#estadísticas-en-informes) y la
[actualización a la 1.8.0](INSTALACION_LOCAL.md#estadísticas-de-la-180).

## Novedades de 1.7.1

En **Movimientos → Entre proyectos** puedes [reembolsar varios adelantos con una sola transferencia](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171).
Si ya registraste el envío, elige **Vincular a adelantos**. Puedes cargarlo al
presupuesto de origen y repartirlo entre los gastos de una ficha de destino.
Las transferencias ordinarias mantienen su comportamiento.

## Novedades de 1.7.0

En **Presupuesto** puedes reservar cada mes parte del importe de un seguro
o planificar un viaje con su propio límite. El resumen distingue lo pagado
en la cuenta de lo consumido en el presupuesto.

- **Fondos** permite definir cuotas, consultar el historial y pasar saldo
  al ciclo siguiente. El planificador recupera las cuotas pendientes al arrancar.
- **Eventos y viajes** reúne las compras de un evento, incluidos los billetes
  comprados antes del viaje. Puedes asignar los gastos en lote.
- **Cierre mensual** permite reservar el sobrante para un fondo o transferir
  dinero a ahorro e inversión. Los tres destinos comparten el saldo disponible.
- **Movimientos e informes** permiten filtrar por fondo y evento. El CSV
  incluye la cobertura y las devoluciones. El calendario conserva las reglas
  de visibilidad que hayas elegido.

Consulta los [ejemplos de cálculo](REQUISITOS_1_7.md#ejemplos-y-reglas-de-cálculo)
y la [aceptación local](ACEPTACION_1_7.md).

## Novedades de 1.6.0

En **Movimientos** puedes preparar una compra frecuente, dejarla a medias y
corregir varias compras a la vez. Cada participante tiene sus propios favoritos,
borradores y filtros en cada proyecto.

- **Favoritos** permite guardar una plantilla con importe fijo o variable. Al
  usarla, verás el saldo previsto antes de confirmar la operación.
- **Guardar borrador** conserva el trabajo aunque falte el importe. Retómalo
  desde **Borradores**. Solo al confirmarlo se registra en cuentas e informes.
- **Guardar filtro** conserva los criterios de búsqueda. Abre **Mis filtros**
  para volver a consultar un intervalo fijo o los últimos 30 días.
- **Seleccionar → Editar selección → Revisar cambios** permite comparar hasta
  30 movimientos de la página actual. Comprueba los posibles duplicados y pulsa
  **Confirmar cambios**. Si los datos cambian, utiliza **Actualizar revisión**.
  Tras guardar, **Ver lote en Auditoría** muestra cada corrección.

Consulta el [ejemplo completo](REQUISITOS_1_6.md#un-ejemplo-de-uso) y las
[pruebas de aceptación](ACEPTACION_1_6.md). Si ya tienes datos, sigue la
[actualización incremental](INSTALACION_LOCAL.md#actualizar-a-170-con-datos-existentes).
El DDL se reserva para bases vacías.

## Ajuste de 1.5.1

En **Movimientos**, debajo del importe aparece el saldo que tenía la cuenta
justo después de cada operación. Si tenías 100 € en Efectivo y gastaste 8 €,
verás **−8,00 €** y debajo **Saldo 92,00 €**.

Los filtros y el cambio de página conservan el saldo histórico completo. Los
movimientos del mismo día siguen el orden de registro. Si corriges un movimiento
anterior, los saldos posteriores se actualizan al consultar el listado.
Las transferencias internas muestran ambas cuentas. Entre proyectos solo se
muestra el saldo local. En las tarjetas verás la deuda o el importe a favor.

La 1.5.1 mantiene las 23 migraciones de la 1.5.0. Consulta el
[registro del ajuste](CHANGELOG.md#151--2026-12-15) y la
[prueba con 100.000 movimientos](PRUEBAS_RENDIMIENTO.md#saldo-tras-cada-movimiento-en-151).

## Novedades de 1.5.0

Al crear o editar un gasto, marca **He adelantado dinero** e indica la persona
o entidad y cuánto esperas recuperar. El pago completo sale de tu cuenta.
Solo tu parte consume presupuesto. Puedes corregir también compras de otros meses.

En **Finanzas → Adelantos**, abre la ficha y pulsa **Compensar**. Puedes
registrar un reembolso, vincular un ingreso ya registrado, descontar una
aportación a la cuenta común o asumir una parte como gasto propio. Si adelantaste
80 € para una cuota de 100 €, los 20 € restantes salen de la cuenta cuando
registres su pago. En **Patrimonio** puedes incluir los adelantos pendientes
solo en tu vista del proyecto.

Consulta los [ejemplos con importes](REQUISITOS_1_5.md#casos-de-uso-y-resultados-esperados)
y los [resultados de aceptación](ACEPTACION_1_5.md). Para actualizar, conserva
el volumen y los dos archivos de entorno. La [guía de actualización](INSTALACION_EN_OTRO_EQUIPO.md#7-actualizar-smartwallet-en-ese-equipo)
explica cómo aplicar la migración que añade las cinco tablas de adelantos.

## Novedades de 1.4.1

Las confirmaciones de [SweetAlert2](FUTURAS_VERSIONES.md#alertas-y-confirmaciones-con-sweetalert2)
identifican el elemento afectado y explican las consecuencias. **Cancelar**
recibe el foco inicial. Las operaciones correctas muestran un aviso de cuatro
segundos sin importes. Los errores y los avisos que requieren revisión
permanecen en la página.

SweetAlert2 se sirve con los recursos locales de la aplicación. La actualización
de 1.4.0 a 1.4.1 conservó la estructura de MySQL.

## Novedades de 1.4.0

El menú permanece visible en escritorio y se despliega desde la cabecera en
móvil. En **Organización → Categorías**, los propietarios y administradores
pueden arrastrar elementos o usar las flechas y pulsar **Guardar orden** una
sola vez. Consulta el [registro de cambios](CHANGELOG.md#140--2026-12-08).

El paso desde 1.3.8 conserva el esquema y los datos de MySQL.

## Criterio de versionado

SmartWallet sigue la [política común de control de versiones de las aplicaciones
web](../../CONTROL_DE_VERSIONES.md).

- `x.0.0`: versiones grandes, completas y estables.
- `x.x.0`: mejoras funcionales sobre una versión estable.
- `x.x.x`: correcciones pequeñas, archivos auxiliares y ajustes que no añaden
  funciones nuevas.

Así, `1.0.0` identifica la primera versión completamente utilizable, `1.1.0` la
incorporación del calendario y `1.1.1` la entrega correctiva de la DDL.

## Objetivo

Crear una aplicación web privada, fiable y amigable para controlar gastos,
ingresos y presupuestos dentro de varios proyectos financieros independientes.
Un mismo usuario podrá separar, por ejemplo, la economía familiar de sus finanzas
personales y colaborar con otros miembros únicamente en los proyectos compartidos.

## Alcance inicial confirmado

- Todo el contenido de la aplicación exige iniciar sesión.
- Cada usuario puede crear y utilizar varios proyectos financieros independientes.
- Los proyectos pueden representar ámbitos familiares, personales u otros usos.
- Los proyectos admiten miembros y deben mantener sus datos aislados entre sí.
- El [rol de cada participante](ROLES_Y_PERMISOS.md) determina qué puede
  consultar, registrar y administrar en cada proyecto.
- La aplicación registra gastos, ingresos, cuentas, transferencias, devoluciones,
  presupuestos mensuales compartidos y objetivos de ahorro.
- Las aportaciones a inversiones se registran como transferencias a una cuenta
  externa de solo aportaciones, sin confundirse con gastos, ingresos o valor de
  cartera.
- Cada proyecto tiene un saldo presupuestario mensual común: sus gastos reducen
  el importe disponible sin repartirlo entre los miembros.
- Incluye movimientos recurrentes, exportación CSV y varias etiquetas por
  movimiento.
- Incluye un calendario financiero selectivo con planificaciones puntuales,
  recurrencias proyectadas y movimientos manuales elegidos expresamente.
- Cada proyecto recibe categorías y subcategorías iniciales y puede adaptar su
  catálogo sin afectar a otros proyectos.
- El panel ofrece resúmenes mensuales y anuales para explicar dónde se gasta el
  dinero, conservar todos los años y comparar periodos.
- En escritorio, el resumen mensual ofrece tres indicadores inmediatos y
  diferenciados para ingresos, gastos y presupuesto disponible.
- Los proyectos se archivan y los movimientos eliminados pasan a una papelera
  recuperable.
- La interfaz será amigable y tomará TaskFlow como referencia visual, con identidad
  y colores propios.
- La información financiera personal tendrá protección reforzada.

SmartWallet es el nombre definitivo. La base 1.0, el calendario de 1.1 y las
mejoras de interfaz y presupuestos de 1.2 están publicadas para uso local.

## Tecnologías confirmadas

- PHP 8.5 y Laravel 13 con MVC y vistas Blade.
- CSS organizado con BEM.
- JavaScript vanilla con bibliotecas de terceros permitidas y documentadas.
- MySQL 8.4 LTS como motor de base de datos.
- Vite para los recursos web.
- Docker Compose con contenedores propios e independientes de TaskFlow.

## Dependencias

- Lecciones e infraestructura común de [TaskFlow](../2026-taskflow/README.md).
- Base de datos propia sobre el patrón de [bases de datos web](../../infraestructura/2026-bases-de-datos/README.md).

## Entorno local

SmartWallet utiliza dos bases completamente separadas:

- smartwallet: base de desarrollo con volumen persistente. Aquí se conservarán los
  datos introducidos desde la aplicación.
- smartwallet_test: base exclusiva para pruebas automáticas. Solo se inicia bajo
  demanda, usa memoria temporal y se detiene al terminar.

El entorno normal se instala o inicia desde esta carpeta ejecutando
`.\scripts\start.ps1`. La aplicación quedará en <http://localhost:8010> y
Mailpit en <http://localhost:8026>. El script espera a que Laravel, Vite y MySQL
estén preparados antes de dar el arranque por finalizado.

Una instalación totalmente nueva también puede crear rápidamente la estructura
mediante `.\scripts\init-database-from-ddl.ps1`. El DDL consolidado reproduce el
esquema completo del desarrollo actual y se niega a ejecutarse sobre una base
con tablas.

La guía completa de primera instalación, persistencia, puertos y diagnóstico está
en [Instalación local](INSTALACION_LOCAL.md). La preparación de Windows, traslado
del código y migración opcional de datos a otra máquina están en
[Instalación en otro equipo](INSTALACION_EN_OTRO_EQUIPO.md).

Las pruebas se ejecutan con `.\scripts\test.ps1`. El lanzador y PHPUnit
comprueban que el entorno sea `testing` y que el nombre de la base termine en
`_test`. Si no se cumplen ambas condiciones, cancelan la ejecución antes de
modificar datos.

## Estadísticas en Informes

En **Informes → Comparar** puedes usar [comparaciones parciales, medias e
intervalos personalizados](REQUISITOS_1_8.md#bloque-2-comparaciones-entre-periodos).
En **[Análisis del gasto](REQUISITOS_1_8.md#bloque-3-análisis-del-gasto)** puedes comparar categorías y distinguir
cuánto varía el gasto por el número de compras y cuánto por el importe medio.
Pulsa una cifra subrayada de cualquiera de esas dos pestañas para consultar
el [detalle de las operaciones](REQUISITOS_1_8.md#bloque-4-explicaciones-y-detalle-de-importes)
que la justifican.

En **[Indicadores](REQUISITOS_1_8.md#bloque-5-indicadores-financieros)** elige una de las diez tarjetas para ver
cómo se calcula y cómo ha cambiado cada mes. En **Mis objetivos y preferencias**
puedes definir mínimos o máximos, marcar gastos fijos y elegir las cuentas
que se usan para calcular cuántos meses de gastos puedes cubrir.

En **[Saldo y presupuesto](REQUISITOS_1_8.md#bloque-6-saldo-y-presupuesto)** selecciona las cuentas y la fecha de
corte para comprobar por qué ha cambiado tu saldo y cuánto presupuesto
has consumido. Pulsa una fila para consultar las operaciones correspondientes.

Puedes [explorar las gráficas](REQUISITOS_1_8.md#bloque-7-gráficas-y-navegación)
de **Anual** e **Indicadores** mes a mes. Pulsa una columna de la
gráfica o usa las flechas y abre el nombre del mes para ver su detalle.
«Ver tabla de datos» lleva a los importes exactos. En Mensual, Anual,
Comparar y Análisis del gasto puedes quitar un filtro con la × de su nombre.

El [informe de aceptación](ACEPTACION_1_8.md) recoge las pruebas funcionales,
la comprobación del DDL y la [medición con 100.000 movimientos](PRUEBAS_RENDIMIENTO.md#estadísticas-en-180).
Para actualizar desde 1.7.1, consulta las [instrucciones de migración](INSTALACION_LOCAL.md#estadísticas-de-la-180).

## Personalización, patrimonio y simulación

La [1.9.0](REQUISITOS_1_9.md) añade la [migración 30](INSTALACION_LOCAL.md#planificación-de-la-190).
En un proyecto activo abre **Resumen → Personalizar resumen** para
[ordenar, ocultar o ajustar los bloques](REQUISITOS_1_9.md#bloque-2-personalización-del-resumen).
La vista previa se actualiza al editar. Guarda los cambios para aplicarlos
solo a tu resumen de ese proyecto. Elige entre [doce tarjetas](REQUISITOS_1_9.md#bloque-3-tarjetas-del-resumen),
incluidos los pagos de los próximos 30 días y una selección personal de
los indicadores de Informes.

En [Patrimonio → Evolución](REQUISITOS_1_9.md#bloque-5-evolución-del-patrimonio)
elige el intervalo y la frecuencia de los cierres. Selecciona un punto de la
gráfica, el máximo o el mínimo para ver las cuentas, los créditos y las
variaciones del mes y del año. La tabla permite consultar las mismas fechas.

En [Finanzas → Simulador](REQUISITOS_1_9.md#bloque-7-simulador-de-escenarios)
crea un escenario de 1 a 120 meses. Usa el historial o introduce tus importes
mensuales, añade cambios y pulsa **Calcular vista previa**. Guarda una alternativa
y duplícala para probar otras condiciones. Selecciona hasta tres escenarios
para comparar el ahorro, el saldo y el disponible por mes y por año. Los
escenarios son privados y dejan intactas las finanzas reales.

## Implementado hasta ahora

Están disponibles la [gestión de créditos y amortizaciones](CREDITOS_1_3.md),
la [calculadora de patrimonio](PATRIMONIO_1_3_1.md) y las
[transferencias entre proyectos](TRANSFERENCIAS_ENTRE_PROYECTOS.md).
La versión 1.3.3 incorpora los [cuatro roles](ROLES_Y_PERMISOS.md).
Los ajustes 1.3.4 a 1.3.8 refuerzan el acceso, el historial y el aislamiento local. Consulta la [guía de actualización](SEGURIDAD_LOCAL.md) y las [comprobaciones pendientes en el servidor](FUNCIONES.md#revisión-de-seguridad).

- Registro, inicio y cierre de sesión, recordatorio de sesión y recuperación de
  contraseña sin revelar si una cuenta existe.
- Correo normalizado y único, contraseña mínima de 12 caracteres y limitación de
  intentos en las rutas de acceso.
- Perfil personal con iniciales, edición del nombre, cambio de correo protegido
  por la contraseña actual y cambio de contraseña con invalidación de enlaces de
  recuperación pendientes.
- Consulta de sesiones recientes con dispositivo, dirección IP y última
  actividad, revocación individual o conjunta y protección de la sesión actual.
- Opción al cambiar la contraseña para conservar o cerrar el resto de sesiones,
  además de renovación de los accesos recordados.
- Sesiones de servidor cifradas, cookie `HttpOnly` con `SameSite=Strict`, CSP,
  cabeceras defensivas y prohibición de caché en páginas financieras.
- Limitación de intentos en acceso, registro y recuperación, incluido el envío
  final de una nueva contraseña.
- Creación y listado de proyectos aislados entre sí.
- Asistente de creación en cuatro pasos —identidad, cuenta principal,
  presupuesto inicial y revisión— que conserva los datos entre pasos y no guarda
  nada hasta la confirmación final.
- Creación conjunta y atómica del proyecto, su cuenta principal, la plantilla de
  presupuesto y el presupuesto del mes en curso, evitando datos parciales si la
  validación falla.
- Portada `Mis proyectos` con identidad, miembros, rol y última actividad por
  proyecto, además de una actividad reciente común que identifica siempre el
  proyecto y no mezcla importes.
- Tarjeta equilibrada por proyecto con presupuesto disponible, barra de
  progreso, gasto neto y porcentaje del mes actual, sin mezclar importes ni
  crear meses implícitamente al consultar proyectos archivados.
- Selector visible dentro de cada proyecto para cambiar directamente entre los
  espacios accesibles, conservando color, icono y estado archivado.
- Alta automática del creador como propietario y de una cuenta principal con su
  saldo inicial exacto en céntimos.
- Incorporación por correo de cuentas existentes, cambios de rol y retirada de
  acceso conservando la relación histórica.
- Protección del propietario creador, administración delegada y acceso de solo lectura.
- Configuración de proyecto con edición de nombre, descripción, color e icono
  reservada al propietario y a los administradores, resumen estructural y datos regionales de 1.0
  visibles en modo de consulta.
- Archivado reversible del proyecto completo: conserva datos, informes y
  exportaciones en solo lectura, bloquea cualquier modificación y permite que el
  propietario o un administrador lo reactive sin perder información.
- Las recurrencias esperan mientras el proyecto está archivado y recuperan sus
  apariciones vencidas tras reactivarlo; consultar un archivo no genera nuevos
  presupuestos ni modifica avisos.
- Catálogo independiente de 103 categorías y subcategorías iniciales por proyecto.
- Creación, edición, ordenación, archivado y reactivación de categorías con color
  e icono personalizables.
- Selectores dependientes que impiden mezclar categorías de gastos e ingresos o
  crear más de dos niveles.
- Presupuesto mensual común, editable por el propietario y los administradores, con límite total y
  límites opcionales en categorías principales.
- Límites opcionales por subcategoría con consumo jerárquico, devoluciones,
  importes sin asignar, copia mensual y conservación histórica de categorías
  archivadas.
- Plantillas de presupuesto con aplicación solo al mes elegido o al mes actual y
  los siguientes, sin arrastrar sobrantes.
- Cierre mensual no bloqueante con presupuesto inicial, gasto neto, sobrante,
  ingresos, balance y saldos reales de las cuentas al último día del mes.
- Acción opcional `Destinar sobrante`, reservada al propietario y a los administradores, mediante una
  transferencia real hacia ahorro o inversión y con vínculo opcional a un objetivo.
- Seguimiento separado de cuánto sobró, cuánto se destinó a cada finalidad y cuánto
  continúa disponible, sin alterar el resultado histórico del presupuesto.
- Recalculo del cierre tras correcciones, edición, papelera o restauración, con
  advertencia si el importe destinado termina superando el sobrante corregido.
- Registro manual de gastos e ingresos por todos los miembros, con cuenta,
  categoría, subcategoría, responsable y notas.
- Aviso no bloqueante de posible duplicado cuando coinciden categoría,
  subcategoría, fecha e importe.
- Saldos de cuentas derivados de sus movimientos y tratamiento específico de la
  deuda de tarjeta de crédito.
- Resumen mensual con indicadores circulares de ingresos, gastos y presupuesto
  disponible, además de últimos movimientos.
- Listado mensual con filtros por tipo, cuenta, categoría, miembro y concepto.
- Edición de cualquier movimiento por el propietario, administradores y miembros, con recálculo
  inmediato de sus apuntes y datos mensuales.
- Transferencias entre cuentas, pagos de tarjeta y aportaciones o retiradas de la
  cuenta externa de inversión sin alterar ingresos, gastos ni presupuesto.
- Devoluciones parciales vinculadas al gasto original, con control para que su
  suma nunca lo supere y cálculo de gasto neto.
- El panel muestra las cuentas activas. En `Cuentas`, el botón
  `Mostrar cuentas archivadas` aparece cuando hay alguna. El propietario y los administradores
  pueden reactivarlas con su historial. El resumen separa liquidez, ahorro,
  capital aportado y deuda de tarjetas.
- Papelera recuperable durante 30 días; los movimientos retirados dejan de afectar
  los cálculos y el programador los elimina definitivamente al vencer el plazo.
- Auditoría inalterable desde la interfaz para proyectos, movimientos,
  presupuestos, cuentas y miembros, con autor y valores anteriores y posteriores.
- Series recurrentes diarias, semanales, mensuales y anuales para gastos,
  ingresos, transferencias y aportaciones a inversión, con fecha final opcional.
- Generación idempotente por serie y fecha, recuperación de todas las apariciones
  vencidas al arrancar y aviso revisable con su detalle.
- Edición independiente de una aparición, edición del futuro de una serie, pausa,
  reanudación y omisión explícita del siguiente movimiento.
- Calendario financiero selectivo que proyecta recurrencias, muestra todas las
  planificaciones con vencimiento y solo incorpora otros movimientos cuando se
  activa expresamente `Mostrar en el calendario`.
- Planificaciones puntuales que no alteran cuentas, presupuestos ni informes
  hasta registrarse como realizadas, conservando vencimiento, fecha real y
  puntualidad.
- Cuadrícula mensual con detalle diario en escritorio, agenda cronológica en
  móvil, navegación entre meses y filtros por estado, tipo, cuenta, categoría y
  miembro.
- Resumen del calendario con gasto real, pendientes, ingresos previstos y
  presupuesto disponible real y estimado, sin ampliar el límite con ingresos.
- Objetivos vinculados a cuentas de ahorro o inversión, con fecha opcional,
  progreso superior al 100 % y conservación histórica al archivarlos.
- Aportaciones y retiradas mediante transferencias reales; el progreso no toma
  automáticamente todo el saldo de la cuenta y se actualiza al editar, retirar o
  restaurar el movimiento vinculado.
- Varias etiquetas por movimiento y serie recurrente, con creación disponible
  para todos los miembros y administración, archivado y fusión por el propietario y los administradores.
- Hasta diez campos personalizados activos por proyecto, de texto, número,
  fecha o sí/no, integrados en movimientos, planificaciones, recurrencias,
  filtros, CSV y auditoría.
- Cinco campos opcionales de ejemplo en cada proyecto para mostrar su uso sin
  imponer valores iniciales.
- Filtro por etiqueta en el historial y conservación de etiquetas archivadas en
  los movimientos antiguos sin permitir utilizarlas en operaciones nuevas.
- Exportación CSV para el propietario, administradores y miembros, con
  opción de exportar todo el proyecto o la vista mensual filtrada,
  formato español, UTF-8 compatible con Excel y protección frente a fórmulas.
- Exportación separada de la papelera reservada al propietario y a los administradores.
  La exportación normal excluye los movimientos retirados.
- Informes independientes `Mensual`, `Anual` y `Comparar`, recalculados desde los
  movimientos activos y accesibles para todos los miembros del proyecto.
- Resumen mensual con presupuesto, gasto neto, devoluciones, ingresos, balance,
  saldo presupuestario, categorías principales y comparación automática con el
  mes anterior y el mismo mes del año previo.
- Informe anual con los doce meses, evolución de ingresos y gastos, clasificación
  por categorías y separación visible entre resultados reales y planificación
  futura del año en curso.
- Evolución y totales separados para transferencias, ahorro e inversión, evitando
  que estas operaciones se confundan con ingresos o gastos de consumo.
- Comparación visual y numérica de hasta cinco meses o años, con variación respecto
  al primer periodo, desglose por categorías y filtros por cuenta, categoría,
  miembro y etiqueta.
- Acceso desde periodos y categorías al historial de movimientos correspondiente,
  incluido el filtrado por intervalos exactos de fechas para años completos.
- Interfaz BEM adaptable desde 360 px y recursos servidos correctamente desde el
  entorno Docker.
- Temas automático, claro y oscuro guardados por usuario y aplicados a toda la
  interfaz, incluidas las páginas públicas.
- Auditoría de 18 pantallas públicas y privadas en móvil, tableta y escritorio,
  sin desbordamientos globales ni errores estructurales de accesibilidad.
- Navegación completa por teclado con foco visible y enlace para saltar al
  contenido principal, además de estado activo accesible en menús e informes.
- Indicadores de progreso de presupuestos y objetivos con semántica accesible y
  paleta corregida para mantener contraste AA.
- Movimientos avanzados comprobados a 360, 768 y 1.440 px, con ambos temas
  y con zoom nativo al 200 % en Chrome.
- Inicio y parada asistidos desde PowerShell, con comprobaciones de salud para
  Laravel, Vite y MySQL y conservación explícita del volumen de desarrollo.
- Instalación limpia documentada, sin usuarios ficticios, con alta inicial desde
  la aplicación y explicación de puertos, correo local y diagnóstico.
- Recorrido limpio de la serie 1.2 verificado desde una copia sin configuración ni dependencias, con
  clave propia, 19 migraciones, cero usuarios iniciales y persistencia correcta
  después de detener y volver a iniciar todos los servicios.
- Separación documentada y verificable entre la base persistente `smartwallet` y la
  base temporal `smartwallet_test`.
- Rutas privadas de almacenamiento desactivadas mientras 1.0 no admita archivos,
  reduciendo la superficie expuesta.
- Revisión de permisos, recursos anidados, CSRF, salida HTML, SQL dinámico,
  secretos y exportación CSV, sin defectos críticos conocidos.
- Composer Audit y npm Audit sin vulnerabilidades conocidas en las dependencias
  bloqueadas.
- Banco de rendimiento reproducible y protegido para generar 100.000 movimientos
  únicamente en `smartwallet_test`, con objetivos máximos por recorrido.
- [Trece recorridos con 100.000 movimientos](PRUEBAS_RENDIMIENTO.md#presupuestos-avanzados-en-170).
  Incluyen el saldo histórico, el informe anual, la comparación de cinco años,
  el recorrido para CSV y la revisión y confirmación de 30 gastos.
- Generador de datos de desarrollo compatible con el correo normalizado y con una
  contraseña de demostración que respeta la longitud mínima.
- La [aceptación de la 1.7.0](ACEPTACION_1_7.md) verificó las 27 migraciones,
  la instalación por DDL y la conservación de los registros al actualizar.

## Documentación

- [Requisitos aprobados](REQUISITOS.md)
- [Requisitos de la versión 1.1](REQUISITOS_1_1.md)
- [Requisitos de la versión 1.2](REQUISITOS_1_2.md)
- [Adelantos y compensaciones de la versión 1.5.0](REQUISITOS_1_5.md)
- [Movimientos avanzados de la versión 1.6.0](REQUISITOS_1_6.md)
- [Aceptación local de la versión 1.6.0](ACEPTACION_1_6.md)
- [Presupuestos avanzados de la versión 1.7.0](REQUISITOS_1_7.md)
- [Aceptación local de la versión 1.7.0](ACEPTACION_1_7.md)
- [Inventario de funciones](FUNCIONES.md)
- [Experiencia de usuario](EXPERIENCIA_USUARIO.md)
- [Sistema de diseño](SISTEMA_DISENO.md)
- [Modelo de datos propuesto](MODELO_DATOS.md)
- [Arquitectura propuesta](ARQUITECTURA.md)
- [Instalación local](INSTALACION_LOCAL.md)
- [Instalación en otro equipo](INSTALACION_EN_OTRO_EQUIPO.md)
- [Pruebas de rendimiento y escala](PRUEBAS_RENDIMIENTO.md)
- [Pruebas de accesibilidad y aceptación](PRUEBAS_ACCESIBILIDAD.md)
- [Accesibilidad y adaptación del calendario 1.1](PRUEBAS_ACCESIBILIDAD_1_1.md)
- [Accesibilidad y adaptación de 1.2](PRUEBAS_ACCESIBILIDAD_1_2.md)
- [Seguridad y privacidad](SEGURIDAD.md)
- [Matriz de aceptación de 1.0](ACEPTACION_1_0.md)
- [Preparación de la liberación 1.0](LIBERACION_1_0.md)
- [Matriz de aceptación de 1.1](ACEPTACION_1_1.md)
- [Preparación de la liberación 1.1](LIBERACION_1_1.md)
- [Matriz de aceptación de 1.2](ACEPTACION_1_2.md)
- [Preparación de la liberación 1.2](LIBERACION_1_2.md)
- [Aceptación local y comprobación del DDL de 1.5.0](ACEPTACION_1_5.md)
- [Registro de cambios](CHANGELOG.md)
- [Registro de decisiones](DECISIONES.md)
- [Mejoras y futuras versiones](FUTURAS_VERSIONES.md)

Esta ficha se actualizará al cerrar hitos, tras cambios relevantes, cuando se
solicite y antes de la finalización del proyecto.
