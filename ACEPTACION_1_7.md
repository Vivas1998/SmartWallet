# SmartWallet 1.7.0 · Aceptación de presupuestos avanzados

**20 de diciembre de 2026 · Bloque 8 de 8 completado en desarrollo local.**

Se verificaron las [14 decisiones](REQUISITOS_1_7.md#decisiones-confirmadas)
en un entorno Docker independiente con PHP 8.5.14, Laravel 13.45.0 y MySQL
8.4.11 en memoria. Las pruebas usaron datos ficticios. El despliegue en
Proxmox y la publicación en GitHub quedan fuera de esta comprobación.

## Seguro anual y cambio de año

La [prueba de aceptación](web/tests/Feature/AdvancedBudgetAcceptanceTest.php)
crea un seguro de 480 € y un presupuesto mensual de 1.000 €. En enero se
reserva la primera cuota de 40 €. Al recuperar los meses pendientes en
diciembre quedan doce cuotas de 40 €. Repetir la recuperación conserva las
doce cuotas. El banco sigue con sus 2.000 € iniciales hasta registrar el pago.

| Prima pagada en diciembre | Cobertura | Consumo de diciembre con su cuota | Presupuesto disponible | Saldo del fondo | Cuenta tras pagar |
|---|---:|---:|---:|---:|---:|
| 450 € | 450 € | 40 € | 960 € | 30 € | 1.550 € |
| 480 € | 480 € | 40 € | 960 € | 0 € | 1.520 € |
| 520 € | 480 € | 80 € | 920 € | 0 € | 1.480 € |

A las 00:00 del 1 de enero en Madrid se abre el siguiente ciclo y se
reservan 40 €. En el primer caso, al pasar los 30 € anteriores, quedan
70 € en el nuevo ciclo y 0 € en el anterior. Se conserva un solo apunte
bancario y el informe del año anterior mantiene sus importes.

La prueba detectó que comparar las medianoches de UTC y Madrid podía
impedir el traspaso durante el primer día. El historial y la operación
de guardado ahora comprueban la fecha de calendario del proyecto.

## Viaje, correcciones y cierre

Se pagaron 600 € en febrero para un viaje de julio con un límite de 1.500 €
y 900 € apartados al inicio. El evento conserva 900 € de presupuesto, el
fondo dispone de 300 € y faltan 600 € por reservar. La cuenta pasa de 2.000 €
a 1.400 €. Los 1.000 € de presupuesto de febrero siguen disponibles
al consultar su cierre en agosto.

- Las [pruebas de integración](web/tests/Feature/AdvancedBudgetIntegrationTest.php)
  verifican devoluciones entre meses, filtros, CSV, favoritos, borradores,
  permisos y el límite compartido por los tres destinos del sobrante.
- Las [pruebas de vinculación](web/tests/Feature/ExpenseBudgetLinkTest.php)
  cubren la edición individual y en lote, la etiqueta del evento, la
  conservación de coberturas y el aislamiento entre proyectos.
- Las [pruebas del planificador](web/tests/Feature/BudgetFundAutomationTest.php)
  cubren la renovación, la recuperación, los avisos y el archivo. Laravel
  muestra `smartwallet:generate-funds` en la programación de cada minuto.

## Instalación y actualización

Las tres rutas dieron el mismo esquema con **49 tablas, 497 columnas,
139 claves foráneas, 14 restricciones de comprobación y 27 migraciones**.
Se compararon las definiciones de las tablas, incluidos índices y restricciones.
Para comparar se omitieron los contadores de autoincremento y la declaración
redundante del juego de caracteres de la misma intercalación.

1. Laravel aplicó las 27 migraciones sobre una base vacía.
2. En un segundo esquema vacío se importó el [DDL de la 1.7.0](web/database/ddl/smartwallet.mysql.sql).
   El migrador confirmó que todo estaba aplicado.
3. En otro esquema se importó el DDL de la 1.6.0 del commit `5ba0ba7`.
   Se crearon dos usuarios, un proyecto, dos compras, un favorito, un
   borrador y un filtro. Solo se aplicaron las migraciones 25, 26 y 27.
   Se compararon las huellas SHA-256 de las filas ordenadas de cada una
   de las 42 tablas previas de datos. Se conservaron las 127 filas, las
   24 entradas técnicas originales y el saldo de 1.980 €. Se pudieron leer
   los tres elementos privados y las seis tablas nuevas quedaron vacías.
   Repetir la migración dejó cero cambios pendientes.

Se validaron Docker Compose, el arranque de Laravel de pruebas y la página
de acceso en Chrome. Para actualizar una instalación real sigue la
[guía de actualización](INSTALACION_LOCAL.md#actualizar-a-170-con-datos-existentes).
Conserva el volumen y los archivos de entorno. El inicializador DDL está
reservado a instalaciones vacías.

## Interfaz y accesibilidad

Se realizaron **160 revisiones en Chrome 159 con axe-core 4.14.1**.
Se cubrieron 20 vistas o estados en claro y oscuro, en ventanas de 360,
768 y 1.440 px y en una ventana de 1.440 px con zoom nativo al 200 %
(708 × 400 px de contenido CSS).

- Se revisaron el resumen, las cuatro pestañas de presupuesto, los formularios
  de fondos y eventos, los ciclos, los gastos vinculados, los movimientos y
  favoritos, el calendario y los tres informes con filtros.
- Se ampliaron los enlaces de fondo y evento en la tabla de movimientos.
  Las tablas de comparación permiten desplazarse con teclado. La leyenda y
  los gráficos tienen grupos con nombre accesible.
- Las reglas automáticas evaluadas no señalaron infracciones al terminar.
  Cada vista presentaba un encabezado principal, una región principal,
  identificadores únicos y ausencia de desbordamiento horizontal de página.
- Se comprobaron Tab, Mayús+Tab, Intro, Escape y la flecha derecha. El
  foco volvió al botón tras cancelar un traspaso. Se verificaron también
  los cálculos de la cuota y el importe del evento en ambos formularios.
- El análisis dejó comprobaciones de contraste sin resolver automáticamente.
  En una muestra adicional de 13 elementos por tema con fondo sólido,
  el contraste mínimo medido fue 4,71 a 1 en claro y 7,04 a 1 en oscuro.
  No se realizó una auditoría completa con lectores de pantalla o dispositivos
  físicos.

## Pruebas y rendimiento

- Laravel superó **353 pruebas con 5.135 comprobaciones** y Pint validó
  267 archivos PHP. Se compilaron las vistas Blade y los recursos de Vite.
  La prueba de Vite funcionó con archivos ficticios en Windows.
- Los [13 recorridos de rendimiento](PRUEBAS_RENDIMIENTO.md#presupuestos-avanzados-en-170)
  cumplieron sus objetivos con 1.000 y 100.000 movimientos. El recorrido
  de datos para CSV se redujo a 9,02 segundos al consultar los importes
  previos solo en las devoluciones.

Desde la raíz del proyecto, en una instalación local preparada, se pueden
repetir las pruebas de Laravel y los dos tamaños del banco con estos comandos.

```powershell
.\scripts\test.ps1
.\scripts\benchmark.ps1 -Movements 1000
.\scripts\benchmark.ps1 -Movements 100000
```

La comparación de esquemas y las revisiones en Chrome se hicieron por separado.
