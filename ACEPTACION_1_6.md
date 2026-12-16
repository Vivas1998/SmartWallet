# SmartWallet 1.6.0 · Aceptación de Movimientos avanzados

**16 de diciembre de 2026 · Bloque 7 de 7 completado en desarrollo local.**
Se comprobaron las [doce decisiones](REQUISITOS_1_6.md#doce-decisiones-confirmadas)
en un proyecto Docker independiente, con PHP 8.5.13, Laravel 13.45.0 y MySQL
8.4.11 en memoria. Todos los datos eran ficticios. La base, el volumen y la
instalación habituales no participaron en las pruebas.

## Recorrido de la frutería

La [prueba de aceptación](web/tests/Feature/AdvancedMovementAcceptanceTest.php)
usa las rutas de la aplicación para enlazar las cuatro funciones en un proyecto.
Efectivo empieza con 100 €, Banco con 500 € y el presupuesto mensual con 1.000 €.

| Paso | Resultado comprobado |
|---|---|
| Guardar un favorito de importe variable y dejar la compra sin importe en Borradores | Efectivo conserva 100 €. Hay cero movimientos. |
| Retomar el borrador en otra sesión y confirmar 8 € | Efectivo queda en 92 € y desaparece el borrador. |
| Añadir una segunda compra de 12 € | Quedan 80 € en Efectivo. |
| Guardar y aplicar el filtro de Alimentación de los últimos 30 días | A fecha de 16/12/2026 se recuperan las dos compras del intervalo 17/11/2026 a 16/12/2026, ambos incluidos. |
| Seleccionar ambas y corregir su cuenta a Banco | Efectivo recupera los 100 €. Los saldos de Banco bajo cada compra son 492 € y 480 €. El gasto mensual sigue en 20 €. |
| Reabrir el filtro y exportar esa vista a CSV | Las dos compras figuran en Banco. Se conservan el favorito original, el filtro y dos apuntes bancarios. |

Las pruebas de [datos privados](web/tests/Feature/PersonalMovementItemsTest.php)
y [confirmación de lotes](web/tests/Feature/ConfirmMovementBatchTest.php)
cubren la separación por usuario y proyecto, los cambios de rol, la pérdida
de acceso, los reintentos y la reversión de la operación completa si falla
la auditoría. Véanse las [pruebas con sesiones simultáneas](REQUISITOS_1_6.md#bloque-6-confirmación-y-auditoría).

## Instalación limpia y actualización

Se contrastaron tres esquemas en el servidor temporal. Las tres rutas dieron
**43 tablas, 120 claves foráneas, 3 restricciones de comprobación y 24
migraciones**. Se compararon las definiciones de las tablas, incluidos columnas
e índices, ignorando los contadores de autoincremento y la declaración redundante
del juego de caracteres de la misma intercalación.

1. Laravel creó una base desde cero mediante las 24 migraciones.
2. En otro esquema vacío se importó el [DDL de la 1.6.0](web/database/ddl/smartwallet.mysql.sql)
   adaptando el nombre de la base temporal. Solo se insertó el historial de
   migraciones. Ejecutar el migrador después no añadió nada.
3. En un tercer esquema se importó el DDL de la 1.5.1 (`d84a649`). Se crearon
   dos usuarios, un proyecto, dos cuentas y dos compras. El arranque del migrador
   aplicó únicamente [la migración 24](web/database/migrations/2026_12_16_000100_create_personal_movement_tables.php).
   Las huellas SHA-256 por tabla confirmaron la conservación de las 126 filas
   de las 39 tablas anteriores ajenas al historial de migraciones. Las 23 entradas
   técnicas originales permanecieron idénticas. Efectivo conservó 80 € y las
   tres tablas nuevas quedaron vacías. La segunda ejecución encontró cero
   migraciones pendientes.

La comprobación se limita al entorno local aislado y al proceso de migración.
Para actualizar una instalación con datos sigue la
[guía de actualización](INSTALACION_EN_OTRO_EQUIPO.md#7-actualizar-smartwallet-en-ese-equipo).
Reserva el inicializador DDL para una base vacía.

## Interfaz y accesibilidad

Se realizaron 112 análisis con Chrome 159 y axe-core 4.14.1. Cada una de las
14 vistas o estados se revisó en claro y oscuro, en ventanas de 360, 768 y
1.440 px y en una ventana de 1.440 px con zoom nativo al 200 % (708 × 450 px
de contenido CSS). Se usaron perfiles temporales. Las ventanas pequeñas
simulan el ancho disponible en móvil y tableta.

- Se revisaron el acceso, la lista con **Mis filtros** desplegado, el resultado
  del filtro, su alta y edición, la lista, alta y edición de favoritos, la
  compra desde un favorito, la lista y reanudación de borradores y los tres
  pasos de la edición en lote.
- Las reglas automáticas A y AA ejecutadas no señalaron infracciones. Se
  comprobó que hubiera un encabezado principal, una región principal,
  identificadores únicos y ausencia de desbordamiento horizontal global.
- Se comprobó el foco al seleccionar, entrar en el editor, revisar y cancelar.
  También se recorrieron con Tab y Mayús+Tab las 30 casillas de gastos en el
  proyecto grande a 360, 768 y 1.440 px. El foco permaneció visible.
- Se revisaron por separado avisos que la herramienta no pudo resolver sola,
  como el nombre accesible «Cerrar aviso» y el contraste de la cabecera y
  las acciones del listado. Entre los 14 elementos medidos por tema, la
  relación mínima fue de 4,70 a 1 en claro y 8,49 a 1 en oscuro.

La revisión automatizada cubre los recorridos indicados. Quedan fuera las
pruebas con lectores de pantalla y dispositivos físicos.

## Pruebas y rendimiento

- Laravel superó **281 pruebas con 3.823 comprobaciones**. Pint validó 234
  archivos. Se compilaron las vistas Blade y los recursos de Vite. La prueba
  de Vite sirvió los recursos públicos y bloqueó los archivos privados ficticios.
- El [banco de escala](PRUEBAS_RENDIMIENTO.md#movimientos-avanzados-en-160)
  completó diez recorridos con 1.000 y 100.000 movimientos. Además de los
  tiempos se verificaron los saldos, la referencia compartida del lote y la
  protección ante el reenvío de una confirmación.

Para repetir la parte automatizada en una instalación local preparada, desde
la raíz del proyecto y con Docker en ejecución, usa los comandos siguientes.

```powershell
.\scripts\test.ps1
.\scripts\benchmark.ps1 -Movements 100000
```

Ambos lanzadores usan la base temporal de pruebas. Los análisis en Chrome y
la comparación de instalaciones se hicieron por separado. Publicar el código
en GitHub y actualizar un servidor son operaciones independientes.
