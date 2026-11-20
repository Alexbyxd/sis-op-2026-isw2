# Oracle Always Free deploy — backend Laravel

Despliegue gratuito y permanente del backend en una VM Oracle Cloud Always Free con Docker Compose,
guardando los archivos en Cloudflare R2. Uso educativo, no producción.

## Specs

- **S1** — El despliegue debe costar $0 y no depender de un trial que venza: «quiero que investigues en internet todo los que necesitamos pero GRATIS sin gastar nada de dinero» y «no quiero solo 7 dias maximo un mes».
- **S2** — El destino elegido es Oracle Cloud Always Free con Docker Compose: «Oracle Always Free (VM + Docker Compose)».
- **S3** — Los archivos subidos se guardan en Cloudflare R2, que el usuario ya tiene: «Tengo ya cloudfare R2, ahora teniendo esto en cuenta».
- **S4** — El uso es educativo y no producción: «con fines educativos, es decir es para los estudiantes para que prueben no es para usarlo de verdad».
- **S5** — El proyecto es solo backend; deben funcionar las rutas de `routes/api.php`: login Sanctum, `auth/me`, `auth/logout`, listar/subir/ver/descargar/estado/borrar archivos y las URLs firmadas HMAC de `/signed/files/{uuid}/view` y `/signed/files/{uuid}/download`.
- **S6** — El runtime debe ser PHP 8.4 porque `composer.json` exige `"php": "^8.4"`, y la base debe ser PostgreSQL como en `compose.yaml` (`postgres:16-alpine`).

## Tasks

| ID | Spec | Route | Commit |
|----|------|-------|--------|
| T1 | S3, S5 | inline | 9c4d356 |
| T2 | S1, S2, S6 | inline | dd80d1b |
| T3 | S2, S6 | inline | dd80d1b |
| T4 | S1, S2, S3, S4 | inline | 20e03ef |
| T5 | S5 | inline | (verification, no commit) |
| T6 | S1, S2, S6 | inline | fix(build): give the assets stage the vendor tree it compiles against |
| T7 | S3, S5 | inline | feat(storage): add the S3 adapter the R2 disk requires |
| T8 | S1, S2 | inline | chore(deps): track the pnpm lockfile for reproducible builds |
| T9 | S1, S2 | inline | fix(docs): run the quick tunnel with the prod profile |
## Log

- **L1** — «te comento que ya quiero desplegar esta aplicacion (con fines educativos, es decir es para los estudiantes para que prueben no es para usarlo de verdad), quiero que investigues en internet todo los que necesitamos pero GRATIS sin gastar nada de dinero que alternativas me das, con la estructura de este proyecto que es solo backend»
- **L2** — «Tengo ya cloudfare R2, ahora teniendo esto en cuenta, no quiero usar railway porque solo te danun tier free de 7 dias y no quiero solo 7 dias maximo un mes»
- **L3** — El usuario eligió la opción «Oracle Always Free (VM + Docker Compose)».
- **E1** — Evidencia de exploración: `composer.json` exige PHP `^8.4`; `compose.yaml` define `postgres:16-alpine`; las migraciones no usan `fullText`, `enum` ni engines MySQL, y `json`/`uuid` son portables a PostgreSQL; `app/` no despacha jobs (`QUEUE_CONNECTION=sync` alcanza); `FileStorageService::store()` tiene el parámetro `$disk = 'local'` y `FileController::store()` lo invoca sin pasarlo, así que hoy todo va a disco local.
- **E2** — Evidencia de exploración: `bootstrap/app.php` no configura `trustProxies`; `config/storage_service.php` limita las subidas a `MAX_FILE_SIZE_KB` (51200 KB = 50 MB) y define `SISTEMA1_PASSWORD`/`SISTEMA2_PASSWORD` con valores por defecto en el código.
- **E3** — Límites gratuitos verificados en la investigación: Render free 750 hs/mes con 0.1 CPU y 512 MB, filesystem efímero, Postgres free que vence a los 30 días; Neon free 1 GB permanente con scale-to-zero a los 5 minutos; Cloudflare R2 free 10 GB-mes con egress gratuito; Railway free $1/mes; Koyeb y Fly.io sin free tier real.
- **E4** — Verificación local: `php artisan test` → 59 tests, 204 aserciones, todo en verde después de tocar `FileStorageService` y `bootstrap/app.php`; `compose.yaml` parsea como YAML válido y el merge de anclas resuelve `build`, `env_file`, `volumes`, `environment` y `profiles` en el servicio `app`; `app` no publica puertos y `web`/`postgres` quedan en `127.0.0.1`; `sh -n` valida el entrypoint; llaves balanceadas en la configuración de nginx. No se pudo construir la imagen ni ejecutar `nginx -t` localmente (sin daemon Docker y sin resolver el upstream `app`), así que el arranque real queda como verificación pendiente en la VM.
- **E5** — Corte de revisión: la rama `feature/oracle-free-deploy` acumula 714 líneas autoradas en 3 commits, por encima del slice de ~400. El corte cae entre el commit de imágenes/infra (`dd80d1b`) y el de documentación (`20e03ef`); al publicar, ese es el punto natural para separar en dos PRs.
- **E6** — El verificador independiente reprodujo dos blockers que la suite no cubría: (a) el stage `assets` no tenía `vendor/`, y `resources/css/app.css:2` importa `../../vendor/livewire/flux/dist/flux.css` además de escanear `vendor/` con `@source`, así que `pnpm run build` moría con «Can't resolve»; (b) `league/flysystem-aws-s3-v3` no estaba instalado (`AwsS3V3Adapter` y `S3Client` inexistentes), así que `FILESYSTEM_DISK=s3` habría reventado en la primera subida. También detectó: `pnpm-lock.yaml` sin trackear (build no reproducible), `.dockerignore` excluía `storage/app/openapi.json` que `config/scalar.php:59` lee para `/scalar`, y `DEPLOY.md` corría el túnel rápido sin `--profile prod`.
- **E7** — Correcciones verificadas: se reordenaron los stages (vendor antes de assets) y el stage `assets` hace `COPY --from=vendor /app/vendor ./vendor`; `.dockerignore` abre una excepción para `!storage/app/openapi.json`; se instaló `league/flysystem-aws-s3-v3:^3.0` (advisories nuevos: ninguno; los 14 existentes son de framework/commonmark/livewire/symfony). Tests nuevos: `tests/Unit/Deploy/AssetStageInputsTest.php`, `tests/Feature/Deploy/ObjectStorageDiskTest.php` (que fue RED antes de instalar el adaptador) y `tests/Feature/Deploy/ProxySchemeTest.php`. Suite completa: 65 tests, 217 aserciones, en verde.
- **E8** — Revisión nativa del commit de código (`lineage review-d8fc82b9e7331b9e`, lentes `risk` + `reliability`, tier medio): 2 revisores, 1 refuter y 1 validador. Hallazgo **CRITICAL R1-PROXY-TRUST**: confiar en `X-Forwarded-Host` habilitaba inyección de host en la generación de URLs absolutas y firmadas; corregido dejando solo `HEADER_X_FORWARDED_FOR | HEADER_X_FORWARDED_PROTO`. Hallazgo **R3-1 declarado BLOCKER es un falso positivo**: afirma que falta `use Illuminate\Http\Request;`, pero ya estaba en `bootstrap/app.php:6` y la app booteaba en 59 tests; no se tocó. El validador rechazó la corrección por dejar R3-1 sin modificar y la autoridad escaló a `native_stop_required` (`targeted_validator_rejected`): esa línea queda terminal y no ofrece continuación, así que requiere decisión humana. Advisory no bloqueante **R3-2**: los rangos confiados cubren todo RFC1918 y conviene acotarlos a la subred real del compose. Suite tras la corrección: 66 tests, 219 aserciones en verde, con un caso nuevo que verifica que un `X-Forwarded-Host` spoofeado no altera el host de la URL firmada.
- **E9** — Advisory R3-2 atendido: se declaró la subred fija `172.28.0.0/16` en `app-net` dentro de `compose.yaml`, `trustProxies` quedó acotado a ese único rango y nginx pasa `fastcgi_param HTTP_HOST $host` de forma explícita, para que el host de las URLs absolutas y firmadas no dependa del comportamiento por defecto de nginx ahora que `X-Forwarded-Host` no se confía. Todos los servicios viven en esa red y `app` sigue sin publicar puertos. Suite: 67 tests, 220 aserciones en verde.
