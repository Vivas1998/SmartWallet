# Roles y permisos de SmartWallet

Revisión del 5 de diciembre de 2026 sobre el código de 1.3.2. La propuesta
está pendiente de decisión. Los permisos se asignan por proyecto.

## Qué existe en 1.3.2

Hay dos roles almacenados, Propietario y Miembro. La identidad del creador se
guarda aparte. Al pulsar **Hacer propietario**, un miembro recibe los mismos
permisos de gestión que el creador. Otro propietario puede degradarlo o
retirarle el acceso. El creador conserva siempre su rol y su pertenencia.

## Propuesta para comparar

Mostrar **Propietario** para el creador y **Administrador** para el resto de
propietarios permite distinguir quién está protegido y conservar los permisos
existentes. **Miembro** mantiene sus facultades. **Lector** sería nuevo.
La tabla refleja los permisos actuales de los tres primeros perfiles bajo
esos nombres propuestos. La columna Lector es una recomendación.

| Permiso en un proyecto activo | Propietario | Administrador | Miembro | Lector |
|---|:---:|:---:|:---:|:---:|
| Consultar saldos, patrimonio, movimientos, presupuestos e informes | Sí | Sí | Sí | Sí |
| Consultar calendario, objetivos, créditos y simular amortizaciones sin guardar | Sí | Sí | Sí | Sí |
| Consultar nombres y roles de participantes | Sí | Sí | Sí | Sí |
| Ver correos de participantes, historial detallado y papelera | Sí | Sí | Sí | No |
| Exportar movimientos activos a CSV | Sí | Sí | Sí | No |
| Exportar la papelera a CSV | Sí | Sí | No | No |
| Registrar, corregir, retirar y restaurar movimientos de cualquier miembro | Sí | Sí | Sí | No |
| Registrar devoluciones, transferencias internas y movimientos de inversión | Sí | Sí | Sí | No |
| Gestionar planificaciones puntuales y sus vencimientos | Sí | Sí | Sí | No |
| Crear etiquetas y rellenar campos personalizados | Sí | Sí | Sí | No |
| Aportar a objetivos existentes y registrar cuotas ordinarias de créditos | Sí | Sí | Sí | No |
| Registrar o corregir transferencias puntuales entre proyectos | Sí | Sí | Sí | No |
| Administrar cuentas, categorías, subcategorías, etiquetas y campos | Sí | Sí | No | No |
| Modificar presupuestos y asignar el sobrante del cierre mensual | Sí | Sí | No | No |
| Administrar objetivos, créditos, amortizaciones anticipadas y correcciones de pagos | Sí | Sí | No | No |
| Gestionar recurrencias, incluidas las transferencias programadas desde el proyecto | Sí | Sí | No | No |
| Configurar, archivar y reactivar el proyecto | Sí | Sí | No | No |
| Añadir usuarios registrados, cambiar roles y retirar accesos salvo al creador | Sí | Sí | No | No |
| Degradar o expulsar al creador | No | No | No | No |
| Poder ser degradado o expulsado | No | Sí | Sí | Sí |

## Reglas que afectan a la tabla

- Un usuario puede crear su propio proyecto y ser su propietario aunque tenga
  un rol inferior en otro. Un proyecto archivado queda en modo de consulta
  hasta que una persona autorizada lo reactive.
- Las transferencias puntuales requieren poder registrar movimientos en ambos
  proyectos. Para programarlas se exige además administrar recurrencias en
  origen. Un propietario de cualquiera de los proyectos activos puede pausar
  una serie. Cada persona solo ve las cuentas de los proyectos a los que pertenece.
- Los pagos de créditos y las transferencias vinculadas se corrigen desde sus
  apartados. Los permisos sobre movimientos ordinarios no anulan estas reglas.
- Hoy un propietario delegado puede salir por su cuenta. El miembro necesita
  que un propietario lo retire. El creador no puede salir. La atribución
  histórica se conserva al retirar el acceso.

## Decisiones pendientes

1. **Administración delegada.** Mantener la capacidad actual de promover y
   retirar a otros administradores da al delegado todos los permisos pedidos.
   Si se quiere reservar esa facultad al creador, habría que limitarla también
   en el servidor. Un cuarto nivel separado tendría sentido si se desean dos
   tipos de delegados con permisos diferentes.
2. **Consulta.** Se propone que el lector vea las finanzas completas, incluidos
   conceptos y notas de los movimientos activos. Limitar correos, CSV, papelera
   e historial reduce la exposición de datos personales y valores anteriores.
   Para aplicarlo habría que separar los permisos que hoy dependen de
   `view` y comprobar también el resumen, la actividad reciente y las rutas directas.
3. **Salida voluntaria.** Se propone permitir que cualquier participante
   excepto el creador abandone un proyecto activo por sí mismo.
4. **Altas.** Se propone elegir el rol al añadir a alguien, para poder dar
   acceso de lectura desde el primer momento. Actualmente se entra como miembro.

## Referencias del código

- [Política del proyecto](web/app/Policies/ProjectPolicy.php) y [roles actuales](web/app/Enums/ProjectRole.php).
- [Cambios de rol](web/app/Actions/ProjectMembers/UpdateProjectMemberRole.php) y [retirada de acceso](web/app/Actions/ProjectMembers/RemoveProjectMember.php).
- [Créditos](web/app/Http/Controllers/LoanController.php), [exportaciones](web/app/Http/Controllers/MovementExportController.php) y [transferencias programadas](web/app/Actions/Recurrences/ScheduleProjectTransfers.php).
- [Revisión de seguridad pendiente](FUNCIONES.md#revisión-de-seguridad).
