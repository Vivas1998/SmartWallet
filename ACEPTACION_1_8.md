# SmartWallet 1.8.0 · Aceptación de Estadísticas

**21 y 22 de diciembre de 2026 · Bloque 8 de 8 validado en desarrollo local.**

Se comprobaron los [requisitos de Estadísticas](REQUISITOS_1_8.md#decisiones-confirmadas)
en Docker con PHP 8.5.13, Laravel 13.45.0 y MySQL 8.4.11. Se usaron datos
ficticios en `smartwallet_test`, en memoria y en una red de pruebas separada.
La base habitual y el servidor de Proxmox quedaron intactos. La versión
de esta [entrega local](CHANGELOG.md#180--2026-12-22) es la 1.8.0.
Laravel y Vite reconocen el mismo número. Las [pruebas de acceso](web/tests/Feature/AuthenticationTest.php)
comprueban el pie de página del inicio de sesión, el registro y Mis proyectos
en el entorno de pruebas. El pie de entorno sigue oculto en producción.

## El mismo mes en los seis informes

La [prueba de aceptación](web/tests/Feature/StatisticsAcceptanceTest.php)
parte de 2.000 € en el banco y 1.000 € de presupuesto para febrero.
Entran 2.000 € de ingresos. Se pagan 450 € de gasto propio, se adelantan
55 €, se invierten 100 € y se transfieren 800 € al proyecto Casa.
También se reservan 40 € en un fondo.

| Concepto | Cálculo | Resultado |
|---|---|---:|
| Salidas del banco | 450 + 55 + 100 + 800 | 1.405 € |
| Salidas fuera del presupuesto personal | 55 + 100 + 800 | 955 € |
| Variación bancaria | 2.000 − 1.405 | +595 € |
| Saldo bancario final | 2.000 + 595 | 2.595 € |
| Gasto propio neto | Compra del mes | 450 € |
| Presupuesto consumido | 450 + 40 de reserva | 490 € |
| Presupuesto disponible | 1.000 − 490 | 510 € |
| Ahorro mensual | 2.000 − 450 | 1.550 € |

Mensual, Anual, Comparar, Análisis del gasto, Indicadores y Saldo y presupuesto
coinciden en ingresos, gasto propio, consumo y disponible. Los indicadores
dan un 77,5 % de ahorro, un 5 % de inversión y un 49 % de consumo. El
detalle de los 490 € identifica la reserva de 40 € sin crear un pago bancario.

La cuenta de Casa recibió los 800 €. Su nombre quedó fuera de los informes
personales. Al abrirlos se conservaron el saldo y el número de apuntes
bancarios. La consulta tampoco creó preferencias de usuario.

Las pruebas específicas cubren las [comparaciones](web/tests/Feature/PeriodComparisonTest.php),
el [análisis de compras](web/tests/Feature/SpendingAnalysisTest.php), el
[detalle de importes](web/tests/Feature/ReportDetailTest.php), los
[indicadores](web/tests/Feature/IndicatorDashboardTest.php), la
[privacidad de los objetivos](web/tests/Feature/StatisticsPreferencesTest.php)
y las [diferencias entre saldo y consumo](web/tests/Feature/MoneyFlowTest.php).

## Instalación y actualización

Las tres vías produjeron el mismo esquema de **50 tablas, 506 columnas,
140 claves foráneas, 15 restricciones de comprobación y 29 migraciones**.

1. Laravel aplicó las 29 migraciones en una base vacía.
2. Se importó el [DDL de la 1.8.0](web/database/ddl/smartwallet.mysql.sql)
   en una base temporal vacía. Se verificaron los 29 registros de migraciones,
   cero usuarios y cero movimientos. Al ejecutar el migrador no quedó trabajo pendiente.
3. Se partió del DDL de la 1.7.1 del commit `3e1cf05` con 28 migraciones.
   Se crearon un usuario, dos proyectos y 38 movimientos de prueba en Personal.
   Laravel solo aplicó la [migración de preferencias](web/database/migrations/2026_12_20_000200_create_statistics_preferences_table.php).
   La tabla nueva quedó vacía. Volver a migrar no introdujo cambios.

En ambas importaciones se omitieron las instrucciones de creación y selección
de la base habitual para mantener la prueba en `smartwallet_test`. Se compararon
las definiciones de las tablas con sus índices y restricciones, omitiendo los
contadores de autoincremento y las declaraciones redundantes del juego de
caracteres. Coincidieron también los nombres de las migraciones.

En la actualización se compararon las huellas SHA-256 de las filas ordenadas
de las 48 tablas de datos anteriores. **Se conservaron las 320 filas**, las
28 entradas previas del registro de migraciones y el saldo de 10.480 €.
La [prueba del esquema](web/tests/Feature/InstallationSchemaTest.php) complementa
esta comprobación.

Para actualizar con datos existentes, sigue la [guía de actualización](INSTALACION_LOCAL.md#estadísticas-de-la-180)
y conserva el volumen y los archivos de entorno. El DDL solo sirve para bases vacías.

## Interfaz y accesibilidad

Se revisaron las seis pestañas con axe-core 4.14.1 en una copia de pruebas.
Se combinaron los temas claro y oscuro con ventanas de 360 × 800, 768 × 1.024,
1.440 × 900 y 720 × 400 px. Tras las correcciones, las **48 combinaciones**
terminaron sin infracciones detectadas, identificadores repetidos ni desbordamiento
horizontal de la página. Cada vista tenía un único encabezado principal y una
sola zona principal de contenido.

- Se distinguieron los nombres de las regiones repetidas y se agruparon los
  controles de preferencias con una leyenda. Se comprobó el formulario abierto
  a 360 y 1.280 px en ambos temas. Con un objetivo de 1.150,50 € y un ahorro
  de 1.550 €, el informe mostró «Objetivo alcanzado».
- Se recorrieron filtros y gráficas con Tab, flechas, Inicio y Fin. Los controles
  de 44 × 44 px ofrecen una alternativa a seleccionar las barras estrechas.
  Las [pruebas de las gráficas](web/tests/Feature/ReportVisualTest.php) y las
  de aceptación comprueban la navegación y los enlaces a las tablas.
- Se abrieron las seis vistas con zoom nativo al 200 % en Brave en tema claro.
  A 1.085–1.092 px de ancho útil se mantuvieron las seis opciones accesibles
  sin desplazamiento horizontal de la página.
- En la primera lectura ampliada de «Saldo y presupuesto», axe señaló el
  contraste de «Ver desglose». El aviso desapareció al repetir el análisis
  y al recargar. Los [colores del botón](web/resources/css/app.css) dan
  5,04 a 1 en claro y 8,87 a 1 en oscuro. Con el puntero encima dan 7,09
  y 10,96 a 1 respectivamente.

Algunos controles requieren revisión manual de contraste, coincidencia del
nombre accesible con la etiqueta y tamaño del área de pulsación. Se contrastaron
los colores de las [gráficas](REQUISITOS_1_8.md#comprobaciones-del-bloque-7)
y del botón. Estas pruebas no certifican la conformidad completa con WCAG.
Queda fuera de la comprobación el uso de lectores de pantalla y móviles físicos.

## Pruebas y rendimiento

| Comprobación | Resultado local |
|---|---|
| PHPUnit 12.5.35 sobre MySQL temporal | 421 pruebas y 6.207 aserciones superadas en 1 min 16 s |
| Dos pruebas de aceptación incluidas en la suite | 127 aserciones |
| Laravel Pint | 283 archivos correctos |
| Docker Compose y Blade | Configuración validada y vistas compiladas |
| Vite y Node | Compilación de 20 módulos y prueba de aislamiento de archivos privados superadas |
| Programación de Laravel | Fondos, créditos y recurrencias cada minuto. Papelera y limpieza de restablecimientos cada hora |
| [Rendimiento](PRUEBAS_RENDIMIENTO.md#estadísticas-en-180) | 17 de 17 objetivos superados con 1.000 y con 100.000 movimientos |

Con 100.000 movimientos, el análisis frente a seis meses tardó 352,1 ms,
su detalle paginado 356,2 ms, los indicadores de doce meses 504,0 ms y
el desglose de saldo y presupuesto 323,1 ms. Se tomaron como referencia
los límites locales de 2.500 ms para informes agregados y 1.200 ms para
el desglose de saldo. Son tiempos de servidor en el entorno de pruebas.
La red, el renderizado y el hardware del homelab pueden cambiar la experiencia.

### Repetir las pruebas automáticas

Con Docker Desktop en marcha, ejecuta desde la raíz de SmartWallet en PowerShell
los siguientes scripts, uno cada vez. El banco de rendimiento reconstruye la
base temporal del perfil de pruebas.

```powershell
.\scripts\test.ps1
.\scripts\benchmark.ps1 -Movements 1000
.\scripts\benchmark.ps1 -Movements 100000
```

La comparación de las tres instalaciones, la navegación en el navegador y las
mediciones con axe se realizaron por separado. El código de revisión de axe
se utilizó únicamente en el entorno temporal.
