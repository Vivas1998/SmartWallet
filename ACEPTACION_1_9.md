# SmartWallet 1.9.0 · Aceptación de la planificación personal

**22 de diciembre de 2026 · Bloque 8 de 8 completado en desarrollo local.**

Se validaron las [14 decisiones de la entrega](REQUISITOS_1_9.md#decisiones-confirmadas)
en Docker con PHP 8.5.13, Laravel 13.45.0 y MySQL 8.4.11. Todas las pruebas
usaron datos ficticios en `smartwallet_test`, en memoria. La base habitual
permaneció detenida. El servidor de Proxmox queda fuera de esta comprobación.

## Comprobación conjunta de los importes

La [prueba de aceptación](web/tests/Feature/PlanningAcceptanceTest.php) activa
las doce tarjetas. En febrero, una cuenta con 2.000 € recibe 2.000 €,
paga 450 €, aporta 100 € a inversión y envía 800 € a otro proyecto.
Se comprueba que las salidas tienen efectos distintos.

| Concepto | Importe comprobado |
|---|---:|
| Saldo bancario final | 2.650 € |
| Patrimonio del proyecto personal con la inversión | 2.750 € |
| Saldo del proyecto común | 800 € |
| Presupuesto consumido de un límite de 1.000 € | 450 € |
| Presupuesto restante | 550 € |
| Ahorro generado | 1.550 € |
| Variación de liquidez | +650 € |

Se guarda una simulación de marzo de 2026 a febrero de 2027 con febrero
de 2026 como referencia. Cada mes se ingresan 150 € adicionales, se
invierten 50 € más y se apartan otros 100 € para ahorro. Después se
corrige el gasto de febrero de 450 € a 550 € y se vuelve a abrir el plan.

| Medida | Antes de corregir | Tras corregir |
|---|---:|---:|
| Patrimonio real al cierre de febrero | 2.750 € | 2.650 € |
| Saldo de partida del escenario | 2.650 € | 2.550 € |
| Ahorro generado en los doce meses | 20.400 € | 19.200 € |
| Saldo final proyectado | 11.650 € | 10.350 € |
| Disponible final proyectado | 10.450 € | 9.150 € |

El cambio de 100 € afecta al saldo de partida y a cada uno de los doce
meses de la proyección. La diferencia en el saldo final es de 1.300 €.
La definición guardada permanece intacta. Guardar y consultar el escenario
conserva todos los apuntes bancarios. La cuenta común mantiene sus 800 €.

Las pruebas de [preferencias y permisos](web/tests/Feature/PersonalPlanningTest.php)
y [simulación](web/tests/Feature/SimulatorTest.php) cubren la privacidad
por persona y proyecto, la pérdida de acceso al salir, la consulta de
archivados y el rechazo de comparaciones que incluyan planes ajenos.

## Instalación y actualización

Las tres vías dieron la misma estructura en MySQL. Se comprobaron **52 tablas,
523 columnas, 142 claves foráneas, 17 restricciones de comprobación y
30 migraciones**.

1. Instalación desde cero mediante las migraciones de Laravel.
2. Importación del [DDL de la 1.9.0](web/database/ddl/smartwallet.mysql.sql)
   sobre una base vacía. Solo se insertaron los 30 registros técnicos.
3. Importación del DDL de la 1.8.0, commit `547e4f9`, seguida de la creación
   de datos ficticios y de la ejecución de la [migración 30](web/database/migrations/2026_12_22_000100_create_personal_planning_tables.php).

Para las importaciones de prueba se omitieron las sentencias de creación
y selección de la base persistente. Se compararon las definiciones de
MySQL y los metadatos de las columnas. Se excluyeron los contadores de
autoincremento y se normalizó la declaración redundante del juego de
caracteres cuando la intercalación era idéntica.

La actualización conservó las huellas SHA-256 de las **125 filas de las
49 tablas de datos anteriores**, los 29 registros técnicos y el saldo
de 3.542 €. Las dos tablas nuevas quedaron vacías. Repetir las migraciones
conservó la estructura y los datos. En otra comprobación se guardó un
escenario ficticio y se verificó que el método de reversión se detuvo
antes de eliminar ninguna tabla.

La [prueba automática del DDL](web/tests/Feature/InstallationSchemaTest.php)
ahora compara las definiciones completas de cada tabla con las migraciones.
Admite diferencias en el orden de declaración de índices independientes
y exige el mismo orden de columnas dentro de cada índice.

Para actualizar una instalación existente sigue la [guía de actualización](INSTALACION_LOCAL.md#actualizar-a-190-con-datos-existentes).
Conserva el volumen y los archivos de entorno. El DDL es exclusivo para
instalaciones vacías.

## Interfaz y accesibilidad

Se revisaron siete vistas con datos ficticios y axe-core 4.14.1 en el
contenedor temporal. Se combinaron Resumen, su editor, Evolución del
patrimonio y las vistas de lista, alta, edición y comparación del simulador
con ambos temas y cuatro tamaños de ventana en píxeles CSS.

- 360 × 760, 768 × 1.024, 1.440 × 900 y 720 × 450.
- La primera pasada encontró seis casos en los que la tabla con
  desplazamiento del simulador quedaba fuera del recorrido de teclado.
  Las tablas mensual y anual ahora reciben el foco y tienen nombres
  accesibles distintos. Las acciones de cada tarjeta identifican su escenario.
- Tras corregirlo, las **56 combinaciones** terminaron sin infracciones
  detectadas por axe, sin identificadores repetidos ni desbordamiento
  horizontal de la página. Cada página tenía un encabezado principal y
  una sola zona principal de contenido.
- En la aplicación de prueba se comprobó el orden con teclado, la cancelación
  con Escape y el retorno del foco. El panel, el patrimonio y el último
  cierre de la gráfica mostraron 13.970 €. Las flechas, Inicio y Fin
  permitieron recorrer los cierres.
- Se seleccionaron tres escenarios con la barra espaciadora. A 360 px
  se llegó a las dos tablas con Tab y se comprobó el desplazamiento
  mediante Av Pág y Fin con el foco visible.

Axe dejó comprobaciones de contraste para revisión manual. Se revisó
visualmente el foco. La ventana de 720 × 450 comprueba la redistribución
con la mitad del espacio de 1.440 × 900. El navegador integrado no cambió
la ampliación con el atajo de zoom. Queda pendiente comprobar el zoom
nativo al 200 %, un lector de pantalla y dispositivos físicos. Estas
comprobaciones no certifican la conformidad completa con WCAG.

## Pruebas y rendimiento

| Comprobación | Resultado local |
|---|---|
| PHPUnit 12.5.35 sobre MySQL temporal | 487 pruebas y 7.367 aserciones en 1 min 50 s |
| Dos pruebas de aceptación incluidas en la suite | 79 aserciones |
| Prueba del DDL incluida en la suite | 57 aserciones |
| Laravel Pint | 312 archivos correctos |
| Docker Compose, Blade y PowerShell | Configuración validada, vistas compiladas y scripts analizados |
| Vite 7.3.8 y Node | 23 módulos compilados y prueba de aislamiento de archivos privados superada |
| Calendario de Laravel | Fondos, créditos y recurrencias cada minuto. Papelera y limpieza de restablecimientos cada hora |
| [Banco de escala](PRUEBAS_RENDIMIENTO.md#planificación-en-190) | 20 de 20 objetivos superados con 1.000 y con 100.000 movimientos |

Con 100.000 movimientos, el cálculo de las tarjetas adicionales tardó
532,4 ms, el patrimonio de 60 meses 301,6 ms y la comparación de tres
escenarios de diez años 522,4 ms. Se midió el cálculo del servidor local.
El tiempo de carga en el HomeLab dependerá también del equipo y de la red.

La versión 1.9.0 coincide en `VERSION`, Laravel, el ejemplo de entorno,
la configuración local, los dos archivos de npm y el registro de cambios.
Se comprobó en la pantalla de acceso y en una sesión autenticada del
entorno de pruebas. El pie de entorno permanece oculto en producción.

### Repetir las pruebas

Desde la raíz de SmartWallet con Docker Desktop en marcha, ejecuta cada
comando por separado. El banco reconstruye exclusivamente la base temporal.

```powershell
.\scripts\test.ps1
.\scripts\benchmark.ps1 -Movements 1000
.\scripts\benchmark.ps1 -Movements 100000
```

La comparación de las tres instalaciones y el análisis del navegador
se realizaron por separado. El entorno de prueba de accesibilidad y sus
datos ficticios se descartaron al finalizar.
