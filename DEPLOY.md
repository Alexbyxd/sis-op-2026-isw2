# Despliegue gratuito en Oracle Cloud (Always Free)

Guía para publicar este backend en una VM **Oracle Cloud Always Free** con Docker Compose,
guardando los archivos subidos en **Cloudflare R2**. Costo: **$0**, sin trials que venzan.

> Uso educativo. No cargues datos reales ni de terceros: en un free tier no hay backups
> automáticos y un reset del servicio borra todo.

## Arquitectura

```
Internet
   │  https://<host>.<tu-dominio>
   ▼
Cloudflare (TLS, DNS, WAF)  ──  Cloudflare Tunnel (saliente, sin abrir puertos)
   │
   ▼
VM Oracle Always Free (Ubuntu 24.04 ARM)
  ┌─────────────────────────────────────────────────┐
  │ web   (nginx:1.27)  → sirve /build y pasa a FPM │
  │ app   (php:8.4-fpm) → Laravel 13 + Livewire 4   │
  │ postgres (16)       → solo red interna + 127.0.0.1 │
  └─────────────────────────────────────────────────┘
                     │
                     ▼
           Cloudflare R2 (archivos subidos)
```

Por qué así:

- **El túnel evita el mayor dolor de Oracle**: no hay que abrir puertos en la Security List,
  ni pelear con `iptables`, ni emitir certificados. Cloudflare termina TLS y el tráfico entra
  por una conexión saliente.
- **R2 evita el disco persistente**: el volumen solo guarda caché, sesiones y logs, así que
  reconstruir la VM nunca pierde archivos. Egress de R2 es gratis y la descarga pasa por la
  app (`Storage::disk()->readStream()`), así que no hace falta configurar CORS.
- **PostgreSQL** porque es lo que usa `compose.yaml` en desarrollo y las migraciones no tienen
  nada específico de MySQL.

## Requisitos previos

1. Cuenta en Oracle Cloud (la verificación pide tarjeta de crédito/débito; el cargo es temporal
   y las instancias Always Free no se cobran).
2. Un bucket de R2 y un **API Token** con permiso de lectura/escritura sobre ese bucket
   (dashboard de Cloudflare → R2 → Manage R2 API Tokens). Anotá: *Access Key ID*,
   *Secret Access Key* y tu *Account ID*.
3. Un dominio en Cloudflare (para el túnel con nombre estable). Sin dominio se puede usar un
   túnel rápido `trycloudflare.com`, que cambia de URL en cada arranque.

## Paso 1 — Crear la VM

1. Oracle Cloud → **Compute → Instances → Create instance**.
2. **Image**: Canonical Ubuntu 24.04 (aarch64).
3. **Shape**: `VM.Standard.A1.Flex` (Ampere ARM). Always Free permite hasta **4 OCPU y 24 GB
   de RAM** repartidos. Para esta app alcanza con **2 OCPU / 8 GB**.
4. Descargá y guardá la **clave SSH privada**: es la única vez que se ofrece.
5. Elegí bien la **home region**: en Always Free no se puede cambiar después.

> Si aparece *"Out of capacity"* para la shape ARM, es normal y no es tu error: la capacidad
> A1 es escasa. Reintentá en otro *availability domain*, en otro horario, o usá
> `VM.Standard.E2.1.Micro` (2 instancias Always Free) para salir del paso.

Los Always Free se pueden recuperar si están ociosos, así que no dejes la VM apagada meses.

## Paso 2 — Preparar el host

```bash
ssh -i ~/.ssh/oracle.key ubuntu@<IP_PUBLICA>

sudo apt-get update && sudo apt-get upgrade -y
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker ubuntu
newgrp docker          # o cerrá y volvé a entrar por SSH

docker --version && docker compose version
```

No abras puertos 80/443: el túnel no los necesita. Dejá la Security List solo con el 22.

```bash
git clone <url-de-tu-repo> laravel-bucket
cd laravel-bucket
```

## Paso 3 — Configurar `.env`

El archivo `.env` **no se versiona** (está en `.dockerignore` para que nunca entre a una imagen),
así que se crea en el servidor. Generá la clave primero:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
```

Después `nano .env` con este contenido:

```dotenv
APP_NAME="Police Interoperability Storage"
APP_ENV=production
APP_KEY=base64:REEMPLAZAR
APP_DEBUG=false
APP_URL=https://storage.tudominio.com

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1          # en dev; compose lo pisa con "postgres" dentro de la red
DB_PORT=5432
DB_DATABASE=police_storage_db
DB_USERNAME=postgres
DB_PASSWORD=CAMBIAR-ESTA-CLAVE

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync

FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=TU_R2_ACCESS_KEY
AWS_SECRET_ACCESS_KEY=TU_R2_SECRET_KEY
AWS_DEFAULT_REGION=auto
AWS_BUCKET=tu-bucket
AWS_ENDPOINT=https://TU_ACCOUNT_ID.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=false

MAX_FILE_SIZE_KB=51200
SIGNED_URL_EXPIRATION_MINUTES=30
SISTEMA1_PASSWORD=CAMBIAR-PASSWORD-SISTEMA1
SISTEMA2_PASSWORD=CAMBIAR-PASSWORD-SISTEMA2

SANCTUM_STATEFUL_DOMAINS=storage.tudominio.com
CLOUDFLARE_TUNNEL_TOKEN=TOKEN_DEL_TUNEL
HTTP_PORT=8080
```

Notas:

- `SISTEMA1_PASSWORD` y `SISTEMA2_PASSWORD` son las claves de los dos usuarios que crea
  `DatabaseSeeder`; los valores por defecto están escritos en `config/storage_service.php`,
  así que **cambialos acá**.
- `QUEUE_CONNECTION=sync` es correcto: la app no despacha jobs.
- Si preferís no usar R2, poné `FILESYSTEM_DISK=local`; los archivos quedan en el volumen
  `app-storage` (más simple, pero sin copia fuera de la VM).
- `chmod 600 .env` para que las credenciales no queden legibles por otros usuarios del host.

## Paso 4 — Construir y levantar

```bash
docker compose --profile prod up -d --build
docker compose ps
docker compose logs -f app
```

El entrypoint del contenedor `app` corre, en orden: `migrate --force`, `storage:link`,
`config:cache` y `view:cache`. Si la base no está lista, el contenedor falla y `restart`
lo reintenta; `postgres` tiene healthcheck, así que en la práctica arranca después.

Sembrá los dos usuarios de la demo (una sola vez):

```bash
docker compose exec app php artisan db:seed --force
```

## Paso 5 — Cloudflare Tunnel

1. Panel de Cloudflare → **Zero Trust → Networks → Tunnels → Create a tunnel** (tipo
   `cloudflared`).
2. Copiá el token y pegalo en `CLOUDFLARE_TUNNEL_TOKEN`.
3. En **Public Hostname**, agregá:
   - Subdominio: `storage`
   - Dominio: `tudominio.com`
   - Service: **Type HTTP**, URL `web:80` (nombre del servicio en `compose.yaml`, no `localhost`)
4. Levantá el túnel:

```bash
docker compose --profile prod --profile tunnel up -d
docker compose logs -f tunnel
```

Para una demo sin dominio, en vez del token usá un túnel rápido y leé la URL en los logs:

```bash
docker compose --profile prod run --rm tunnel tunnel --no-autoupdate --url http://web:80
```

(`--profile prod` hace falta para que compose también levante `web`, que es a quien el túnel
apunta; `tunnel` se nombra explícitamente en el comando.)

## Verificación

```bash
# 1. Salud de la app (ruta /up definida en bootstrap/app.php)
curl -i https://storage.tudominio.com/up

# 2. Login con uno de los usuarios sembrados
curl -s -X POST https://storage.tudominio.com/api/v1/auth/login \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"username":"sistema1","password":"CAMBIAR-PASSWORD-SISTEMA1"}'

# 3. Subir un archivo (reemplazá $TOKEN)
curl -s -X POST https://storage.tudominio.com/api/v1/files \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" \
  -F "file=@prueba.pdf"

# 4. Listar
curl -s https://storage.tudominio.com/api/v1/files \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"
```

Chequeos que suelen romperse primero:

- En la respuesta de la subida, `urls.signed_view` y `urls.signed_download` **deben empezar con
  `https://`**. Si salen con `http://`, el proxy no está siendo confiado y las URLs firmadas
  van a fallar con 403; revisá `trustProxies` en `bootstrap/app.php` y que nginx esté
  reenviando `X-Forwarded-Proto`.
- La descarga autenticada tiene que devolver el archivo con su `Content-Type`, no un 401:
  si da 401, nginx no está reenviando `Authorization` a PHP-FPM.
- `docker compose exec app php artisan tinker --execute="Storage::disk('s3')->put('health.txt','ok');"`
  confirma que R2 está bien configurado.
- Los archivos tienen que seguir accesibles después de `docker compose up -d --build`
  (eso prueba que se guardaron en R2 y no en el volumen efímero).

## Actualizaciones

```bash
git pull
docker compose --profile prod up -d --build
```

`opcache.validate_timestamps=0`: el código nuevo solo entra con el contenedor reconstruido,
nunca por un archivo suelto. Es a propósito.

## Backups

La base es el único estado que no vive en R2:

```bash
docker compose exec -T postgres pg_dump -U postgres police_storage_db \
  | gzip > backup-$(date +%F).sql.gz
```

Programalo con cron del host y, si querés, subí el `.sql.gz` al mismo bucket de R2
(`rclone` o `aws s3 cp --endpoint-url ...`). Los archivos ya están en R2: no hay que respaldarlos.

## Problemas comunes

| Síntoma | Causa probable | Solución |
|---|---|---|
| nginx en restart loop, `host not found in upstream "app"` | `app` no arrancó | `docker compose logs app`; casi siempre es `.env` ausente o DB inalcanzable |
| 502 Bad Gateway | FPM caído o migraciones fallando | `docker compose logs -f app` |
| 419 / sesión que no persiste | `APP_KEY` distinta entre arranques o cookie no `Secure` | fijá `APP_KEY` y `SESSION_SECURE_COOKIE=true` |
| 403 en las URLs firmadas | esquema `http` en lugar de `https` | revisá `trustProxies` y `X-Forwarded-Proto` |
| URLs firmadas con el host o el esquema equivocado | la subred confiada no coincide con la de compose | `trustProxies` en `bootstrap/app.php` debe listar exactamente la subred de `app-net` en `compose.yaml` (`172.28.0.0/16`); si cambiás una, cambiá la otra |
| 401 con Bearer token | nginx no reenvía `Authorization` | `fastcgi_param HTTP_AUTHORIZATION $http_authorization;` |
| Uploads de 413 | límite de nginx/PHP | `client_max_body_size`, `upload_max_filesize` y `MAX_FILE_SIZE_KB` |
| `composer install` falla por versión de PHP | se intentó un hosting con PHP < 8.4 | usá la imagen `php:8.4-fpm` de este repo |
| Permisos en `storage/` | volumen viejo con otro dueño | `docker compose exec app chown -R www-data:www-data storage bootstrap/cache` |

## Seguridad mínima antes de compartir el link

- `APP_DEBUG=false` y `APP_ENV=production` (el entrypoint avisa si no).
- Cambiar `SISTEMA1_PASSWORD` / `SISTEMA2_PASSWORD`.
- Un solo túnel y una sola app: no agregues servicios con `ports` publicados al mundo.
- Si vas a dejar el link abierto a todo el curso, poné un límite de tasa en Cloudflare
  (WAF → Rate limiting) sobre `/api/v1/auth/login`.
- Rotá el API Token de R2 si alguna vez se filtró en un `.env` commiteado por error: el
  `.dockerignore` lo excluye de las imágenes, pero no de git.
