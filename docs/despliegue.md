# Despliegue

Producción es un hosting compartido con cPanel (HostGator) **sin SSH**: no hay
terminal ni SFTP. Por eso el release se arma en local, se sube por FTP con
TLS y un cron del servidor termina el despliegue: migra la base y saca la app
de mantenimiento.

Lo que se comprobó en el hosting (diciembre de 2026):

- PHP 8.5 disponible, asignable solo al subdominio. Los límites que trae en
  otras versiones (512 MB de memoria y 64 MB por subida) alcanzan para las fotos.
- MySQL 8.0. CI prueba contra esa versión (`compose.yaml` usa 8.4 en local).
- Certificado comodín para el dominio; AutoSSL instala además uno propio en
  cada subdominio nuevo. «Force HTTPS Redirect» se activa por dominio.
- El Administrador MultiPHP escribe la versión de PHP del subdominio en el
  `.htaccess` de su raíz ([el `.htaccess` de `public/`](#el-htaccess-de-public)).
- FTP con TLS. El certificado es de `*.hostgator.mx`, así que hay que
  conectarse con el nombre del servidor, no con el dominio.
- Cron cada minuto, con PHP por versión (`/usr/local/bin/ea-php85`).
- Sin respaldos automáticos a la vista: los respaldos son tarea nuestra
  ([respaldos](respaldos.md)).

## Cómo funciona

1. [`scripts/deploy/build.sh`](../scripts/deploy/build.sh) arma
   `.deploy/release`. Toma el commit (con `git archive`, sin tu `.env` ni
   `public/hot`), instala `vendor` sin dependencias de desarrollo con el PHP
   8.5 del contenedor y compila el frontend. Los archivos que no cambiaron
   conservan la fecha del release anterior para que la subida mande solo lo
   nuevo.
2. [`scripts/deploy/upload.sh`](../scripts/deploy/upload.sh) sube con
   `lftp`, en este orden:
   1. `storage/framework/down`: desde ahí la app responde `503`.
   2. El código. Lo que ya no está en el release se borra del servidor.
   3. `public/`, sin borrar los assets anteriores (una pestaña abierta todavía
      los pide). `public/.htaccess` se sube combinado con lo que cPanel
      escribió en el del servidor ([abajo](#el-htaccess-de-public)), y
      `public/build/manifest.json` va después de los assets.
   4. `RELEASE`, al final.
3. El cron corre `php artisan deploy:finish` cada minuto
   ([comando](../app/Console/Commands/FinishDeployment.php)). Si el `RELEASE`
   es nuevo, revisa que PHP tenga `pdo_mysql`, `mbstring`, `fileinfo`, `zlib`
   y `gd` con WebP, migra y quita el mantenimiento. Si algo falla, la app se queda en
   mantenimiento, el motivo queda en `storage/app/deploy/failed` y ese release
   no se reintenta.
4. El script espera hasta 3 minutos a que la API responda con el frontend
   nuevo (`X-App-Version`).

La subida nunca toca `.env` ni lo que hay en `storage/` (fotos, logs,
sesiones); de `storage/` solo crea las carpetas que falten.

## El `.htaccess` de `public/`

Al elegir PHP 8.5 para el subdominio, el Administrador MultiPHP escribe en
`taller/public/.htaccess` el bloque que manda los `.php` a esa versión:

```apache
# php -- BEGIN cPanel-generated handler, do not edit
# Set the “ea-php85” package as the default “PHP” programming language.
<IfModule mime_module>
  AddHandler application/x-httpd-ea-php85___lsphp .php .php8 .phtml
</IfModule>
# php -- END cPanel-generated handler, do not edit
```

Ese archivo es también el de Laravel (las reglas que mandan todo a
`index.php`), así que ninguno de los dos puede reemplazar al otro: sin el
bloque, la app corre con el PHP de la cuenta; sin las reglas, la API da `404`.
Por eso `upload.sh` no lo sube por fecha: baja el del servidor y
[`scripts/deploy/htaccess.sh`](../scripts/deploy/htaccess.sh) sube el del
release con los bloques `BEGIN/END cPanel-generated` (el handler y, si se usa
el Editor INI, sus directivas) añadidos al final. Lo demás que tuviera el del
servidor se pierde: el del repositorio manda. En la primera subida no hay
nada que conservar y va el del release tal cual. Si la combinación falla, la
subida se detiene antes del `RELEASE` y la app sigue en mantenimiento.

Si más adelante cambias la versión de PHP en MultiPHP, la siguiente subida
conserva el bloque nuevo.

## Primera vez

En cPanel:

1. **Subdominio.** Dominios → Crear un dominio nuevo: `taller.example.com`,
   sin compartir la raíz con el dominio principal, y con raíz
   `taller/public`. La app queda en `~/taller`, fuera de `public_html` y de la
   carpeta del sitio, así que `.env`, `vendor/` y las fotos no tienen URL.
2. **PHP.** Administrador MultiPHP → el subdominio → PHP 8.5 (`ea-php85`).
   Los demás dominios se quedan como están.
   cPanel escribe la versión en `taller/public/.htaccess`; la subida lo
   respeta ([el `.htaccess` de `public/`](#el-htaccess-de-public)).
3. **HTTPS.** Dominios → activa «Force HTTPS Redirect» en el subdominio. La
   app manda HSTS en las respuestas por HTTPS.

   El interruptor sigue deshabilitado hasta que AutoSSL instala el
   certificado del subdominio (SSL/TLS Status), y puede seguir así un rato
   después. Si `https://` ya funciona y no se habilita, actívalo desde la
   consola del navegador, con cPanel abierto en esa pestaña; es la misma
   llamada que hace el interruptor:

   ```js
   fetch(location.pathname.split('/frontend/')[0] + '/execute/SSL/toggle_ssl_redirect_for_domains', {
       method: 'POST',
       body: new URLSearchParams({ domains: 'taller.example.com', state: '1' }),
   }).then((response) => response.json())
   ```

   Apache tarda alrededor de un minuto en aplicar la redirección.
4. **Base de datos.** Database Wizard: una base y un usuario con todos los
   privilegios sobre esa base. cPanel les antepone el usuario de la cuenta
   (`cuenta_taller`). Guarda la contraseña en tu gestor de contraseñas.
5. **Cron.** Trabajos de cron → «Una vez por minuto», dos trabajos. La ruta
   es la de «Directorio principal» en cPanel.

   ```bash
   cd /home/cuenta/taller && /usr/local/bin/ea-php85 artisan deploy:finish >/dev/null 2>&1
   cd /home/cuenta/taller && /usr/local/bin/ea-php85 artisan schedule:run >/dev/null 2>&1
   ```

   Van antes de la primera subida: hasta entonces fallan sin hacer nada (aún
   no hay `artisan`), y así la primera subida termina sola y `upload.sh`
   puede comprobarla. `schedule:run` hace además el respaldo de la base cada
   noche ([respaldos](respaldos.md)).

En tu equipo:

6. **`.env.deploy`**, en la raíz del proyecto (Git lo ignora). No lleva la
   contraseña: `lftp` la pide en cada subida.

   ```bash
   # Nombre del servidor (cPanel → Información del servidor) + .hostgator.mx
   FTP_HOST=sh00000.hostgator.mx
   FTP_USER=cuenta
   FTP_DIR=taller
   APP_URL=https://taller.example.com
   # Opcional: dónde guarda scripts/backup/pull.sh (por omisión ~/Respaldos/taller)
   # BACKUP_DIR="$HOME/Respaldos/taller"
   ```

7. **`.env`.** Llena la [plantilla](#plantilla-de-env) en
   `.env.production`, en la raíz del proyecto (Git la ignora), y súbela como
   `taller/.env` con permisos `600`. `lftp` pide la contraseña de FTP:

   ```bash
   source .env.deploy && lftp -c "set cmd:fail-exit yes; set ftp:ssl-force yes; set ftp:ssl-protect-data yes; set ssl:verify-certificate yes; open -u $FTP_USER ftp://$FTP_HOST; put .env.production -o ${FTP_DIR:-taller}/.env; chmod 600 ${FTP_DIR:-taller}/.env"
   ```

   O desde el Administrador de archivos de cPanel. Si la contraseña de la
   base lleva `#`, `$` o espacios, ponla entre comillas simples
   (`DB_PASSWORD='…'`), que toman todo literal; solo no puede llevar `'`.
   Guarda también el contenido del `.env` en tu gestor de contraseñas: los
   respaldos no lo incluyen.
8. **Primera subida.** Necesita `lftp` (`brew install lftp`) y el contenedor
   `app` corriendo. Sube unos 8,000 archivos y tarda unos minutos. Al minuto
   de terminar, el cron migra la base vacía y saca la app de mantenimiento, y
   el script lo confirma.

   ```bash
   scripts/deploy/build.sh
   scripts/deploy/upload.sh
   ```

   En el primer minuto, `schedule:run` puede dejar en el log un error de la
   tabla `cache`, que aún no existe mientras `deploy:finish` migra: es
   inofensivo.

9. **Primer usuario.** En tu equipo, el comando pide nombre, correo y
   contraseña, y en lugar de crear el usuario imprime el `INSERT` con la
   contraseña ya cifrada. Pégalo en phpMyAdmin → la base del taller → SQL.

   ```bash
   docker compose exec app php artisan user:create --sql
   ```

10. **Comprobar.** Entra al subdominio por `http://` (debe pasar a
    `https://`), inicia sesión, sube una foto tomada con la tablet y abre un
    link del portal en el celular. Al día siguiente, baja el primer respaldo
    y prueba la importación ([respaldos](respaldos.md#en-la-primera-instalación)).

## Plantilla de `.env`

```bash
APP_NAME="Taller"
APP_ENV=production
# docker compose exec app php artisan key:generate --show
APP_KEY=
APP_DEBUG=false
APP_URL=https://taller.example.com
APP_LOCALE=es
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=cuenta_taller
DB_USERNAME=cuenta_taller
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=log

TAX_RATE=0.16
WORKSHOP_TIMEZONE=America/Mexico_City
WORKSHOP_NAME=
WORKSHOP_SHORT_NAME=
WORKSHOP_PHONE=
```

## Cada despliegue

```bash
scripts/deploy/build.sh
scripts/deploy/upload.sh --dry-run
scripts/deploy/upload.sh
```

- `--dry-run` muestra qué subiría y qué borraría, sin tocar nada (necesita
  que ya exista la carpeta: no sirve antes de la primera subida).
- `build.sh` exige el árbol limpio: el release sale del commit. Con una
  etiqueta o commit (`scripts/deploy/build.sh v1.2.0`) arma esa versión; así
  se vuelve a una anterior. Las migraciones no se revierten solas: si la
  versión nueva cambió la base, revisa antes de volver.
- Mientras sube, la app responde `503` (mantenimiento) y la app del iPad
  muestra el error. Conviene desplegar fuera del horario del taller.

## Si algo falla

- **Sigue en mantenimiento.** En el Administrador de archivos,
  `taller/storage/app/deploy/failed` dice el motivo, y `taller/storage/logs/`
  tiene el detalle. Corrige, haz commit y despliega otra vez: un release nuevo
  sí se intenta.
- **Se cortó la subida.** Vuelve a correr `upload.sh`: manda lo que faltó y
  la app sigue en mantenimiento mientras tanto.
- **La API da `404` o la app corre con otro PHP.** Revisa
  `taller/public/.htaccess` en el Administrador de archivos: debe tener las
  reglas de Laravel y el bloque `cPanel-generated handler` con `ea-php85`
  ([el `.htaccess` de `public/`](#el-htaccess-de-public)). Si falta el bloque,
  vuelve a elegir PHP 8.5 en MultiPHP; si faltan las reglas, corre `upload.sh`
  otra vez.
- **Quitar el mantenimiento a mano.** Borra `taller/storage/framework/down`
  en el Administrador de archivos.
- **Cambiaste el `.env`.** Se lee en cada petición (no hay caché de
  configuración): no hace falta desplegar.

## Ensayo en local

`DEPLOY_TARGET` sube a una carpeta en lugar del FTP. Con un Apache con PHP 8.5
apuntando a esa carpeta (`public/` como raíz), un `.env` y una base MySQL 8.0,
`php artisan deploy:finish` hace lo mismo que el cron.

```bash
DEPLOY_TARGET=file:///ruta/al/ensayo scripts/deploy/upload.sh
```

El `.htaccess` se combina igual que en el hosting. Para probar que conserva
el bloque de cPanel, ponlo en `/ruta/al/ensayo/taller/public/.htaccess`
antes de subir, y quítalo antes de abrir el ensayo en el Apache local, que
no tiene ese handler.
