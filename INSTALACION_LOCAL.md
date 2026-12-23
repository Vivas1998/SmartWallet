# Instalación local de SmartWallet

Antes de actualizar, revisa [la configuración privada de MySQL](SEGURIDAD_LOCAL.md).

Esta guía prepara SmartWallet para uso local con Docker. El procedimiento no crea
usuarios de demostración ni carga datos ficticios: la primera cuenta se registra
desde la propia aplicación.

Para preparar Windows desde cero, trasladar el código o migrar los datos desde
otra máquina, consulta [Instalación en otro equipo](INSTALACION_EN_OTRO_EQUIPO.md).

## Requisitos

- Windows 11 con Docker Desktop iniciado.
- Docker Compose v2, incluido en Docker Desktop.
- Puertos locales 8010, 5174, 3308 y 8026 disponibles, o puertos alternativos
  configurados en el archivo `.env` de la raíz.

No es necesario instalar PHP, Composer, Node.js ni MySQL en Windows.

## Primera puesta en marcha

Desde PowerShell, situado en la carpeta `2027-web-gastos`, ejecuta:

```powershell
.\scripts\start.ps1
```

El script realiza estas tareas:

1. Comprueba que Docker Compose está disponible.
2. Crea el `.env` de Docker desde `.env.example` si todavía no existe.
3. Construye la imagen PHP e inicia aplicación, programador, Vite, MySQL y
   Mailpit.
4. Espera hasta que MySQL, Laravel y Vite respondan correctamente.
5. Muestra las direcciones de la aplicación y del correo local.

En el primer arranque, el contenedor de la aplicación también crea `web/.env`,
genera una clave Laravel única y aplica todas las migraciones. La descarga inicial
de dependencias puede tardar varios minutos.

Como alternativa para recrear rápidamente una base completamente vacía, el
repositorio incluye el DDL consolidado del desarrollo actual. Debe usarse antes
del primer arranque y nunca sobre una base que ya contenga tablas:

```powershell
.\scripts\init-database-from-ddl.ps1
.\scripts\start.ps1
```

El inicializador arranca únicamente MySQL, se niega a continuar si encuentra una
base utilizada, importa `web/database/ddl/smartwallet.mysql.sql` y verifica el
historial de migraciones. La [1.9.0](ACEPTACION_1_9.md#instalación-y-actualización) contiene 52 tablas y 30 migraciones.
El DDL incluye la estructura, índices, claves foráneas e historial técnico
de migraciones. Las tablas de usuarios y finanzas empiezan vacías.

Después abre [http://localhost:8010/registro](http://localhost:8010/registro) y
crea la primera cuenta familiar. La aplicación no exige verificar el correo en la
versión local actual, pero el correo debe ser único.

## Servicios y puertos

| Servicio | Uso | Dirección predeterminada |
| --- | --- | --- |
| `app` | Laravel y SmartWallet | `http://localhost:8010` |
| `node` | Recursos CSS y JavaScript con Vite | `http://localhost:5174` |
| `mysql` | Base persistente de desarrollo | `127.0.0.1:3308` |
| `mailpit` | Correos locales de recuperación | `http://localhost:8026` |
| `scheduler` | Recurrencias, créditos, cuotas de fondos y limpieza de papelera | Sin puerto público |
| `mysql_test` | Base temporal de pruebas | Sin puerto público; apagada normalmente |

Los puertos se pueden modificar en el `.env` de la raíz antes de iniciar el
entorno. Por ejemplo:

```dotenv
SMARTWALLET_APP_PORT=8010
SMARTWALLET_VITE_PORT=5174
SMARTWALLET_MYSQL_PORT=3308
SMARTWALLET_MAILPIT_PORT=8026
```

El entorno comunica automáticamente el puerto elegido a Laravel y Vite, también
cuando se utiliza uno distinto del predeterminado.

## Actualizar a 1.9.0 con datos existentes

Sigue la [guía de actualización](INSTALACION_EN_OTRO_EQUIPO.md#7-actualizar-smartwallet-en-ese-equipo)
para guardar una copia y conservar los archivos de entorno y el volumen de MySQL.
En `web/.env` ajusta `APP_VERSION=1.9.0`. Desde la 1.6.0 se aplican seis
migraciones nuevas. Si vienes de una versión anterior, la 1.6.0 añade a la
1.5.0 o 1.5.1 la [migración 24](web/database/migrations/2026_12_16_000100_create_personal_movement_tables.php).
Esta crea tres tablas vacías para favoritos, borradores y filtros guardados.
Si vienes de la 1.4.0 o 1.4.1 se aplica antes la migración de adelantos.
Reserva el inicializador DDL para instalaciones vacías.

```powershell
.\scripts\start.ps1
docker compose exec -T app php artisan migrate:status
```

Comprueba que las 30 migraciones figuran como `Ran`. Desde la 1.7.0 se aplican
las migraciones 28 a 30. Desde la 1.7.1 se aplican la 29 y la 30. Desde la 1.8.0
solo se aplica la 30.

- La [25](REQUISITOS_1_7.md#bloque-1-comprobado-en-mysql-temporal), `2026_12_17_000100_create_advanced_budget_tables`, prepara los fondos y los eventos.
- La [26](REQUISITOS_1_7.md#bloque-3-cuotas-y-renovación-de-fondos), `2026_12_17_000200_add_budget_fund_schedule`, añade el mes procesado y el día de vencimiento de referencia a cada ciclo.
- La [27](REQUISITOS_1_7.md#bloque-7-integración-de-fondos-y-eventos), `2026_12_17_000300_add_budget_fund_carryovers`, permite registrar los traspasos entre ciclos consecutivos de un fondo.
- La [28](web/database/migrations/2026_12_20_000100_add_transfer_reimbursements.php), `2026_12_20_000100_add_transfer_reimbursements`, admite reembolsos enviados y recibidos en el historial sin reclasificar movimientos anteriores.
- La [29](web/database/migrations/2026_12_20_000200_create_statistics_preferences_table.php) crea una tabla para las preferencias personales de estadísticas.
- La [30](#planificación-de-la-190) añade las preferencias del resumen y los escenarios privados.

El arranque local recupera las cuotas pendientes tras migrar. Comprueba con
`docker compose exec -T app php artisan schedule:list` que aparece
`smartwallet:generate-funds` cada minuto y con `docker compose ps scheduler`
que el servicio está en ejecución. Abre **Presupuesto** y comprueba que ves
las cuatro pestañas y la versión 1.9.0 en el pie de página del entorno local.
En **Movimientos → Entre proyectos** comprueba que aparece la finalidad del envío.
Consulta el [resultado de la actualización de prueba](ACEPTACION_1_9.md#instalación-y-actualización).

Verifica el saldo de una cuenta conocida y abre **Movimientos**. Al guardar
un borrador debe subir el contador sin modificar el saldo de la cuenta.
Consulta la [aceptación de la actualización](ACEPTACION_1_6.md).

### Estadísticas de la 1.8.0

Para instalar el código que incluye Estadísticas sobre la 1.7.1, conserva
el volumen de MySQL y los dos archivos de entorno. Sigue los pasos de
[actualización](INSTALACION_EN_OTRO_EQUIPO.md#7-actualizar-smartwallet-en-ese-equipo).
La única migración adicional es
`2026_12_20_000200_create_statistics_preferences_table`. Crea la tabla
`statistics_preferences` vacía. Las instalaciones anteriores a 1.7.1
aplicarán también las migraciones que les falten.

Comprueba que `docker compose exec -T app php artisan migrate:status`
muestre 29 migraciones para 1.8.0 o 30 para 1.9.0. Abre **Informes**, verifica
las seis pestañas y contrasta el saldo de una cuenta conocida. Para probar
las preferencias, guarda un objetivo en **Indicadores**, vuelve a entrar
y comprueba que se conserva. Puedes quitarlo dejando el valor en blanco.

El DDL sirve solo para bases vacías. La [prueba de actualización](ACEPTACION_1_8.md#instalación-y-actualización)
compara la estructura y los datos antes y después de migrar.

### Planificación de la 1.9.0

Para actualizar desde 1.8.0 conserva los archivos de entorno y el volumen de
MySQL. Sigue la [guía de actualización](#actualizar-a-190-con-datos-existentes).
El arranque normal aplica solo la
[migración 30](web/database/migrations/2026_12_22_000100_create_personal_planning_tables.php).
Esta crea `dashboard_preferences` y `financial_scenarios` vacías. La consulta del
patrimonio y el simulador no requieren servicios ni importaciones adicionales.
Reserva el DDL para una base vacía.

Después de compilar los recursos, comprueba los tres recorridos.

1. Abre **Personalizar resumen** en un proyecto activo. Debes poder elegir
   entre doce bloques y guardar el orden. Recarga para comprobar que se mantiene.
2. En **Patrimonio → Evolución** selecciona el último cierre. Contrasta el
   desglose y el importe de la gráfica con el patrimonio actual usando el mismo
   filtro de cuentas archivadas.
3. En **Finanzas → Simulador → Nuevo escenario** introduce una referencia
   manual de 2.000 € de ingresos y 1.200 € de gastos mensuales durante doce
   meses. **Calcular vista previa** debe mostrar 9.600 € de ahorro sin guardar.

La [aceptación local](ACEPTACION_1_9.md) documenta la prueba con datos ficticios.

## Arrancar, detener y consultar el estado

Para arrancar o actualizar el entorno:

```powershell
.\scripts\start.ps1
```

Para detenerlo conservando toda la información:

```powershell
.\scripts\stop.ps1
```

Para consultar el estado de los contenedores:

```powershell
docker compose ps -a
```

Detener o recrear contenedores no borra la información. MySQL guarda los datos
reales en el volumen Docker `smartwallet_mysql_data`.

## Qué base de datos utiliza cada operación

SmartWallet mantiene dos bases deliberadamente separadas:

| Contexto | Servidor | Base | Persistencia |
| --- | --- | --- | --- |
| Aplicación local | `mysql` | `smartwallet` | Volumen `smartwallet_mysql_data` |
| Pruebas automáticas | `mysql_test` | `smartwallet_test` | Memoria temporal `tmpfs` |

La aplicación normal toma su configuración de `web/.env`. El lanzador de pruebas
sobrescribe expresamente el servidor y el nombre de la base, comprueba que el
entorno sea `testing` y exige que el nombre termine en `_test`.

Las pruebas se ejecutan únicamente con:

```powershell
.\scripts\test.ps1
```

`mysql_test` se inicia bajo demanda y se detiene siempre al finalizar, incluso si
una prueba falla. No contiene ni puede modificar los datos de `smartwallet`.

El banco de rendimiento utiliza las mismas protecciones y genera sus datos de
forma temporal. Para validar el objetivo máximo de 100.000 movimientos:

```powershell
.\scripts\benchmark.ps1 -Movements 100000
```

Sus recorridos, límites y último resultado validado están descritos en
[Pruebas de rendimiento y escala](PRUEBAS_RENDIMIENTO.md).

## Comprobación de una entrega

Antes de promover una candidata a versión final, ejecuta:

```powershell
.\scripts\release-check.ps1
```

El script comprueba que el identificador de versión sea coherente, valida Docker
Compose, arranca el entorno, revisa las migraciones y el formato PHP, compila los
recursos, ejecuta toda la suite en `smartwallet_test` y confirma que la pantalla de
acceso responda. No sustituye la revisión humana con zoom nativo al 200 % indicada
en [Liberación local de SmartWallet 1.2](LIBERACION_1_2.md).

## Correo local

Los mensajes de recuperación de contraseña se entregan a Mailpit y nunca salen a
Internet. Abre [http://localhost:8026](http://localhost:8026) para consultarlos.

## Diagnóstico básico

Si un servicio no llega a estar preparado:

```powershell
docker compose ps -a
docker compose logs app mysql node
```

Problemas habituales:

- **Docker no responde:** inicia Docker Desktop y repite `start.ps1`.
- **Puerto ocupado:** cambia únicamente el puerto correspondiente en `.env`.
- **La aplicación no muestra estilos:** comprueba que `node` figure como
  `healthy` y revisa `docker compose logs node`.
- **MySQL tarda en arrancar:** espera a que figure como `healthy`; el script de
  inicio ya realiza esta espera automáticamente.

## Conservación y eliminación de datos

La versión 1.2 local no realiza copias de seguridad automáticas. Mientras no se
elimine el volumen `smartwallet_mysql_data`, detener, reconstruir o sustituir un
contenedor conserva los datos.

`docker compose down` retira los contenedores y la red, pero conserva los
volúmenes. En cambio, añadir `--volumes` o `-v` elimina también la base de datos y
los datos no se pueden recuperar. Esa variante no debe utilizarse como operación
de mantenimiento habitual.

Las copias cifradas y la restauración probada se incorporarán cuando SmartWallet se
despliegue en el homelab.

## Seguridad del entorno local

Los puertos publicados por el entorno normal se limitan a `127.0.0.1`. Los
valores de MySQL incluidos son credenciales de desarrollo y no deben reutilizarse
en el homelab ni en un equipo accesible desde Internet.

La instalación desactiva la depuración. Consulta [claves y actualización local](SEGURIDAD_LOCAL.md) antes de actualizar un volumen existente.
Antes de cualquier despliegue se deben aplicar todas las condiciones descritas en
[Seguridad y privacidad](SEGURIDAD.md), especialmente HTTPS, modo producción,
cookies seguras, credenciales propias, copias cifradas y restauración probada.
