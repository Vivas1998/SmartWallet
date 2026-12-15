# SmartWallet · Propuesta de gestor de inversiones

**13 de diciembre de 2026.** La cartera y la migración del Excel abrirán
la **2.0.0** después de terminar la serie 1.x. El [plan por etapas](FUTURAS_VERSIONES.md#gestor-de-inversiones)
propone continuar con cotizaciones y rendimiento, rebalanceo y alertas, y
planes alternativos. Cada bloque se revisará antes de implementarlo.
El Excel seguirá como referencia hasta comprobar el ciclo completo.

## Objetivo

Sustituir por completo el Excel de inversiones. Una vez importado y comprobado
el historial, SmartWallet será la única herramienta necesaria para registrar
las operaciones, actualizar los precios, revisar la cartera y mantener los planes.
El uso diario debe funcionar sin abrir, actualizar ni volver a importar el libro.

Cada proyecto podrá activar o desactivar **Finanzas → Inversiones** por separado.
Así se podrá gestionar una cartera en el proyecto personal y mantener oculto el
módulo en el familiar. Se propone que desactivarlo conserve el historial para
una futura reactivación. Los datos y preferencias se mantendrán separados por
proyecto y se comprobarán los permisos también al acceder mediante enlaces directos.

## Funciones solicitadas

| Vista | Qué se podrá hacer |
|---|---|
| Cartera | Ver las unidades en cartera, el precio medio de compra, la última cotización con su fecha, el valor de cada posición y su peso en el conjunto. |
| Movimientos | Registrar compras y ventas con fecha, activo, bróker, unidades, precio unitario, comisiones, importe bruto y neto. Identificar las compras automáticas y manuales. |
| Histórico de precios | Obtener cotizaciones automáticamente y consultar la evolución de cada activo por fecha, con fuente, moneda y hora de actualización. |
| Alertas de salida | Definir un precio objetivo superior y un umbral inferior de pérdida (*stop loss*) por activo. Consultar qué condición se ha cumplido y con qué precio. |
| Evolución | Comparar el dinero aportado, el valor de la cartera y el resultado de la inversión. Consultar el seguimiento semanal, mensual y anual desde el inicio. |
| Rebalanceo | Editar pesos y límites. Calcular propuestas de compra y de venta, explicar el motivo y mostrar cómo quedarían el efectivo y la distribución de la cartera. |
| Planes alternativos | Crear, guardar, editar y comparar varios planes por proyecto. Cada plan tendrá un horizonte elegido por el usuario, sus propias aportaciones y supuestos de rentabilidad. |

## Cómo aprovechar el trabajo del Excel

El libro de uso sirve de referencia para las operaciones reales. La copia
de pruebas comparte su historial y contiene cambios en evaluación. Importar
ambos historiales completos duplicaría operaciones. Antes de migrar, identificar
la versión vigente y revisar las diferencias. Los libros y sus datos privados
se mantienen fuera del repositorio de SmartWallet.

### Operaciones y precios

- Distinguir el **precio de ejecución** de cada operación, el **precio medio**
  de la posición, la **cotización de mercado** y el **precio de la última
  revisión**. Una actualización de mercado no debe sustituir la referencia
  usada para evaluar el rebalanceo.
- Conservar las unidades fraccionarias y la precisión del bróker. Registrar
  la fecha y la fuente de las cotizaciones. Si falta un precio, indicar qué
  valoración queda pendiente y qué fecha se está usando.
- La marca de compra automática describe cómo se hizo la compra. Si una
  operación estaba programada, distinguir la previsión de su ejecución real.

### Cotizaciones automáticas y alertas de salida

Actualizar las cotizaciones automáticamente y conservar el histórico. Mostrar
la fuente, la moneda, la fecha y hora del precio y si el dato está retrasado
o pendiente de actualizar. La frecuencia y la cobertura dependerán del proveedor
que se elija. No se presupone que los datos lleguen en tiempo real.

El usuario podrá activar cualquiera de los dos avisos o ambos en un activo.
Ejemplo ficticio de una posición que cotiza a 100 € cuando se configuran los avisos.

| Aviso | Umbral de ejemplo | Cuándo se activa |
|---|---:|---|
| Objetivo de salida al alza | 120 € | La cotización alcanza o supera 120 €. |
| Límite de pérdida a la baja (*stop loss*) | 90 € | La cotización alcanza o baja de 90 €. |

Se propone mostrar el aviso en SmartWallet con el activo, el límite, la
cotización observada y su fecha y hora. Si la siguiente cotización pasa de
92 € a 88 €, el aviso mostrará 88 € como precio observado. El umbral de 90 €
no representa una venta ejecutada. Una cotización ausente no equivale a cero.
Evitar avisos repetidos mientras la misma condición se mantenga activa.

Los avisos y las propuestas de venta se podrán revisar por separado. El
alcance previsto es informativo. Enviar órdenes automáticas al bróker
requeriría definir y aprobar una integración específica.

### Rebalanceo y reserva

El Excel compara el precio actual con dos referencias. La última revisión
permite medir el cambio reciente y el precio medio permite compararlo con
el coste de la posición. Se propone conservar esas dos referencias junto a
los pesos actual, objetivo, mínimo y máximo, las compras mínimas y los
activos excluidos del reparto.

El cálculo automático podrá proponer comprar, mantener o vender parte de una
posición. Mostrará por activo el peso actual, el objetivo, el cambio propuesto,
el peso resultante y el motivo. El dinero disponible para el escenario incluirá
el efectivo inicial, las nuevas aportaciones y el importe neto estimado de las
ventas propuestas. Las compras, sus costes y el efectivo final deberán cuadrar
con ese total después del redondeo. La cantidad propuesta para vender no podrá
superar las unidades disponibles.

Guardar cada propuesta por separado permitirá compararla con las operaciones
que finalmente se registren. Una venta simulada no libera saldo real para
compras ni altera la cartera, el patrimonio o el presupuesto.

La copia de pruebas distingue los cierres diarios del precio de revisión
y ensaya una reserva táctica con máximos móviles y ciclos de uso. Evaluar
este bloque por separado cuando se valide en el Excel. Su estado de prueba
es independiente de la actualización automática de cotizaciones ya solicitada.

### Plan y evolución

Cada plan podrá tener nombre, fecha de inicio, duración o fecha objetivo,
aportaciones y supuestos de rentabilidad. Un mismo proyecto podrá comparar,
por ejemplo, un plan a 5 años y otro a 15 años. El plan de 30 años del Excel
será una opción más. Se podrán crear planes desde cero sin partir de él.
Separar la fecha de inicio del plan, la primera operación real y la fecha de
valoración. Mantener el histórico de cierres aunque se modifiquen los supuestos
futuros. Permitir comparar escenarios con distintas aportaciones, plazos y
rentabilidades estimadas.

Se propone conservar la rentabilidad basada en los flujos y sus fechas
(TIR), el seguimiento semanal y mensual y los cierres anuales. Diferenciar
los resultados observados de las proyecciones y mostrar qué datos se han
utilizado en cada periodo.

## Relación con cuentas, presupuesto y patrimonio

La [calculadora de patrimonio](PATRIMONIO_1_3_1.md) ya tiene en cuenta el
capital registrado en cuentas de inversión. Al activar el detalle de una
cartera, vincularla a la cuenta correspondiente y evitar sumar dos veces
el capital aportado y las posiciones compradas con ese capital.

Ejemplo ficticio sin comisiones. Se envían 1.000 € al bróker, se compran
activos por 900 € y quedan 100 € en efectivo. Si los activos pasan a valer
1.020 €, la cartera aporta 1.120 € al patrimonio. El envío inicial ya está
representado en ese valor. Las compras y ventas internas no consumen el
presupuesto doméstico. Una venta que deja efectivo en el bróker se distingue
de una retirada hacia una cuenta corriente.

## Migración propuesta y comprobaciones

1. Seleccionar una copia del libro de uso actualizado. Identificar activos,
   operaciones, precios, cierres y parámetros. Distinguir datos de entrada de
   fórmulas y totales para evitar importar resultados como movimientos.
2. Previsualizar lo que se incorporaría al proyecto. Detectar coincidencias
   con aportaciones y retiradas ya anotadas en SmartWallet. Señalar posibles
   duplicados sin descartar compras legítimas iguales.
3. Contrastar las unidades, el efectivo, las comisiones, los precios medios y
   los cierres con el libro de referencia. Explicar las diferencias antes de
   confirmar. Verificar que repetir la importación no duplica el historial.
4. Probar una venta parcial, compras manuales y automáticas, una cotización
   ausente, un cambio de año y un reparto que exija redondear céntimos.
5. Crear dos planes de distinta duración y editar uno. Verificar que se
   conservan el otro plan, los saldos, los presupuestos y los cierres reales.
6. Activar el módulo en un solo proyecto y comprobar que el otro mantiene
   su configuración y no puede consultar la cartera del primero.
7. Probar una actualización automática, un fallo del proveedor y una cotización
   retrasada. Simular ambos umbrales, incluido un salto de precio, y comprobar
   que los avisos no crean ventas ni duplican movimientos.
8. Revisar una propuesta con compras y ventas, comprobar el efectivo final
   y confirmar que las posiciones reales solo cambian al registrar operaciones.
9. Tras la migración, completar un ciclo de registro, valoración, rebalanceo,
   planificación y cierre sin acceder al Excel.

## Decisiones para la fase de diseño

- Elegir la fuente de cotizaciones y su frecuencia. Revisar cobertura, retraso,
  límites de uso y coste antes de decidir el proveedor.
- Concretar los canales de aviso y si se admitirán también umbrales porcentuales
  o un límite móvil. Definir qué hacer cuando falten cotizaciones recientes.
- Precisar quién puede activar el módulo y editar planes y reglas por proyecto.
- ¿Qué versión de las reglas de reserva se habrá validado al empezar el desarrollo?
- Confirmar el tratamiento de comisiones, ventas parciales, dividendos,
  divisas y activos mantenidos en varios brókeres.

Volver a [Mejoras y futuras versiones](FUTURAS_VERSIONES.md#gestor-de-inversiones).
