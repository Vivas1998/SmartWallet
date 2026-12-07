# Configuración privada de SmartWallet

## Instalación nueva en Windows

Ejecuta `.\scripts\start.ps1` o, si prefieres partir del DDL, primero `.\scripts\init-database-from-ddl.ps1`. Ambos llaman a `prepare-local.ps1`. Sin volumen previo generan dos contraseñas aleatorias independientes. El archivo privado `.env` de la raíz guarda SMARTWALLET_MYSQL_PASSWORD y SMARTWALLET_MYSQL_ROOT_PASSWORD. El archivo `web/.env` guarda DB_PASSWORD para Laravel. Restringe el acceso a estos dos archivos y evita compartir la salida de Docker Compose config o inspect.

## Actualización de un volumen existente

Antes de arrancar, guarda una copia comprobada y recupera las credenciales de la instalación anterior. En el archivo privado `.env` de la raíz completa SMARTWALLET_MYSQL_PASSWORD con la contraseña vigente de la aplicación y SMARTWALLET_MYSQL_ROOT_PASSWORD con la administrativa vigente. En `web/.env` conserva DB_PASSWORD, APP_KEY y tus demás ajustes. Ajusta APP_VERSION a VERSION, APP_DEBUG=false, LOG_STACK=daily y LOG_LEVEL=warning. Ejecuta el inicio habitual. Si utilizas Compose directamente, prepara primero los archivos privados. Evita definir variables contradictorias en la terminal.

Estas variables inicializan una base vacía. Para rotar credenciales en una base existente hay que cambiarlas también dentro de MySQL y recrear los servicios afectados. Conserva el volumen y prueba la restauración antes del cambio. Sustituye cualquier valor de ejemplo reutilizado en entornos compartidos.

## Registros y copias

Los canales habituales omiten el texto libre y el contexto de las excepciones. Conservan la clase y ubicación del error o una huella del evento para correlacionar fallos. El canal diario rota a los 14 días por defecto. Revisa por separado registros anteriores, errores del proxy, descargas y copias. Guarda SQL fuera del repositorio con permisos restringidos. La instalación deja de crear usuarios de demostración. Revisa por separado las cuentas que ya existían.

## Recuperación y dispositivos desde 1.3.5

Desde 1.3.8 reinicia la aplicación y el planificador tras modificar el entorno. En desarrollo se conserva el puerto de Compose al generar enlaces y se silencia el registro de peticiones del servidor integrado para evitar guardar rutas de recuperación.

Configura APP_URL con la dirección exacta que usa la familia, incluido el puerto. Solo se aceptan ese host y los nombres de bucle local. En Compose de desarrollo se usa localhost. En Debian revisa application.env antes de desplegar. Restringe también el servidor virtual del proxy y evita registrar las URL de recuperación. Los enlaces emitidos antes de actualizar dejan de funcionar. Solicita uno nuevo. Al revocar una sesión se invalidan todos los permisos de «Recordarme» de la cuenta. Las demás sesiones activas que se hayan conservado siguen abiertas. Ante una pérdida, cierra todas las demás sesiones.

## Recursos web desde 1.3.6

Node monta los recursos, los manifiestos de paquetes, la configuración de Vite y la carpeta pública para generar la compilación. Los archivos de bloqueo se montan en lectura. Actualiza las dependencias desde un entorno de mantenimiento y conserva los archivos de bloqueo. Ejecuta `docker compose run --rm --no-deps node node tests/vite-security.mjs` para probar el aislamiento con archivos ficticios. En el servidor usa únicamente la compilación de producción.

## Papelera e historial desde 1.3.7

Cuando vence la papelera, cada entrada del historial del movimiento conserva la persona o el sistema, la fecha del evento, la operación, los importes anterior y posterior que correspondan y los identificadores internos. Se retiran las demás propiedades de todas sus instantáneas. Esto incluye ambos apuntes de las transferencias. Las series, avisos, otros objetos, copias y exportaciones tienen vida propia.

Para movimientos eliminados antes de actualizar, ejecuta primero `php artisan smartwallet:minimize-history` en el contenedor de aplicación. Muestra el número de eventos afectados sin modificar nada. Tras verificar una copia, `php artisan smartwallet:minimize-history --apply` aplica la misma reducción de forma irreversible. Puedes repetir la vista previa para comprobar que quedan cero.

El planificador procesa atrasos por lotes. Déjalo activo para completar todas las apariciones. Se limita la frecuencia de consultas costosas por usuario. La reanudación manual de una serie ordinaria con una pausa superior a 100 apariciones puede requerir pulsar Reanudar varias veces para registrar las omisiones.

## Separación de servicios desde 1.3.8

### Comprobación de la entrega

La instalación de prueba desde el DDL arrancó con 22 migraciones registradas. Se comprobó la creación de credenciales, el acceso, la revocación y el restablecimiento mediante Mailpit. Las auditorías de los archivos de bloqueo no indicaron vulnerabilidades conocidas el 7 de diciembre de 2026. Repite las comprobaciones después de actualizar dependencias o cambiar el despliegue.

### Ejecución y permisos

Reconstruye con `.\scripts\start.ps1`. En el entorno Windows previsto, PHP sirve las peticiones y ejecuta tareas como www-data. La instalación de dependencias y preparación de permisos al arrancar aún requieren privilegios en desarrollo. Node ejecuta Vite como node en otra red. Comprueba permisos de escritura en storage y bootstrap/cache para www-data y en public para node si usas montajes Linux. No concedas permisos globales a toda la carpeta.

Usa `.\scripts\test.ps1` y `.\scripts\benchmark.ps1`. El servicio temporal test_runner dispone de su propio volumen de dependencias, clave efímera, archivos seleccionados y red con mysql_test. Sus credenciales desechables solo sirven para pruebas. Los servicios ordinarios conservan sus credenciales, volumen y puerto de MySQL en bucle local. La separación de redes limita el acceso directo entre servicios. Mantén protegido también el equipo anfitrión.

Para desplegar, separa el usuario de migraciones del usuario de ejecución. Prueba primero en una réplica los permisos SELECT, INSERT, UPDATE y DELETE sobre el esquema de la aplicación. Restringe después por tabla según el uso. El historial requiere actualizar las instantáneas al purgar. Reserva CREATE, ALTER, INDEX y demás permisos estructurales para el trabajo puntual de despliegue. Verifica los permisos efectivos con SHOW GRANTS. Esta separación de identidades SQL requiere configuración en el servidor. No se cambia automáticamente ningún usuario existente.
