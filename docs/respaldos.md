# Respaldos

El hosting no muestra respaldos automáticos (revisado en diciembre de 2026):
la app respalda la base cada noche en el servidor y tú bajas una copia, con
las fotos, a tu equipo. Una copia que solo vive en la cuenta del hosting no
sirve si se pierde la cuenta.

## Qué se respalda

- **La base.** Cada noche a las 03:00, hora del taller, el cron de
  `schedule:run` ([paso 8](despliegue.md#primera-vez) de la instalación) corre
  [`backup:create`](../app/Console/Commands/CreateBackup.php). Escribe en
  `taller/storage/app/backups/` un volcado `taller-AAAAMMDD-HHMMSS.sql.gz`,
  que se restaura con phpMyAdmin o con `mysql`, y su manifiesto `.json`:
  - filas y huella de cada tabla;
  - el sha256 del volcado;
  - el release y la versión de MySQL;
  - cuántas fotos había.

  El volcado se hace en PHP, porque sin SSH no hay `mysqldump`. Lee toda la
  base en un mismo instante y en UTC. Las sesiones y la caché van sin datos.
  En el hosting se guardan los 14 más nuevos (`BACKUP_KEEP` en el `.env`
  para cambiarlo).
- **Las fotos**, `storage/app/private/photos/`. No se copian dentro del
  hosting, porque ocuparían el doble: se bajan tal cual. Una foto nunca se
  modifica; cada foto nueva es un archivo nuevo.
- **El `.env` no.** Tiene la contraseña de la base y el `APP_KEY`: guarda su
  contenido completo en tu gestor de contraseñas al crearlo y cada vez que lo
  cambies. Si aun así se pierde, se rehace con la
  [plantilla](despliegue.md#plantilla-de-env). Un `APP_KEY` nuevo solo cierra
  las sesiones abiertas, porque las contraseñas de los usuarios no dependen de
  él.

## Bajarlos a tu equipo

Al menos una vez por semana:

```bash
scripts/backup/pull.sh
```

- Usa el mismo `.env.deploy` que el despliegue. `lftp` pide la contraseña del
  FTP, que no se guarda.
- Guarda en `~/Respaldos/taller`, o en la carpeta de `BACKUP_DIR` en
  `.env.deploy`: `db/` con los volcados y `photos/` con las fotos. Si usas
  Time Machine, esa carpeta queda también en sus copias.
- Solo baja lo nuevo y lo que aquí no coincide en tamaño o fecha, por ejemplo
  una bajada cortada. Nunca borra nada aquí: conserva los volcados que el
  hosting ya rotó y las fotos que se eliminaron en la app.
- Al terminar revisa el sha256 del volcado más nuevo. Si ese respaldo tiene
  más de 2 días, avisa y termina con error: el cron no está corriendo.

## Probar que se restaura

Una vez al mes, y después de un despliegue que cambie la base:

```bash
scripts/backup/restore-test.sh
```

- Levanta un MySQL 8.0 desechable en Docker, con otra zona horaria a
  propósito, y carga el volcado más nuevo de tu carpeta. No toca tu base de
  desarrollo.
- Después corre [`backup:verify`](../app/Console/Commands/VerifyBackup.php):
  compara cada tabla con el manifiesto (filas y huella) y revisa que cada
  foto registrada tenga sus dos archivos en tu copia.
- Si todo está bien, termina con «El respaldo coincide». Si no, dice qué
  tabla o qué fotos fallan.
- Para probar uno en particular, pásale su manifiesto:
  `scripts/backup/restore-test.sh ~/Respaldos/taller/db/taller-….json`.

Necesita Docker y la imagen de la app, igual que el entorno local.

## Restaurar en el hosting

Hazlo fuera del horario del taller. Todo lo que se capturó después del
respaldo se pierde, así que antes revisa la fecha del respaldo que vas a usar.

### La base

Por ejemplo, si se borraron o dañaron datos, o si una migración salió mal.

1. **Mantenimiento.** En el Administrador de archivos crea
   `taller/storage/framework/down` con este contenido. Es el mismo archivo
   que deja `upload.sh`: desde ahí la app responde `503`.

   ```json
   {"except":[],"redirect":null,"retry":60,"refresh":null,"secret":null,"status":503,"template":null}
   ```

2. **Vaciar la base.** phpMyAdmin → la base del taller → Estructura →
   marca todas las tablas → Eliminar. En la confirmación, desmarca la
   revisión de llaves foráneas. Así no queda ninguna tabla que el respaldo no
   tenía.
3. **Importar.** phpMyAdmin → la base → Importar → el `.sql.gz`. phpMyAdmin
   lo descomprime y muestra su límite de subida junto al botón. El volcado
   va comprimido y no lleva las fotos: es mucho más chico que ese límite.
4. **Terminar.** En el Administrador de archivos borra
   `taller/storage/app/deploy/applied`. Al minuto, el cron de `deploy:finish`
   vuelve a aplicar el release actual: corre las migraciones posteriores al
   respaldo, si las hay, y quita el mantenimiento.

### Las fotos

Desde tu equipo, en la raíz del proyecto. Sube solo las que faltan en el
hosting: no reemplaza ni borra nada.

```bash
source .env.deploy && lftp -u "$FTP_USER" -e "set ftp:ssl-force yes; set ftp:ssl-protect-data yes; mirror -R --only-missing --no-perms --parallel=3 ${BACKUP_DIR:-$HOME/Respaldos/taller}/photos $FTP_DIR/storage/app/private/photos; quit" "ftp://$FTP_HOST"
```

### Si se pierde la cuenta

Sigue la [primera instalación](despliegue.md#primera-vez) con estos
cambios:

- En el paso 4, después de crear la base, impórtale el volcado más nuevo con
  phpMyAdmin.
- En el paso 5, usa el `.env` de tu gestor de contraseñas con los datos de la
  base nueva.
- Antes del cron del paso 8, sube las fotos como en la sección anterior.
- Sáltate el paso 9: los usuarios vienen en el respaldo.

## En la primera instalación

Comprueba que la importación funciona en el hosting real, no solo en el
ensayo local, porque phpMyAdmin solo se puede probar allá:

1. Espera al primer respaldo nocturno.
2. Crea una segunda base vacía, por ejemplo `cuenta_prueba`.
3. Impórtale el `.sql.gz` con phpMyAdmin.
4. Compara las filas de algunas tablas con el manifiesto.
5. Borra esa base.
