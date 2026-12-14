# Mejoras y futuras versiones

**Creado:** 13 de septiembre de 2026
**Estado:** lista de evolución; no implica fecha de entrega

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

## Seguimiento de seguridad

La [revisión de seguridad](FUNCIONES.md#revisión-de-seguridad) de 1.3.3
se realizó en desarrollo local. Los ajustes 1.3.4 a 1.3.8 incluyen correcciones y pruebas de regresión. Queda por comprobar el despliegue en la VM.

## Identidad y transporte

- Mantener el registro abierto por ahora. Incorporar la verificación del correo al registrarse y al cambiar de dirección en una versión futura.
- Aplazar HTTPS hasta la revisión del despliegue. Mantener el acceso limitado a redes de confianza mientras se use HTTP.

## Mejoras candidatas sin versión asignada

### Gestor de inversiones

Pendiente para una versión futura. El alcance y la prioridad se decidirán
antes de implementarlo.

Actualmente, [Patrimonio](PATRIMONIO_1_3_1.md) calcula el capital registrado
en cada cuenta de inversión a partir del saldo inicial, las aportaciones y las
retiradas. El gestor permitirá seguir la cartera de cada proyecto y distinguir
el capital aportado, el valor actual y el rendimiento.

Como ejemplo, si se aportan 1.000 € y la cartera pasa a valer 1.120 € sin otras
operaciones, el gestor mostraría una ganancia de 120 €. Al integrar la valoración
en Patrimonio, esa cartera contaría una sola vez por 1.120 €. La variación de
valor tampoco consumiría presupuesto ni generaría un ingreso en efectivo.

Queda por decidir qué activos admitir, cómo registrar compras, ventas,
dividendos y comisiones, qué evolución histórica mostrar y si las valoraciones
se introducirán a mano o se podrán actualizar mediante cotizaciones externas.

### Otras mejoras

- Avisos de facturas y vencimientos.
- Importación CSV mediante plantilla propia y detección de duplicados.
- Categorización automática siempre modificable.
- División de gastos, cálculo de deudas y liquidaciones entre miembros.
- Estudiar los adelantos y reembolsos parciales, incluida la compensación de
  una aportación pendiente cuando no hay un nuevo movimiento de dinero.
- Conexión y sincronización bancaria automática.
- Fotografías de recibos y reconocimiento OCR.
- Varias monedas y conversión de divisas.
- Conciliación bancaria.
- Predicciones y proyecciones financieras.
- Informes PDF y Excel.
- Notificaciones por correo, navegador o móvil.
- Aplicación instalable y funcionamiento sin conexión.
- API, webhooks e integraciones externas.
- Otros permisos personalizados más allá de la revisión de roles de la serie 1.3.
- Aprobación de gastos.
- Funciones fiscales y gestión de suscripciones.

## Versión 2.0.0 planificada — Seguridad y despliegue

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

La versión 2.0.0 sigue reservada para seguridad y despliegue. Las mejoras
candidatas anteriores mantienen su propia planificación.

## Normas de esta lista

- Una mejora no entra en una versión hasta definir requisitos y criterios de
  aceptación.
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
| 14-12-2026 | Se aprueban las 12 decisiones de la 1.4.1 y se comprueba SweetAlert2 en desarrollo local. | Unificar confirmaciones y avisos conservando visibles los mensajes que requieren atención. |
