# Registro de decisiones de la aplicación de gastos

## Estados

- **Aceptada:** decisión confirmada por el responsable del proyecto.
- **Provisional:** dirección de trabajo que necesita una confirmación posterior.
- **Pendiente:** todavía no se ha elegido una opción.
- **Sustituida:** otra decisión posterior la reemplaza conservando el historial.

## APP-001 — Aplicación autenticada con proyectos financieros

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** todo el contenido requiere inicio de sesión. Cada usuario puede
  crear varios proyectos financieros independientes y añadir miembros a los
  proyectos que quiera compartir.
- **Motivo:** permite separar ámbitos como la economía familiar y las finanzas
  personales sin mezclar datos ni colaboradores.

## APP-002 — Gastos, ingresos y presupuestos como núcleo

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** la aplicación tendrá como funciones nucleares el registro de
  gastos e ingresos y el control de presupuestos dentro de cada proyecto.
- **Motivo:** son las capacidades mínimas necesarias para ofrecer una visión útil
  de la economía de cada ámbito.

## APP-003 — Aplicación familiar privada con cuentas existentes

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** la aplicación será privada para un entorno familiar. Las personas
  crearán su cuenta en una página de registro como la de TaskFlow. Solo podrá
  añadirse a un proyecto una persona que ya tenga cuenta en la aplicación.
- **Motivo:** evita invitaciones externas y limita la colaboración al entorno
  previsto.

## AUT-001 — Acceso local sin verificación de correo

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** no verificar el correo en la versión 1.0. Mantener un identificador
  interno como clave primaria y aplicar una restricción única al correo
  normalizado. Habilitar el registro local mediante configuración, exigir
  contraseñas de al menos 12 caracteres, limitar intentos, controlar sesiones y
  conservar los usuarios sin eliminación definitiva.
- **Motivo:** simplifica el entorno familiar local sin permitir cuentas duplicadas
  ni utilizar un dato modificable como identidad interna.

## APP-004 — Visibilidad y edición completas para los miembros

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** todos los miembros ven toda la información de sus proyectos y
  pueden modificar cualquier movimiento. Los propietarios, además, administran
  el proyecto, sus miembros y los roles.
- **Motivo:** el proyecto constituye un espacio financiero compartido y no una
  suma de registros privados de cada miembro.

## APP-005 — Conservación mediante archivado y papelera

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** los proyectos se archivan y los movimientos eliminados pasan a
  una papelera desde la que pueden restaurarse durante 30 días. La interfaz
  muestra la fecha prevista y después se eliminan automáticamente.
- **Motivo:** protege el historial financiero frente a borrados accidentales.

## APP-006 — Nombre de trabajo inicial

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** sustituida por APP-007.
- **Decisión:** utilizar un nombre de trabajo hasta confirmar el nombre
  definitivo.
- **Motivo:** permite dar identidad al diseño y la documentación sin bloquear el
  avance por una decisión de marca todavía abierta.

## FIN-001 — Alcance financiero ampliado de la versión 1.0

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada salvo los reembolsos entre miembros, pendientes de ratificar.
- **Decisión:** incluir cuentas con saldo inicial, gastos, ingresos,
  transferencias internas, devoluciones, categorías por proyecto, presupuestos
  mensuales, movimientos recurrentes y objetivos de ahorro. Los reembolsos entre
  miembros siguen pendientes de ratificar.
- **Motivo:** la versión 1.0 debe ser utilizable como herramienta financiera local
  completa y quedar después a la espera de mejoras derivadas del uso.

## FIN-002 — Presupuestos mensuales sin arrastre

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** usar mes natural, permitir un límite total y límites por categoría,
  no arrastrar sobrantes, mostrar avisos visuales al 80 % y 100 % y no ampliar el
  presupuesto automáticamente con los ingresos. El presupuesto y su saldo son
  comunes a todos los miembros; cada gasto reduce el disponible global.
- **Motivo:** proporciona un comportamiento comprensible y predecible para la
  primera versión.

## DAT-001 — CSV, categorización y metadatos ampliables

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** sustituida por DAT-002.
- **Decisión:** incluir importación CSV con detección de duplicados, exportación
  CSV, categorización automática siempre modificable, etiquetas y campos
  personalizados.
- **Motivo:** reduce el trabajo de introducción y permite adaptar los movimientos
  a distintas necesidades familiares.

## DAT-002 — Alcance de datos simplificado para la versión 1.0

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** mantener la exportación CSV y las etiquetas múltiples en la
  versión 1.0. Aplazar la importación CSV y la categorización automática. Los
  campos personalizados quedan pendientes de comprender y ratificar.
- **Motivo:** prioriza el registro manual fiable y los informes sin añadir todavía
  flujos complejos de importación y clasificación.

## FIN-003 — Resúmenes mensual y anual

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada; presentación concretada por REP-001.
- **Decisión:** incluir un resumen mensual del presupuesto, los gastos y su saldo,
  además de un resumen anual para analizar cuánto y dónde se gasta.
- **Motivo:** conocer el destino del dinero es el objetivo principal del producto.

## REP-001 — Informes comparables con acceso al detalle

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** comparar cada mes con el anterior y el equivalente del año previo;
  admitir hasta cinco periodos en gráficos; utilizar barras, líneas y ranking de
  categorías; mantener tablas completas y permitir abrir desde cada dato sus
  movimientos filtrados. Separar devoluciones, transferencias, ahorro e inversión
  y distinguir resultados reales de planificación futura.
- **Motivo:** facilita detectar cambios y explicar su origen sin mezclar conceptos
  financieros diferentes.

## DAT-005 — Exportación para Excel y auditoría inalterable

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** exportar el proyecto completo o la selección filtrada en CSV con
  formato español y UTF-8 compatible con Excel. Excluir la papelera de la salida
  normal y permitir a propietarios exportarla aparte. Conservar la auditoría de
  forma indefinida, filtrable e inalterable desde la aplicación.
- **Motivo:** ofrece portabilidad práctica y trazabilidad sin mezclar registros
  activos con elementos pendientes de eliminación.

## FIN-004 — Movimientos recurrentes

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada; ampliada por FIN-013.
- **Decisión:** admitir frecuencias diaria, semanal, mensual y anual, con final
  opcional y generación automática al llegar la fecha. Permitir editar una sola
  aparición o toda la serie futura e impedir duplicados.
- **Motivo:** automatiza gastos e ingresos previsibles sin perder control sobre
  excepciones concretas.

## FIN-013 — Recurrencias recuperables y objetivos respaldados

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** permitir recurrencias de gastos, ingresos, transferencias y
  aportaciones, con importe habitual editable, pausa, reanudación y omisión de la
  siguiente aparición. Resolver días inexistentes con el último día del mes, sin
  desplazar festivos. Tras un apagado, generar todas las apariciones vencidas que
  falten una sola vez y mostrar un aviso-resumen auditable.
- **Decisión:** vincular cada objetivo de ahorro a una cuenta real del proyecto;
  calcular su progreso con aportaciones y retiradas mediante transferencias;
  permitir superar el 100 %, avisar al vencer la fecha y conservar los objetivos
  archivados en el historial.
- **Motivo:** evita huecos y duplicados tras periodos sin servicio y hace que el
  progreso del ahorro corresponda a movimientos comprobables.

## FIN-005 — Presupuesto compartido sin deudas entre miembros

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada; concreta FIN-001.
- **Decisión:** todos los miembros consumen un único presupuesto mensual del
  proyecto. Se registra quién pagó, pero no se dividen gastos, no se calculan
  deudas y no se registran reembolsos o liquidaciones entre miembros en 1.0.
- **Motivo:** el objetivo principal es conocer dónde se gasta el dinero familiar,
  no saldar cuentas personales.

## FIN-006 — Renovación mensual y exceso de presupuesto

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** copiar al nuevo mes el presupuesto total y los límites por
  categoría anteriores, permitiendo editarlos, pero sin arrastrar el sobrante. Si
  se supera un límite, aceptar el gasto y mostrar el saldo negativo en rojo.
- **Motivo:** facilita la planificación repetida sin ocultar ni bloquear gastos
  reales.

## FIN-007 — Inversión externa de solo aportaciones

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** incluir en 1.0 una cuenta `Inversión externa — solo aportaciones`.
  El dinero enviado se registra como transferencia, reduce la cuenta de origen y
  aumenta el capital aportado, pero no cuenta como gasto, ingreso ni valor actual
  de cartera. Puede vincularse a un objetivo de ahorro.
- **Motivo:** mantiene correctos el flujo de caja y el análisis de consumo sin
  introducir todavía activos, precios, rentabilidad o fiscalidad de inversiones.

## FIN-008 — Historial continuo y comparativas temporales

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** no eliminar ni reiniciar información al cambiar de mes o año.
  Conservar saldos, recurrencias, objetivos e inversiones; crear presupuestos
  mensuales independientes y permitir comparar meses y años dentro del proyecto.
- **Motivo:** SmartWallet debe explicar la evolución financiera a largo plazo sin
  perder el detalle histórico.

## CAT-001 — Catálogo inicial ampliable por proyecto

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** entregar una mayoría de categorías y subcategorías desde el inicio
  y copiar el catálogo a cada proyecto. Cada proyecto puede adaptarlo y crear
  elementos propios sin afectar a los demás. Se adopta el catálogo definido en
  `REQUISITOS.md` para gastos e ingresos.
- **Motivo:** reduce el trabajo inicial sin impedir que los ámbitos familiares o
  personales tengan clasificaciones distintas.

## CAT-002 — Jerarquía, administración y presupuesto de categorías

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** limitar la jerarquía a categoría y subcategoría. Solo los
  propietarios administran el catálogo; ambos niveles admiten color e icono. En
  1.0 los presupuestos solo se asignan a categorías principales y acumulan el
  gasto de sus subcategorías.
- **Motivo:** ofrece detalle suficiente sin complicar la navegación ni los
  presupuestos de la primera versión.

## PER-001 — Propietarios estructurales y miembros colaboradores

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** ambos roles ven todos los datos del proyecto, gestionan cualquier
  movimiento, usan etiquetas, exportan CSV, consultan auditoría y operan la
  papelera. Solo los propietarios administran proyecto, miembros, roles, cuentas,
  categorías, presupuestos, objetivos, plantillas recurrentes y el catálogo de
  etiquetas. Los miembros pueden crear etiquetas, aportar a objetivos y modificar
  una aparición concreta de una recurrencia.
- **Motivo:** separa la administración estructural de la colaboración cotidiana
  sin convertir al miembro en un usuario de solo lectura.

## PER-002 — Propietario creador protegido

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** admitir varios propietarios y permitir que cualquiera de ellos
  ascienda miembros o degrade a otros propietarios. La persona que creó el
  proyecto conserva siempre el rol de propietario y no puede ser degradada ni
  expulsada mientras exista el proyecto.
- **Motivo:** permite compartir la administración sin que otro propietario pueda
  retirar el control al creador original.

## DAT-004 — Aviso de posible movimiento duplicado

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** considerar posible duplicado otro movimiento activo del mismo
  proyecto cuando coincidan exactamente categoría, subcategoría, fecha e importe.
  Mostrar el movimiento encontrado y permitir revisarlo o guardar igualmente. La
  aceptación de un caso no desactiva avisos posteriores.
- **Motivo:** detecta errores probables sin impedir compras legítimas repetidas el
  mismo día.

## FIN-012 — Reglas detalladas de cuentas y movimientos

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** adoptar cuentas corrientes, ahorro, efectivo, tarjeta de crédito e
  inversión externa; saldos iniciales no tratados como ingresos; movimientos
  confirmados; gastos de tarjeta en la compra; pagos y retiradas como
  transferencias; comisiones como gastos separados; devoluciones parciales
  vinculadas; saldos negativos advertidos y cuentas usadas archivables.
- **Motivo:** mantiene saldos y presupuestos coherentes sin introducir
  conciliación bancaria ni estados pendientes en la versión 1.0.

## DAT-003 — Sin campos personalizados en la versión 1.0

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** aplazar los campos personalizados y utilizar categorías,
  etiquetas y notas en la versión 1.0.
- **Motivo:** evita complejidad innecesaria en formularios, filtros y exportación.

## UX-001 — Continuidad visual con TaskFlow e identidad verde

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** reutilizar como referencia la estructura y los patrones de
  interfaz de TaskFlow, con una identidad propia en verde petróleo y menta. La
  versión 1.0 usará tema claro; el modo oscuro se aplaza.
- **Motivo:** mantiene una experiencia familiar entre aplicaciones del homelab
  sin confundir ambos productos.

## UX-002 — Navegación por proyectos y recorridos adaptables

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** abrir en `Mis proyectos`; no mezclar importes; utilizar un selector
  de proyecto y las secciones Resumen, Movimientos, Presupuestos, Cuentas,
  Objetivos, Informes, Miembros y Configuración. Los formularios y listados se
  adaptan a escritorio y móvil, y los informes ofrecen una alternativa numérica a
  cada gráfico.
- **Motivo:** reduce errores de contexto, conserva la claridad en pantallas
  pequeñas y permite entender los datos sin depender de una visualización.

## UX-003 — Lectura inmediata del estado mensual

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** mostrar en la parte superior o derecha del panel de escritorio tres
  indicadores diferenciados para ingresos, gastos y presupuesto. El indicador de
  presupuesto muestra progreso y saldo restante. Todos se actualizan después de
  crear, modificar, restaurar o retirar un movimiento, con texto e iconos además
  del color.
- **Motivo:** permite comprobar rápidamente cómo avanza el mes sin confundir
  ingresos, consumo y límite presupuestario.

## FIN-009 — Presupuesto habitual con excepciones mensuales

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada; precisa FIN-006.
- **Decisión:** el presupuesto se puede editar en cualquier mes. Al modificarlo,
  el propietario elige entre aplicar el cambio solo al mes seleccionado o cambiar
  el valor habitual desde ese mes en adelante. Un cambio excepcional, como el de
  Navidad, no se copia automáticamente a enero.
- **Motivo:** evita repetir la configuración normal sin convertir una necesidad
  estacional en el nuevo presupuesto permanente.

## FIN-010 — Pagas extraordinarias sin ampliación automática

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** registrar las pagas extraordinarias como ingresos de trabajo. El
  importe aumenta la cuenta y el balance del mes, pero no el presupuesto. El
  usuario puede conservarlo, transferirlo o modificar expresamente uno o varios
  presupuestos.
- **Motivo:** evita que recibir más dinero autorice gasto adicional de manera
  involuntaria y mantiene separados ingresos y planificación.

## FIN-011 — Asignación del sobrante mediante transferencias

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** ofrecer un resumen al terminar el mes, sin bloquearlo, y permitir
  destinar parte o todo el presupuesto no consumido a ahorro o inversión. La
  asignación crea una transferencia desde una cuenta, puede vincularse a un
  objetivo y no altera ingresos, gastos ni el sobrante histórico.
- **Motivo:** permite actuar sobre el ahorro planificado sin falsear el consumo ni
  confundir el presupuesto con el saldo bancario.

## UX-004 — Actualización automática entre miembros

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** reflejar inmediatamente las operaciones de la sesión actual y
  consultar automáticamente las de otros miembros para mostrarlas en un máximo
  orientativo de 15 segundos, sin recargar manualmente.
- **Motivo:** ofrece una sensación de información actualizada para el uso familiar
  sin añadir la complejidad de comunicación permanente en tiempo real.

## UX-005 — Sistema visual financiero derivado de TaskFlow

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** conservar la estructura, medidas, adaptación, radios y densidad de
  TaskFlow con una identidad verde petróleo y menta. Situar tres indicadores en
  la parte superior, utilizar una paleta semántica acompañada por iconos y texto,
  incorporar ocultación local de importes y mantener animaciones accesibles.
- **Motivo:** aprovecha una interfaz conocida, diferencia SmartWallet y permite leer
  el estado mensual de un vistazo sin depender únicamente del color.

## UX-006 — Resumen mensual como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar el primer esquema adaptable del resumen mensual como base
  para las demás pantallas, manteniendo abierta la posibilidad de pequeños
  ajustes durante su revisión y el uso real.
- **Motivo:** la composición propuesta encaja con la dirección esperada y permite
  avanzar sin considerar todavía inmutable cada detalle visual.

## UX-007 — Acceso, registro y selección de proyecto como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base el esquema adaptable de acceso, creación de
  cuenta y `Mis proyectos`, con la misma identidad visual del resumen mensual.
  Las tarjetas de proyecto muestran contexto y actividad, pero no mezclan ni
  anticipan importes financieros en la versión 1.0.
- **Motivo:** el recorrido aprobado mantiene continuidad con TaskFlow, separa con
  claridad la autenticación de la información financiera y permite elegir el
  proyecto antes de acceder a sus datos.

## UX-008 — Movimientos y aviso de duplicado como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de movimientos, con sus
  filtros, formulario lateral, selector dependiente de subcategoría y aviso no
  bloqueante cuando coincidan categoría, subcategoría, fecha e importe.
- **Motivo:** el recorrido aprobado permite registrar y localizar operaciones con
  rapidez, evitando falsos bloqueos cuando dos compras legítimas son iguales.

## UX-009 — Presupuesto mensual y cierre como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de presupuestos, con
  límite global, consumo por categorías principales, elección entre excepción
  mensual y nuevo valor habitual, y cierre que permite destinar el sobrante
  mediante una transferencia real.
- **Motivo:** la pantalla aprobada mantiene separados presupuesto, gasto, saldo de
  las cuentas y ahorro, y hace visible el efecto de cada cambio antes de aplicarlo.

## UX-010 — Cuentas y transferencias como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de cuentas, con resumen
  separado de liquidez, ahorro, capital aportado y deuda de tarjetas; creación de
  cuentas con saldo inicial fechado y transferencias que actualizan ambos saldos
  sin modificar ingresos, gastos ni presupuesto.
- **Motivo:** el recorrido aprobado explica las diferencias entre tipos de cuenta
  y evita contabilizar dos veces pagos de tarjeta, ahorro o inversión.

## UX-011 — Objetivos de ahorro como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de objetivos, con el
  progreso respaldado por aportaciones explícitas, fecha opcional, vinculación a
  una cuenta de ahorro o inversión y posibilidad de superar el 100 %.
- **Motivo:** el recorrido aprobado diferencia con claridad un objetivo del saldo
  total de una cuenta y permite seguir aportaciones y retiradas sin atribuirle
  dinero automáticamente.

## UX-012 — Informes y comparaciones como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de informes, separada en
  vistas mensual, anual y comparativa. Mantener la comparación automática con el
  mes anterior y el mismo mes del año previo, la selección de hasta cinco meses
  o años, el detalle por categorías y las tablas numéricas equivalentes.
- **Motivo:** la pantalla aprobada permite entender la evolución y el destino del
  dinero sin mezclar proyectos ni confundir resultados reales con planificación.

## UX-013 — Miembros y roles como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de miembros, con alta por
  el correo exacto de una cuenta existente, incorporación inicial como miembro,
  cambios posteriores de rol y retirada inmediata del acceso conservando la
  atribución histórica. El propietario creador mantiene un rol protegido.
- **Motivo:** el recorrido aprobado hace visibles los permisos y evita tanto las
  invitaciones a personas sin cuenta como la pérdida accidental del propietario
  creador o del historial financiero.

## UX-014 — Configuración, papelera y auditoría como referencia visual

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar como base la pantalla adaptable de configuración, con
  datos regionales fijos para la versión 1.0, papelera con restauración y fecha
  de eliminación a los 30 días, auditoría filtrable e inalterable y archivado
  reversible del proyecto en modo de solo lectura.
- **Motivo:** el recorrido aprobado reúne el mantenimiento sensible del proyecto,
  explica las consecuencias de cada acción y evita la eliminación definitiva de
  proyectos durante la primera versión.

## DAT-006 — Representación financiera y trazabilidad

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** guardar importes como céntimos enteros; reconstruir saldos con
  apuntes de cuenta; versionar el presupuesto habitual y crear copias mensuales;
  recalcular informes sin congelar cierres; conservar valores anteriores y
  posteriores en auditoría; y reactivar una pertenencia anterior siempre con rol
  inicial de miembro.
- **Motivo:** evita redondeos y doble contabilización, mantiene coherencia entre
  saldos e informes y conserva un historial continuo sin recuperar permisos
  elevados accidentalmente.

## TEC-001 — Laravel, BEM y JavaScript vanilla

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada; ampliada por TEC-004.
- **Decisión:** usar Laravel para la aplicación, CSS con metodología BEM y
  JavaScript vanilla para la interacción del navegador. Se permiten bibliotecas
  de terceros y cada incorporación se documentará con su finalidad.
- **Motivo:** elección expresa del responsable y continuidad con conocimientos y
  patrones ya utilizados en TaskFlow.

## TEC-002 — MySQL independiente

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada; ampliada por TEC-004.
- **Decisión:** utilizar MySQL y una base, credenciales y permisos exclusivos para
  esta aplicación y para cada entorno.
- **Motivo:** elección expresa del responsable. Mantiene el requisito común de
  aislamiento aunque no adopta la propuesta anterior de PostgreSQL para la
  infraestructura web.

## TEC-003 — Entorno con Docker

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** ejecutar el proyecto mediante Docker Compose con contenedores
  propios e independientes de TaskFlow para la aplicación, MySQL 8.4 LTS y
  Mailpit, además de una base de pruebas aislada.
- **Motivo:** elección expresa del responsable y necesidad de un entorno
  reproducible.

## OPS-001 — Versión 1.0 completamente funcional en local

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** completar, probar y documentar la versión 1.0 en un entorno local
  con Docker, como TaskFlow. El acceso remoto y la publicación en Internet quedan
  fuera de esta entrega.
- **Motivo:** permite utilizar el producto y obtener mejoras reales sin introducir
  todavía infraestructura pública.

## TEC-004 — Versiones y arquitectura equivalentes a TaskFlow

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar PHP 8.5, Laravel 13, MVC, Blade, MySQL 8.4 LTS y Vite;
  reutilizar componentes revisados de TaskFlow dentro de un proyecto y repositorio
  independientes.
- **Motivo:** reduce el tiempo de aprendizaje y aprovecha una base ya aceptada sin
  mezclar datos ni ciclos de vida.

## TEC-005 — Arquitectura local y base de pruebas bajo demanda

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** utilizar una aplicación Laravel monolítica modular y seis
  servicios de Docker Compose: aplicación, programador, Vite, MySQL, MySQL de
  pruebas y Mailpit. La base de pruebas será temporal, independiente y se
  iniciará únicamente al ejecutar la suite automática.
- **Motivo:** conserva la sencillez del uso diario y evita que las operaciones
  destructivas de las pruebas puedan modificar los datos de desarrollo.

## SEG-001 — Acceso técnico y auditoría

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** no impedir mediante cifrado integral que el administrador del PC o
  de MySQL acceda técnicamente a los datos. No habrá panel global de finanzas. Se
  auditarán autores, acciones y valores modificados en operaciones sensibles.
- **Motivo:** prioriza simplicidad local manteniendo aislamiento entre proyectos y
  trazabilidad de cambios.

## OPS-002 — Sin copias cifradas durante la versión local

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** no realizar copias automáticas ni cifradas para la versión 1.0
  local y aceptar el riesgo de depender del volumen Docker. Las copias protegidas
  y la restauración operativa serán obligatorias al desplegar en el homelab.
- **Motivo:** el despliegue local se considera una etapa anterior a la operación
  permanente.

## OPS-003 — Nombres de los entornos de trabajo

- **Fecha:** 14 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** llamar `Alpha` a los prototipos interactivos utilizados para
  validar la experiencia y `Desarrollo local` a la aplicación Laravel real
  ejecutada con Docker. El futuro despliegue en el homelab será un entorno
  independiente.
- **Motivo:** evita confundir comportamientos simulados durante el diseño con la
  lógica, persistencia y pruebas de la aplicación real.

## PLA-001 — Fecha, coste y escala objetivo

- **Fecha:** 13 de septiembre de 2026.
- **Estado:** aceptada.
- **Decisión:** completar la versión 1.0 antes del 31 de diciembre de 2026 con
  coste de desarrollo de 0 €. Diseñar para dos usuarios y tres proyectos, y probar
  hasta 100.000 movimientos por proyecto.
- **Motivo:** refleja el uso familiar esperado y mantiene margen suficiente para
  el historial a largo plazo.

## SEG-002 — Endurecimiento de la versión local

- **Fecha:** 17 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** cifrar las sesiones de servidor, utilizar `SameSite=Strict`,
  aplicar CSP y cabeceras defensivas, impedir la caché de páginas financieras,
  limitar todos los recorridos de recuperación y desactivar las rutas de archivos
  no utilizadas. El entorno y la base técnicos solo se muestran fuera de
  producción.
- **Motivo:** reducir exposición accidental y superficie de ataque sin ampliar el
  alcance funcional ni exigir infraestructura externa en la versión local.

## Decisiones pendientes inmediatas

No quedan decisiones de marca pendientes para la versión 1.0.

## REL-001 — Identificación de la primera candidata

- **Fecha:** 17 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** identificar el código funcionalmente cerrado como `1.0.0-rc.1` y
  reservar `1.0.0` para después del ensayo final de arranque y la comprobación
  humana con zoom nativo al 200 %. El nombre de trabajo no impedirá liberar la
  versión.
- **Motivo:** distinguir con claridad una candidata validada de una entrega final
  todavía pendiente de dos controles operativos.

## REL-002 — Publicación local de 1.0.0

- **Fecha:** 19 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** promover `1.0.0-rc.1` a `1.0.0` y distribuir la entrega mediante
  el repositorio Git oficial o un archivo ZIP limpio.
- **Motivo:** el alcance, la aceptación, la seguridad, las pruebas y la puesta en
  marcha están cerrados, y existe una guía completa para instalar la aplicación
  en otro equipo o trasladar sus datos.

## APP-007 — SmartWallet como nombre definitivo

- **Fecha:** 19 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** adoptar `SmartWallet` como nombre definitivo y aplicarlo a la
  interfaz, configuración, comandos, recursos Docker, bases de datos,
  exportaciones y documentación.
- **Motivo:** cerrar la identidad del producto antes de distribuir la versión 1.0
  en otros equipos.

## REL-003 — Repositorio oficial de SmartWallet

- **Fecha:** 19 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** publicar el código y la configuración reproducible en
  <https://github.com/Vivas1998/SmartWallet>, manteniendo fuera del repositorio
  claves, bases de datos, registros, dependencias y datos financieros.
- **Motivo:** permitir instalaciones y actualizaciones trazables en otros equipos
  sin distribuir información local o sensible.

## CAL-001 — Calendario financiero selectivo para 1.1

- **Fecha:** 22 de septiembre de 2026.
- **Estado:** aceptada e implementada en `1.1.0`.
- **Decisión:** el calendario mostrará todas las recurrencias y planificaciones
  con vencimiento, pero solo incluirá los demás movimientos cuando tengan
  activada la opción `Mostrar en el calendario`. Las planificaciones no afectarán
  a la contabilidad hasta convertirse en movimientos reales y nunca se
  duplicarán ambos registros en la vista.
- **Decisión complementaria:** un evento realizado conservará su fecha de
  vencimiento y mostrará la fecha efectiva junto con su condición de anticipado,
  puntual o tardío.
- **Decisión complementaria:** el disponible real utilizará todo el gasto neto
  contabilizado del mes, aunque parte de sus movimientos no se muestre en el
  calendario. El disponible estimado restará además los gastos pendientes del
  calendario; los ingresos previstos se mostrarán aparte y no ampliarán el
  presupuesto. Los filtros afectarán a la agenda, no a este resumen global.
- **Motivo:** mantener un calendario útil y legible, preservar la diferencia entre
  previsión y realidad y permitir analizar el cumplimiento de vencimientos.

## REL-004 — Publicación local de 1.1.0

- **Fecha:** 23 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** publicar como `1.1.0` el calendario financiero selectivo, las
  planificaciones puntuales, su integración con recurrencias y el resumen real
  frente a estimado, manteniendo el destino local con Docker Compose.
- **Motivo:** el alcance aprobado para 1.1 está implementado, documentado y
  validado sin defectos críticos conocidos.

## REL-005 — Criterio de versionado y publicación de 1.1.1

- **Fecha:** 23 de septiembre de 2026.
- **Estado:** aceptada e implementada.
- **Decisión:** utilizar `x.0.0` para versiones grandes y estables, `x.x.0` para
  mejoras funcionales y `x.x.x` para pequeños errores, archivos auxiliares y
  ajustes sin funciones nuevas. Publicar la incorporación correctiva de la DDL
  como `1.1.1`, conservando `1.1.0` como la entrega del calendario.
- **Motivo:** diferenciar claramente una ampliación funcional de un ajuste de
  distribución o mantenimiento perteneciente a la misma línea de versión.

## REL-006 — Alcance previsto de 1.2.0 y reserva de 2.0.0

- **Fecha:** 23 de septiembre de 2026.
- **Estado:** implementada en `1.2.0`. La reserva de `2.0.0` se sustituyó el
  13 de diciembre de 2026 según [REL-007](#rel-007--plan-de-entregas-de-smartwallet).
- **Decisión:** dedicar `1.2.0` al tema oscuro, el presupuesto restante por
  proyecto en `Mis proyectos`, los límites por subcategoría y los campos
  personalizados. Reservar `2.0.0` para el despliegue fuera del equipo local y
  su seguridad asociada, incluido doble factor, HTTPS, secretos, copias,
  restauración, monitorización y endurecimiento.
- **Motivo:** completar primero la experiencia y el detalle presupuestario de la
  aplicación local, manteniendo el cambio operativo y de seguridad como un hito
  mayor independiente.

## UX-015 — Tema y tarjeta de proyecto para 1.2.0

- **Fecha:** 23 de septiembre de 2026.
- **Estado:** aceptada e implementada en `1.2.0`.
- **Decisión:** ofrecer los modos automático, claro y oscuro con preferencia por
  usuario, aplicarlos a toda la interfaz y mantener contraste AA. En `Mis
  proyectos` se utilizará la tarjeta equilibrada: disponible del mes destacado,
  barra de progreso y una línea secundaria con gasto, presupuesto y porcentaje.
- **Decisión complementaria:** conservar los umbrales del 80 % y 100 %, no
  mezclar proyectos, mostrar la ausencia de presupuesto y evitar crear meses al
  consultar proyectos archivados.
- **Motivo:** permitir una lectura financiera rápida sin saturar la selección de
  proyectos y ofrecer una apariencia coherente con el dispositivo y la
  preferencia personal.

## BUD-001 — Presupuestos jerárquicos para 1.2.0

- **Fecha:** 23 de septiembre de 2026.
- **Estado:** aceptada e implementada en `1.2.0`.
- **Decisión:** permitir límites opcionales en subcategorías de gasto. Su consumo
  se reflejará también en la categoría principal; las devoluciones reducirán
  ambos niveles y los movimientos sin subcategoría solo consumirán el nivel
  principal.
- **Decisión complementaria:** la suma de límites secundarios no superará el
  límite principal, aunque podrá dejar parte sin asignar. Se conservarán los
  umbrales del 80 % y 100 %, la copia mensual, los dos alcances de edición, la
  auditoría y la administración exclusiva por propietarios.
- **Decisión complementaria:** la interfaz utilizará subcategorías desplegables y
  conservará en solo lectura los datos históricos de elementos archivados.
- **Motivo:** aumentar el detalle presupuestario sin duplicar gasto, generar
  límites contradictorios ni perder la lectura global de cada categoría.

## DAT-007 — Campos personalizados por proyecto para 1.2.0

- **Fecha:** 23 de septiembre de 2026.
- **Estado:** aceptada e implementada en `1.2.0`.
- **Decisión:** permitir hasta diez campos activos por proyecto de texto corto,
  número decimal, fecha o sí/no. Solo los propietarios administrarán las
  definiciones y los miembros podrán rellenar valores en movimientos,
  planificaciones y recurrencias según sus tipos aplicables.
- **Decisión complementaria:** los campos usados se archivarán para conservar el
  historial; los nunca utilizados podrán eliminarse definitivamente. Se
  integrarán en filtros, CSV y auditoría, sin alterar la detección de duplicados
  ni agregar automáticamente números en informes.
- **Decisión complementaria:** todos los proyectos recibirán vacíos los ejemplos
  `Número de factura`, `Fecha de garantía`, `Gasto deducible`, `Método de compra`
  y `Cubierto por el seguro`, aplicables a gastos y eliminables mientras no se
  utilicen.
- **Motivo:** ofrecer flexibilidad por proyecto y ejemplos comprensibles sin
  imponer datos, columnas físicas ni pérdida de información histórica.

## REL-007 — Plan de entregas de SmartWallet

El 13 de diciembre de 2026 se acordó avanzar por versiones desde la 1.4.1
hasta la 1.9.0. Se revisará cada bloque antes de desarrollarlo. La
[hoja de ruta](FUTURAS_VERSIONES.md#plan-de-entregas) recoge el orden.

La 2.0.0 iniciará el [gestor de inversiones](INVERSIONES_PROPUESTA.md)
con la cartera y la migración del Excel. El bloque de seguridad y despliegue
queda aplazado hasta nuevo aviso. Las antiguas propuestas 2.6.0 a 2.16.0
se conservan para revisar su utilidad antes de asignarles versión.

## Adelantos y compensaciones de la 1.5.0

El 14 de diciembre de 2026 se confirmaron los [permisos y las reglas de
corrección](REQUISITOS_1_5.md#decisiones-del-14-de-diciembre-de-2026). Cada
usuario elegirá por proyecto si incluye los pendientes en Patrimonio. Se
admiten correcciones de meses anteriores y se protegen los movimientos con
compensaciones activas. La actualización conserva los datos existentes
mediante una migración incremental.

## Movimientos avanzados de la 1.6.0

El 16 de diciembre de 2026 se confirmaron las [doce decisiones de Movimientos](REQUISITOS_1_6.md#doce-decisiones-confirmadas).
Cada participante gestiona sus propios filtros. Quienes pueden registrar
movimientos también pueden usar favoritos y borradores privados y corregir
operaciones ordinarias en lote, con revisión previa. Los [siete bloques](ACEPTACION_1_6.md)
se comprobaron en desarrollo local el 16 de diciembre de 2026.

## Presupuestos avanzados de la 1.7.0

El 17 de diciembre de 2026 se aprobaron las [14 decisiones](REQUISITOS_1_7.md#decisiones-confirmadas)
y el [orden de los ocho bloques](REQUISITOS_1_7.md#orden-de-desarrollo).
Las reservas reducen el disponible mensual sin mover dinero entre cuentas.
El pago bancario se registra en su fecha real. Solo la parte sin cubrir
consume presupuesto adicional. Un evento puede abarcar varios meses y tener
un fondo vinculado. El [bloque 1](REQUISITOS_1_7.md#bloque-1-comprobado-en-mysql-temporal)
se verificó de forma aislada. Tras completar los ocho bloques se actualizó
la versión visible a 1.7.0 en desarrollo local.

En el [bloque 2](REQUISITOS_1_7.md#bloque-2-gestión-de-fondos) se conserva el
mes al cambiar de pestaña. Fondos muestra el último ciclo de cada plan. El
saldo inicial y el mes de inicio se pueden corregir hasta que haya reservas
o pagos vinculados. A partir de entonces se protegen al editar el ciclo.
Un fondo que haya tenido saldo inicial conserva su historial aunque se
corrija ese saldo a cero.

En el [bloque 3](REQUISITOS_1_7.md#bloque-3-cuotas-y-renovación-de-fondos) el planificador
reserva las cuotas por mes natural en horario de Madrid. Un ciclo con renovación
automática se renueva el primer día del mes posterior al vencimiento. El nuevo
ciclo empieza a cero y el anterior conserva su saldo hasta que se decida
qué hacer con él. Una interrupción del servicio permite recuperar cuotas
atrasadas. Si se archivó el fondo o el proyecto, se reanuda desde el mes
de restauración. El aviso de recuperación detalla las cuotas y renovaciones
del fondo. La supervisión del estado del planificador sigue aplazada.

En el [bloque 4](REQUISITOS_1_7.md#bloque-4-pagos-con-fondos-y-presupuesto-mensual) el gasto conserva el
importe pagado y el fondo solo cubre la parte propia. La reserva se imputa
a la categoría del fondo si se eligió una. En el mes del pago se descuenta
la cobertura de la categoría del gasto. La devolución compensa primero
el exceso y repone el resto en el mismo ciclo. Si se corrigiera una operación
que dejase el fondo en negativo en algún mes, la aplicación indica qué saldo
falta y conserva los datos originales. Los ciclos cerrados admiten corregir
gastos de su periodo y liberar el saldo que siga disponible.

En el [bloque 5](REQUISITOS_1_7.md#bloque-5-eventos-y-viajes) el evento conserva
su presupuesto durante todo el intervalo, incluidos el primer y el último
día en la zona del proyecto. Los límites de las categorías principales
son independientes del total. Archivar un evento conserva su historial y
su etiqueta. La finalización manual se puede deshacer y cuenta como uso.
Una etiqueta existente nunca se reutiliza automáticamente al crear el
evento. La relación explícita con el gasto determina el consumo.

En el [bloque 6](REQUISITOS_1_7.md#bloque-6-gastos-vinculados-a-eventos-y-fondos)
el fondo del evento es una sugerencia. Se requiere elegir el ciclo de pago.
Editar esa sugerencia mantiene las coberturas anteriores. El evento acepta
compras fuera de sus fechas. La etiqueta acompaña al vínculo y cuenta para
el máximo de 20. En lote se respeta la cobertura ya asignada y se distribuye
el saldo libre por fecha y orden de registro. La revisión separa gasto neto
del evento, saldo disponible del fondo y consumo mensual.

El [bloque 7](REQUISITOS_1_7.md#bloque-7-integración-de-fondos-y-eventos) conserva el gasto neto en los
informes y aplica las reservas, liberaciones, coberturas y devoluciones
para calcular el consumo. Las asignaciones del cierre a fondos, ahorro e
inversión comparten un único sobrante disponible. Los traspasos se registran
por pares en los ciclos consecutivos del mismo fondo, sin modificar la
apertura original. El favorito hace referencia al fondo y el borrador al
ciclo concreto del gasto.

En la [aceptación del bloque 8](ACEPTACION_1_7.md) se comprobó que la
primera fecha válida para pasar saldo es el día de inicio del siguiente
ciclo en la zona horaria del proyecto. El inicio se compara como fecha de
calendario tanto al presentar el formulario como al confirmar el traspaso.

## Reembolsos entre proyectos de la 1.7.1

El 20/12/2026 se aprobaron las [doce reglas de reembolso](TRANSFERENCIAS_ENTRE_PROYECTOS.md#reembolsar-adelantos-en-la-171).
Por decisión del propietario se entrega este ajuste como 1.7.1. La 1.8.0 sigue
reservada para estadísticas. El presupuesto se imputa una sola vez en el origen.
La ficha y las asignaciones individuales pertenecen exclusivamente al destino.
Al desvincular se revierten los efectos del reparto y se conservan ambos apuntes.

## Estadísticas de la 1.8.0

El 20/12/2026 se aprobaron las [14 decisiones y el plan de ocho bloques](REQUISITOS_1_8.md).
Las estadísticas se integrarán en Informes. Las consultas partirán del mismo
historial que los informes mensuales. Las preferencias de cada miembro se
guardarán por proyecto y no alterarán los movimientos ni el presupuesto.
La [migración 29](web/database/migrations/2026_12_20_000200_create_statistics_preferences_table.php)
solo añade una tabla vacía.

El [análisis del gasto](REQUISITOS_1_8.md#bloque-3-análisis-del-gasto) cuenta
cada compra por su parte propia. Para repartir la variación se valoran
primero las compras actuales al importe medio de referencia. Se muestran
aparte las devoluciones y los cargos de créditos y adelantos. Así se puede
contrastar el resultado con el gasto neto del informe del mismo intervalo.

El [detalle de importes](REQUISITOS_1_8.md#bloque-4-explicaciones-y-detalle-de-importes)
vuelve a comprobar la pertenencia al proyecto y calcula el importe y las
operaciones en una misma transacción de lectura. El enlace conserva los
periodos y filtros. Las explicaciones describen la categoría con mayor
variación absoluta para que un pago fijo de otra categoría, como el alquiler,
no distorsione la interpretación del cambio.

Los [indicadores](REQUISITOS_1_8.md#bloque-5-indicadores-financieros) usan las
cifras del proyecto completo. Cada persona elige sus propios objetivos,
gastos fijos y cuentas líquidas. La selección actual se aplica a todos los
meses para que la comparación mantenga el mismo criterio. La cobertura
reconstruye el saldo en cada fecha y descuenta una sola vez las reservas
disponibles del proyecto. El historial y los límites presupuestarios se
conservan al cambiar las preferencias.

En [Saldo y presupuesto](REQUISITOS_1_8.md#bloque-6-saldo-y-presupuesto)
la selección de cuentas determina la variación del saldo neto. El presupuesto
se calcula para todo el proyecto. El consumo de las cuentas que se dejan
fuera se muestra por separado para que el total se pueda verificar con el
presupuesto mensual. Las inversiones externas se pueden seleccionar y las
tarjetas de crédito se suman como deuda. Los traspasos se compensan por
movimiento antes de sumar entradas y salidas.

Las [gráficas de Informes](REQUISITOS_1_8.md#bloque-7-gráficas-y-navegación)
usan HTML, SVG y CSS locales. Blade genera las cifras, las tablas y las
posiciones de cada serie a partir del mismo informe. JavaScript solo
gestiona la selección y el foco. La escala incluye el cero y conserva
los valores negativos. Una serie se interrumpe cuando falta un dato.
Los objetivos siguen siendo privados y las tablas se pueden consultar
con JavaScript desactivado.

## Personalización, patrimonio y simulación de la 1.9.0

El 22 de diciembre de 2026 se aprobaron las [14 decisiones](REQUISITOS_1_9.md#decisiones-confirmadas)
y la organización en ocho bloques. La [distribución del panel y los escenarios](REQUISITOS_1_9.md#bloque-1-datos-privados-y-permisos)
pertenecen a cada persona dentro del proyecto. Los cuatro roles tienen
acceso a sus propios datos. Al archivar se conserva la consulta y al
perder la pertenencia se pierde el acceso.

Los cierres del patrimonio seguirán las fechas del proyecto. La
[referencia del simulador](REQUISITOS_1_9.md#referencia-del-simulador)
separa el ahorro generado de la variación de liquidez. Guarda el intervalo
para poder incorporar correcciones del historial al recalcular. Los escenarios
no modifican las operaciones reales.

El [editor del resumen](REQUISITOS_1_9.md#bloque-2-personalización-del-resumen)
mantiene visibles los avisos operativos según los permisos.
Si otra pestaña guardó una distribución diferente, se conserva esa
distribución y se avisa al usuario.

El [bloque 3](REQUISITOS_1_9.md#bloque-3-tarjetas-del-resumen) amplía el
catálogo de cuatro a doce bloques sin activar los nuevos automáticamente.
Restablecer recupera la distribución inicial y sus dos indicadores.
Los objetivos de Informes permanecen independientes. La tarjeta de pagos
abarca 30 días naturales desde hoy y muestra el importe de cada cuota
que se pagará, incluso si se excluyó del presupuesto.

El [bloque 4](REQUISITOS_1_9.md#bloque-4-patrimonio-histórico) recalcula
el patrimonio a partir de los movimientos vigentes. La selección de cuentas
archivadas y la preferencia personal de adelantos se aplican a toda la
serie. Si faltan recibos para reconstruir una deuda, el neto de los
cierres afectados queda sin valor hasta que haya datos suficientes.

En [Evolución](REQUISITOS_1_9.md#bloque-5-evolución-del-patrimonio), la
variación mensual se mide desde el último día del mes anterior y la anual
desde el 31 de diciembre anterior. Las dos usan la fecha del cierre elegido
y muestran la referencia exacta. Los extremos solo usan los cierres completos
del intervalo mostrado. En caso de empate se enlaza la primera fecha.

El [motor del simulador](REQUISITOS_1_9.md#bloque-6-motor-del-simulador)
separa el ahorro generado, la liquidez y el disponible tras las aportaciones
adicionales a ahorro. Para un inicio futuro toma el último saldo conocido.
Una compra financiada se introduce por separado del préstamo. El principal
afecta a la liquidez y los intereses se suman al gasto. En una amortización
se mantiene la cuota y se calcula la diferencia respecto al calendario
original, que se presupone incluido en la referencia. Los resúmenes anuales
suman los flujos y conservan el último saldo de cada año.

En [Finanzas → Simulador](REQUISITOS_1_9.md#bloque-7-simulador-de-escenarios)
la vista previa conserva el formulario y caduca al editarlo. Guardar fija
los meses de la referencia histórica. Duplicar crea una copia independiente
y abre su editor. Eliminar requiere confirmación y afecta solo a ese escenario.
Cada alternativa conserva sus fechas. Si las referencias o los periodos
difieren, se avisa antes de los totales y solo se muestran los meses cubiertos.
Los proyectos archivados admiten consulta y comparación de escenarios propios.

El 22/12/2026 se completó el [bloque 8](ACEPTACION_1_9.md). La entrega local
queda numerada como 1.9.0. El banco de escala incluye la carga de las tarjetas
adicionales, 60 meses de patrimonio y tres proyecciones de 120 meses.
Se comprobó la actualización desde 1.8.0 en MySQL temporal. Se mantiene
separado el despliegue en el servidor.
