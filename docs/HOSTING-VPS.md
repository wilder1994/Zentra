# Hosting VPS (Zentra)

**Última actualización:** 28 diciembre 2026

Corte 28 dic 2026 (tema claro con superficies claras, `26eea95`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS. En tema claro, hub, Mi empresa, Documentos, expediente, pestañas y cabeceras de Riesgos usan superficie clara con tinta oscura. Pánico, Satélite, Guardar y pastillas saturadas conservan tinta clara. El tema oscuro no cambia.

Corte 28 dic 2026 (contraste del tema claro en Riesgos, `78f2787`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS. En `/company/ajustes/riesgos` el tema claro deja legibles los códigos de Umbrales, Guardar y Eliminar del catálogo, y Comunas/Veredas. El tema oscuro no cambia.

Corte 28 dic 2026 (Documentos sin tope de 12 h, filas compactas y contraste de temas, `dac99d2`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. En `/company/documents/{empleado}` **Eliminar** ya no espera 12 horas; borra el archivo y el registro. El panel cliente sigue sin Eliminar. El listado de Documentos, las filas del expediente y la grilla de usuarios quedan al alto del registro de vehículos. En tema claro, Ajustes, el modal de carpetas y Documentos conservan texto legible sobre las superficies que siguen oscuras.

Corte 28 dic 2026 (migración `api_key_pickups`): **con migrate**, sin seeder. `migrate --force --path` de `2026_12_20_233000_create_api_key_pickups_table` en la base `zentra`. Crea `api_key_pickups` y agrega `api_integration_keys.visible_to_company`. Batch 53.

Corte 28 dic 2026 (dueño de vehículo, grilla de usuarios y Archivados, `4956a4f`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. Si el dueño del vehículo es Usuario, el campo es un combobox por nombre o cédula y solo lista supervisores. En `/company/users` el buscador filtra la grilla sin desplegable; Filtros recorta por rol; filas compactas. En `/company/supervision/vehiculos` **Archivados** abre la grilla de vehículos archivados, con el mismo buscador y filtros.

Corte 28 dic 2026 (matriz de vehículos y combobox de usuarios, `d146888`, desplegado `7f74d5a`): **con migrate**, sin seeder. Pull + `npm ci && npm run build` en el VPS + `migrate --force --path` de `2026_12_28_084000` y `2026_12_28_130000` + `config:cache` + `route:cache` + `view:cache`. `084000` agrega `displacement_cc`, `is_active` y `archived_at`. `130000` crea `company.fleet.view` / `company.fleet.manage` y copia a Registro de vehículos los grants de Supervisión. En `/company/users` el combobox filtra al escribir por cualquier valor y lista todos los de la pestaña. Sigue pendiente `2026_12_20_233000_create_api_key_pickups_table`.

Corte 28 dic 2026 (filtros de vehículos: fechas, modelo y cilindraje, `60fcaa2`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. En `/company/supervision/vehiculos` Filtros recorta modelo, cilindraje y periodo de SOAT o tecnomecánica. La PWA `/campo` queda en `zentra-sup-v73` y pide cilindraje al registrar el vehículo. El APK 2.13 publicado no se reconstruye. El cilindraje se persiste cuando esté aplicada `2026_12_28_084000`. Siguen pendientes `2026_12_20_233000_create_api_key_pickups_table` y esa migración de vehículos.

Corte 28 dic 2026 (grilla de vehículos: buscador, filtros y scroll, `c45deac`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. En `/company/supervision/vehiculos` el buscador filtra al escribir por cualquier valor de la grilla. Filtros en la misma fila que Volver y Alta. Filas compactas, orden de más grave a menos, bordes rectos. El alto cabe en la pantalla; si hay más filas, el scroll es interno. Siguen pendientes `2026_12_20_233000_create_api_key_pickups_table` y `2026_12_28_084000_supervisor_fleet_vehicle_registry_status.php`.

Corte 28 dic 2026 (registro de vehículos, soporte y menú plataforma, `71e7196`): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. El panel `/company/supervision/vehiculos` lista, da de alta, edita y muestra historial aunque falten `displacement_cc`, `is_active` y `archived_at`. Desactivar y Archivar esperan `2026_12_28_084000_supervisor_fleet_vehicle_registry_status.php`. El súper admin en soporte ya puede gestionar esa flota. En `/admin`, por debajo de 1024 px, la hamburguesa abre el menú. Siguen pendientes `2026_12_20_233000_create_api_key_pickups_table` y esa migración de vehículos.

Corte 28 dic 2026 (APK Supervisión 2.13): **sin migrate**. Pull. Binario `public/downloads/zentra-supervision.apk` (versionCode 23), misma firma que el 2.12 y mismo contenido que la PWA `zentra-sup-v72`. El commit `89a850d` se desplegó el 28 dic con sus tres migraciones (`migrate --force --path` de cada una). Respaldo selectivo en `/root/zentra-deploy-2026-12-28`. Sigue pendiente `2026_12_20_233000_create_api_key_pickups_table`, que ya estaba sin aplicar.

Corte 27 dic 2026 (sesión tras suspensión, flota de vehículos e inicio del supervisor con mapa): **con migrate**, sin seeder. Pull + `npm ci && npm run build` en el VPS (panel de vehículos) + `migrate --force` + `config:cache` + `route:cache` + `view:cache` + `queue:restart`.
- `2026_12_27_150000`: agrega `api_integration_keys.token_encrypted` (nullable). El código tolera su ausencia.
- `2026_12_27_221800`: tablas nuevas `revoked_api_tokens` y `supervisor_shift_close_drafts`. Obligatoria: `IdentifyRevokedCompanyToken` consulta `revoked_api_tokens` en cada petición API con token.
- `2026_12_27_224000`: agrega `owner_type` y `owner_id` a `supervisor_fleet_vehicles`, rellena `owner_id = security_company_id` en los vehículos existentes y crea `supervisor_fleet_vehicle_documents`. Obligatoria: `/api/supervision/intake` filtra por esas columnas.
- Antes de desplegar, revisar SOAT y tecnomecánica vencidos: un vehículo vencido ya no abre turno (422).
- PWA `/campo` con caché `zentra-sup-v72`. Los teléfonos reciben estos cambios con el APK 2.13.
- Mapa de inicio: `GET /api/supervision/geo/map` entrega la clave de `GOOGLE_MAPS_API_KEY` (la misma de Observatorio y Supervisión). Si la clave está restringida por sitios web, permitir `https://zentra.wcodex.cloud/*` (PWA) y `https://localhost/*` (APK de Capacitor).
- **No** correr `php artisan test` en el VPS: con `config:cache` los tests usan la base de producción y `RefreshDatabase` la recrea.

Corte 17 dic 2026 (tarjeta del pin): **sin migrate** y sin seeder. Pull + `view:cache`. Sin `npm run build`. `PIN_H` vuelve a ser el alto de la gota (34 px), así la tarjeta queda 4 px sobre el pin.

Corte 17 dic 2026 (pines sueltos del mapa de supervisión): **sin migrate** y sin seeder. Pull + `view:cache`. Sin `npm run build`: el dibujo va en la vista. Las gotas sueltas llevan margen de 3 y `optimized: false`, igual que el grupo, para que el zoom no las parta. El suiche Pendientes no cambia.

Corte 16 dic 2026 (APK Supervisión 2.12): **sin migrate** y sin seeder. Pull + `view:cache` + `route:cache`. Binario `public/downloads/zentra-supervision.apk` (versionCode 22), misma firma que el 2.11: actualiza encima. PWA `/campo` con caché `zentra-sup-v64`. El turno no abre sin ubicación precisa, ubicación todo el tiempo, notificaciones y batería sin restricción. El GPS lo manda solo el servicio: si pasan 20 s sin un arreglo nuevo, lo vuelve a pedir. Un 401 cierra la sesión en el teléfono. `POST /api/supervision/shifts/pings` responde `drop` y ya no deja la cola trabada con un 422. Hay que instalar el APK 2.12: el 2.11 sigue reenviando el mismo punto y se queda sin señal.

Corte 16 dic 2026 (mapa de supervisión en vivo): **sin migrate** y sin seeder. Pull + `view:cache`. Un GPS solo mueve esa moto y no cierra la tarjeta del pin. El suiche Pendientes deja las motos y solo cambia el número de los pines de cobertura.

Corte 16 dic 2026 (el panel de plataforma sale de Zentra): **sin migrate** y sin seeder. `routes/web.php` ya no carga `modules/admin.php`. `GET /admin` responde 302 a `https://wcodex.cloud`. El súper admin, al entrar o al quedar sin empresa, va a ese panel. El enlace del menú dice «Panel corporativo». La salida de la sesión de soporte y el checkout de facturación vuelven a la empresa o a `wcodex.cloud`, no a rutas `admin.*`. Pull + `route:cache` + `view:cache` + `config:cache` como `wcodex-zentra`. No tocar las bases `arzen` ni `napoles`. El producto es Zentra y el sitio publicado es `zentra.wcodex.cloud`.

En la base `zentra` solo queda la empresa 1, SJ SEGURIDAD PRIVADA LTDA (104 clientes, 27.663 documentos de empleados). Las empresas de prueba 2 (Ingeniamos) y 3 (Empresa de Seguridad) se eliminaron el 16 dic 2026 dentro de una transacción. Respaldo del código anterior al corte: `/root/zentra-code-2026-12-16` (sin `storage` ni `node_modules`).

El panel corporativo, la landing pública y el alta de personal viven en `https://wcodex.cloud` (PHP propio de CloudPanel, no este repositorio). Forjatech está en `https://forjatech.wcodex.cloud`. Los planes de supervisión que muestra la landing salen del catálogo ya guardado en `pricing_settings` (Bronce, Plata, Oro y Platino) y se copiaron a la base `wcodex`, sin inventar precios. Manejo de armamento no tiene lista de precios de licencia.

Corte 11 dic 2026 (buscador de la lista de eventos): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. En Eventos el encabezado es periodo, buscar y filtros. Buscar pide `GET /company/observatory/events/rows.json` (y la de cliente) y pinta coincidencias de todos los folios del periodo sin recargar. Tope 1000.

Corte 3 dic 2026 (contrato de integración del Observatorio): **sin migrate** y sin seeder. Pull de los PHP de la API y de las vistas de manuales + `view:cache`. `GET /api/auth/me` devuelve `api_abilities`. El listado acepta `updated_since` y cada evento trae `contains_minor_media` y `updated_at`. No hay webhook de folios. El usuario `company-admin` sigue sin poder abrir reportes.

Corte 3 dic 2026 (API keys y motor en página completa): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. `/company/ajustes/integraciones` y `/company/ajustes/riesgos` sustituyen el modal. El buscador de cifras oculta la columna y Enter no guarda. La matriz 5×5 usa los colores del semáforo y explica que el salto (16 a 20) es el producto 1–5 × 1–5, distinto de la escala 0–100. Ayuda son pasos cortos y pastillas de color.

Corte 2 dic 2026 (motor de riesgos dentro de Ajustes): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `route:cache` + `view:cache`. La pestaña Riesgos sale del Observatorio de empresa. Umbrales, delitos y reportes, log y cifras se abren en `/company/ajustes`. `/company/observatory/types` redirige ahí.

Corte 2 dic 2026 (API del Observatorio + keys y motor en Ajustes de empresa): **con migrate** `2026_12_02_210000` (`observatory_events.assigned_to_user_id`, `api_integration_keys.last_used_at`, `meta_conversations.minor_treatment_accepted`). Columnas nuevas, nullable o con default; no borra filas. Sin seeder (no cambia `config/access.php`). Sin APK ni PWA. Pull + `composer install --no-dev` + `npm ci && npm run build` **en el VPS** + `migrate --force` + `config:cache` + `route:cache` + `view:cache` + `queue:restart`. No `migrate:fresh` ni `db:wipe`. No subir `public/build` de Laragon. Keys y manuales: `/company/ajustes` → Observatorio. `/docs/observatory` lo abre quien gestiona Ajustes o el súper admin. La ruta de plataforma `/admin/companies/{id}/integraciones` sigue.

Corte 23 nov 2026 (carga de Maps del Observatorio igual que Supervisión): **sin migrate**. Pull + `npm ci && npm run build` + `view:cache` + `route:cache`. El script ya no lleva `loading=async` y la polilínea queda fuera de Alpine.

Corte 23 nov 2026 (polilínea del Observatorio igual que Supervisión): **sin migrate**. Pull + `npm ci && npm run build` + `view:cache` + `route:cache`. Cada pintado hace `setMap(null)` y crea la línea solo si hay supervisor.

Corte 23 nov 2026 (recorrido y panel fijo del Observatorio): **sin migrate**. Pull + `npm ci && npm run build` + `view:cache` + `route:cache`. Ruta nueva `GET /company/observatory/shifts/{shift}/trail` (y la de cliente). El panel de convenciones/turnos tiene alto fijo.

Corte 23 nov 2026 (todos los supervisores en el Observatorio): **sin migrate**. Pull + `view:cache` + `route:cache`. Sin `npm run build` si solo cambia PHP; con build si también hubo JS. El tablero de empresa lista todos los turnos abiertos.

Corte 23 nov 2026 (tablero del Observatorio en una fila): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `view:cache` + `route:cache`. El recorrido se pinta solo al clic en el supervisor. Sin APK.

Corte 23 nov 2026 (burbujas de reportes y mapa del Observatorio): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `view:cache` + `route:cache`. El JS del mapa y del tablero en vivo no está en `public/build` del repo. Sin APK.

Corte 21 nov 2026 (APK Supervisión 2.11, ícono nuevo): **sin migrate** y sin `npm run build`. Pull + `view:cache`. Binario `public/downloads/zentra-supervision.apk` (versionCode 21), misma firma que el 2.10: actualiza encima. Quien siga en 2.9 o anterior desinstala una vez. La clave de firma está en `docs/SUPERVISION-CAMPO.md`.

Corte 21 nov 2026 (APK Supervisión 2.10, firma release): **sin migrate** y sin `npm run build`. Pull + `view:cache`. El binario es `public/downloads/zentra-supervision.apk` (versionCode 20). Play Protect bloqueaba el APK de prueba. Quien tenga 2.9 o anterior instalado debe desinstalarlo: la firma cambió y Android no lo deja actualizar encima. Descargar desde el panel, no reenviar el archivo por WhatsApp.

Corte 21 nov 2026 (Documentos: header en una línea y pastillas por carpeta): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `view:cache` + `route:cache`. Las clases nuevas del listado no están en `public/build` del repo.

Corte 21 nov 2026 (GPS de turno cada 5 s y pin que se desliza en el mapa en vivo): **sin migrate** y sin seeder. Pull + `view:cache` + `route:cache` + `config:cache`. Sin `npm run build` (el mapa es Blade). APK **2.9** (versionCode 19) en `public/downloads/zentra-supervision.apk` y PWA `/campo` (SW **v63**). Hay que reinstalar el APK: el de 2.8 y anteriores sigue mandando cada 15 s. Al abrir el turno Android pide dejar Zentra fuera del ahorro de batería.

Corte 18 nov 2026 (indexador de documentos: miniaturas sin hoja en blanco, barra de carga y rangos HTTP en la vista previa): **sin migrate** y sin seeder. Pull + `npm ci && npm run build` en el VPS + `view:cache` + `config:cache` + `route:cache` + `queue:restart`. No sube `public/build` de Laragon. No `migrate:fresh` ni `db:wipe`.

Corte 9 nov 2026 (tarde · portería multi-auth, km Resumen/PPTX, periodo, Echo): **sin migrate**. Pull + `npm ci && npm run build` **en el VPS** (o build local exportando `VITE_REVERB_HOST=zentra.wcodex.cloud`, `VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https`, `VITE_REVERB_APP_KEY` = la del `.env` del VPS) + `view:cache` + `config:cache` + `route:cache`. **No** subir un `public/build` compilado con `.env` Laragon (`REVERB_HOST=localhost` / puerto 8080): el navegador intenta `wss://localhost:8080` y falla. `echo.js` además ignora host local si la página no es local. Reverb: servicio `zentra-reverb` en `127.0.0.1:6001` + `location /app` en nginx.

Corte 9 nov 2026 (app residentes Accesos: Usuarios app, `/r/`, APK `zentra-residentes.apk`, Descargas empresa/cliente, Sanctum devices, push stub): **con migrate** `2026_11_09_100000` + `2026_11_09_120000`. Pull + `composer install --no-dev` + `npm ci && npm run build` + `migrate --force` + `db:seed --class=RoleAndPermissionSeeder` + caches + `queue:restart`. APK residentes en `public/downloads/zentra-residentes.apk` (WebView → `https://zentra.wcodex.cloud/r/`). Enlace web/iPhone: `{APP_URL}/r/`. Opcional `.env`: `RESIDENT_APP_URL`, `FCM_SERVER_KEY` (push real). Sin seeder de datos.

Corte 24 oct 2026 (exportación de clientes y empleados en el mismo formato de la plantilla de importación, compatible con Arzen): sin migrate y sin dependencias nuevas. Pull + `route:cache` + `view:cache` + `config:cache` + `queue:restart`. Sin `npm run build`.

Corte 21 oct 2026 (Observatorio rediseñado + Integraciones API + PPTX nuevo + turnos del supervisor + app 2.7): **con migrate** `2026_10_21_200000` (tabla `api_integration_keys` + `personal_access_tokens.is_integration`). Sin dependencias nuevas de Composer ni npm y sin seeder. Pull + `migrate --force` + `npm run build` + `config:cache` + `route:cache` + `view:cache` + `queue:restart` + reload php-fpm. El PPTX del Observatorio usa **Maps Static API** (misma clave que el mapa del recorrido) para el mapa de calor; sin ella dibuja los folios sobre fondo liso. Necesita GD con FreeType (ya está). APK **2.7** (versionCode 17) en `public/downloads/` y PWA `/campo` (SW **v61**). Las API keys se crean en la ficha de empresa → **Integraciones API** (súper admin).

Cola de trabajos (18 oct 2026): servicio systemd **`zentra-queue.service`** (`/etc/systemd/system/`, `User=wcodex-zentra`, `php8.3 artisan queue:work database --sleep=3 --tries=3 --timeout=120 --max-time=3600`, `Restart=always`, habilitado al arranque). Envía los correos de novedades en cola. Tras cada deploy: `php8.3 artisan queue:restart` (el servicio lo relanza solo). Ver: `systemctl status zentra-queue`. Correo (configurado 18 oct 2026): **Brevo** plan gratis (300/día). `.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp-relay.brevo.com`, `MAIL_PORT=587`, `MAIL_ENCRYPTION=tls`, `MAIL_USERNAME` = login SMTP de Brevo, `MAIL_PASSWORD` = clave SMTP (la puso el dueño; no va en el repo), `MAIL_FROM_ADDRESS=noreply@zentra.wcodex.cloud`, `MAIL_FROM_NAME=Zentra`. Dominio `zentra.wcodex.cloud` autenticado en Brevo con registros en el DNS de Hostinger (`wcodex.cloud`): TXT `zentra` (`brevo-code:…`), CNAME `brevo1._domainkey.zentra` y `brevo2._domainkey.zentra`, TXT `_dmarc.zentra`. **No** usar «Configuración gestionada por Brevo» (delegaría el DNS del subdominio y tumbaría el sitio). Respaldo previo: `.env.bak-20261018-mail`. Tras cambiar `MAIL_*`: `config:cache` + `queue:restart`. Opcional: en Brevo, bloquear claves SMTP a IPs autorizadas con `82.25.66.93`.

Fichas en modal + PDF (18 oct 2026, desplegado commit `92e9be8`: composer + build + migrate `2026_10_18_200000` y `2026_10_18_220000` + caches; verificado en producción): **dependencia Composer nueva** `barryvdh/laravel-dompdf` (va en `composer.lock`): en el VPS `composer install --no-dev --optimize-autoloader`, luego `npm ci && npm run build` + caches. Sin migrate. Necesita la extensión PHP **gd** (recorte de fotos) y escritura en `storage/app/supervision/route-maps`. El mapa del recorrido usa **Maps Static API**: hay que activarla en Google Cloud en el mismo proyecto de la clave (`GOOGLE_MAPS_SERVER_API_KEY` o `GOOGLE_MAPS_API_KEY`); hoy en local Google responde 403 «API not activated» y la ficha muestra «Mapa no disponible por el momento». La petición sale del servidor con `Referer` = `APP_URL` (si la clave está restringida por sitio, incluir ese dominio). APK 2.6 en `public/downloads/` y PWA `/campo` (SW v59).

Presentación personal y Capacitaciones (18 oct 2026): **con migrate** (`2026_10_18_220000`: prendas, temas y capacitaciones). APK 2.5 en `public/downloads/` y PWA `/campo` (SW v58). Antes de anunciarlo, crear las prendas en Ajustes → Presentación personal (sin prendas no se exige). Las apps viejas siguen funcionando sin los módulos nuevos.

Zonas con clientes, responsables y correos de novedades (18 oct 2026): **con migrate** (`2026_10_18_200000`: zona principal y compartidos de cada cliente, zonas por turno, zona en revistas/fichas/recomendaciones, `users.corporate_email`; quita `supervisor_zones.email`). Pull + `npm ci && npm run build` + `migrate --force` + caches. APK 2.2 en `public/downloads/` y PWA `/campo` (SW v54). Los correos salen en cola: hace falta `MAIL_*` real en `.env` y un worker (`queue:work`) en el VPS; **no consta** que hoy exista ninguno de los dos, revisar antes de anunciar los correos. Mientras ningún cliente tenga zona, los supervisores siguen viendo todos.

Instalaciones rediseño (17 oct 2026): sin migrate. Pull + `npm ci && npm run build` + `view:cache` + `route:cache`.

Mapas en gota + agrupación + Compartir ubicación (17 oct 2026): dependencia npm nueva `@googlemaps/markerclusterer` (va en `package-lock.json`; `npm ci` la instala). Sin migrate. Pull + `npm ci && npm run build` + `config:cache` + `route:cache` + `view:cache`.

Revistas por puesto (17 oct 2026): migrate `2026_10_17_200000` (`supervisor_posts.reviews_per_day`, default 1: no cambia el cumplimiento de los puestos actuales). Filtros en modal (Historial/Resumen/Fichas) y tema a la derecha. Pull + `migrate --force` + `npm ci && npm run build` + caches. Sin seeder.

Líneas de servicio temporal/archivo (16 oct 2026): migrate `2026_10_16_163000` (columnas de archivo por línea + `observatory_events.archived_at` + flags `archived_by_service_line`). Pull + `migrate --force` + `npm ci && npm run build` + caches. La purga de líneas archivadas corre con `data:purge-retention` (`service_line_retention_days`). Sin seeder.

Disco (15 oct 2026): 13 GB de 96 GB. Se borró `/root/zentra-migracion` (respaldo de `controla`, 1,8 GB). Lo grande: sistema ~4,8 GB, swap 2 GB, `storage/app` 1,8 GB (1,6 GB son recortes de planilla PILA por empleado, ver `EMPLEADOS-Y-CARGOS.md`), respaldos CloudPanel 3 × 475 MB, MySQL 1,3 GB (BD 124 MB + redo 1,1 GB fijo).

MySQL / Percona — resiliencia post-reboot (16 oct 2026): tras un reinicio del VPS, `mysql.service` quedó `inactive` con `Dependency failed` (`Requires=local-fs.target remote-fs.target` del unit Percona). El sitio respondía **500** (`SQLSTATE[HY000] [2002] Connection refused`). Arranque manual: `systemctl start mysql`. Para que no se repita, en el VPS quedó:

| Pieza | Ruta | Qué hace |
|-------|------|----------|
| Drop-in systemd | `/etc/systemd/system/mysql.service.d/zentra-resilience.conf` | Suaviza dependencias + `RestartSec=5` (el unit Percona sigue listando fs; la red de seguridad es el ensure) |
| Script ensure | `/usr/local/sbin/zentra-mysql-ensure.sh` | Si MySQL no está activo o no escucha `:3306`, hace `systemctl start mysql`; log `/var/log/zentra-mysql-ensure.log` |
| Timer systemd | `zentra-mysql-ensure.timer` (+ `.service`) | Arranca a los ~45 s del boot y cada 2 min |
| Cron | `/etc/cron.d/zentra-mysql-ensure` | Respaldo: cada 2 min + `@reboot` (sleep 45) |

Comprobar: `systemctl is-active mysql`, `systemctl list-timers zentra-mysql-ensure.timer`, `ss -lntp \| grep 3306`, `tail /var/log/zentra-mysql-ensure.log`. Tras editar drop-in/units: `systemctl daemon-reload && systemctl enable --now zentra-mysql-ensure.timer`.

Cierre automático con km final (24 nov 2026): el sistema deja `km_end` y `last_km` en inicio + km del mapa. Pull + reload php-fpm. Sin migrate ni `npm run build`. El cron `supervision:auto-close-shifts` toma el código en la siguiente corrida.

Kilometrajes por revisar (24 nov 2026): migrate `2026_11_24_083500` (`supervisor_shifts.odometer_accepted_at`, `odometer_accepted_by`). Pull + `migrate --force` + `view:cache` + `route:cache` + reload php-fpm. Sin `npm run build` ni APK. Detalle: [`SUPERVISION-CAMPO.md`](SUPERVISION-CAMPO.md).

Comercial Super Admin (15 oct 2026): hub `/admin/comercial` — propuesta PDF, cotización PDF (plan personalizado + total pactado) y presentación PPTX 16:9 (11 diapositivas, paleta clara, capturas panel empresa con stitch de scroll en Supervisión/Observatorio). Capturas en `resources/images/commercial/deck/`. Migrates del mismo corte: `2026_10_15_*` (blocklist ids, plantilla turno guarda), `2026_10_18_*` (`scheduled_amount*`, sync cupos Supervisión por puesto). Pull + `composer install` + `migrate --force` + `npm ci && npm run build` + caches. Sin seeder nuevo (permiso `platform.companies.view`). Comprobar enlace `public/images` → `../resources/images` si falta. Detalle: [`COMERCIAL-DOCUMENTOS.md`](COMERCIAL-DOCUMENTOS.md).

Georreferencia de instalaciones (14 oct 2026): migrate `2026_10_17_110000` (tabla `installation_geo_requests` + permiso `company.geo.approve`, lo crea la migración). El supervisor envía desde la app (turno abierto, GPS ±30 m, solo con red); la empresa aprueba en Supervisión → Georreferenciaciones. PWA `zentra-sup-v53`. APK v2.1. Pull + `migrate --force` + `npm run build` + caches. Sin seeder.

Minuta libro (14 oct 2026): migrate `2026_10_17_100000` (`guard_logs.corrects_guard_log_id`). Pull + `migrate --force` + `npm run build` + caches.

Radio de revistas (14 oct 2026): migrate `2026_10_16_100000` (`supervision_review_settings`, `supervision_review_radii`). El radio ya no es fijo: súper admin → Ajustes → «Radio de revistas» (global 80 m, tope 300 m, excepciones por empresa/cliente/instalación). Pull + `migrate --force` + `npm run build` + caches.

Reservas en portería + zonas simples (14 oct 2026): portería tiene pestaña Calendario (`/access/zones/calendar`) y solicita reservas que quedan por aprobar; Hoy muestra también las pendientes. Zonas sin campo tipo (nombre libre, único por instalación) y se pueden eliminar si no tienen reservas. Corrige `GET /api/supervision/shift-photo/start-selfie` (500 por tipo de respuesta). Pull + `npm run build` + caches. Sin migrate ni APK.

Migración a Zentra (10 oct 2026): el sitio CloudPanel `controla.wcodex.cloud` se reemplazó por `zentra.wcodex.cloud` (usuario `wcodex-zentra`, BD `zentra`). Reverb: `zentra-reverb.service` (`127.0.0.1:6001`). Solo existen los sitios `decowandy` y `zentra`. Respaldos del sitio viejo en `/root/zentra-migracion/`.

Cambio de dispositivo (11 oct 2026): migrate `2026_10_11_150000` (`users.single_session_device`, `users.mobile_device_*`, tabla `device_change_requests`) + `RoleAndPermissionSeeder` (`company.devices.approve`). Panel web: una pregunta por equipo (cookie `zentra_device`). APK/PWA: celular atado al supervisor; otro celular pide aprobación (10 min). PWA `zentra-sup-v51`. APK v1.9. Pull + `migrate --force` + seeder de roles + `npm run build` + `config:cache` + `route:cache` + `view:cache`. Artisan como `wcodex-zentra`.

GPS limpio + offline correcto (11 oct 2026): ruta nueva `POST /api/supervision/shifts/pings` (lote APK). `recorded_at` de captura en revistas, logs y pings; lo capturado sin red entra al turno cerrado por el sistema (72 h). Cola PWA: rechazados visibles (no se borran). PWA `zentra-sup-v52`. APK v2.0 (GPS primero, ≤ 50 m, cola offline). Pull + `npm run build` + `config:cache` + `route:cache` + `view:cache`. Sin migrate.

Revista 80 m + historial limpio (11 oct 2026): radio de revista `SupervisorReviewGeofence::RADIUS_METERS` = 80. Historial con turno elegido solo pinta ruta, revistas y eventos del turno. Pull + `npm run build` + `view:cache`. Sin migrate ni APK.

Paradas en historial + km GPS (11 oct 2026): `/company/supervision/turnos/{shift}/ruta` devuelve `stops`, `start`, `end`, `km`; el historial pinta paradas (≥ 2 min en 75 m). Cierre por el sistema guarda `km_traveled` por GPS si no hay km de odómetro. Turnos viejos: `php artisan supervision:backfill-gps-km`. Pull + `npm run build` + `view:cache` + `config:cache` + `route:cache` + backfill. Sin migrate ni APK.

Planes por instalación + carrito (13 oct 2026): migrate `2026_10_13_100000` (cupos, archivo unificado, `quota_requests`), `2026_10_13_110000` (precios Indexación/Observatorio) y `2026_10_13_120000` (`site_permission` → `installation_permission`). Ruta pública `/o/{slug}/sedes` pasa a `/o/{slug}/instalaciones` (sin redirección). Pull + `migrate --force` + `npm run build` + `config:cache` + `route:cache` + `view:cache`. Sin APK ni seeder. Después, `2026_10_13_130000_indexing_per_employee`: Indexación por empleado (cantidad = empleados activos; precio vigente sin cambio hasta el recálculo).

Cumplimiento por puesto (12 oct 2026): migrate `2026_10_12_010000` (`supervisor_posts.service_days` máscara Lun..Dom, `serves_holidays`). Un puesto activo espera ≥ 1 revista por día operativo (06:00–06:00) en sus días de servicio; festivos de Colombia calculados en `ColombiaHolidays`. `BuildPostComplianceService` alimenta mapa en vivo (Clientes/Instalaciones, interruptor Pendientes, pin con número, aviso de instalaciones sin ubicación), tira del día, Resumen, PPTX y panel Mi empresa. Pull + `migrate --force` + `npm run build` + `config:cache` + `route:cache` + `view:cache`. Sin APK.

Catálogo comercial (29 sep 2026): migrate `2026_09_29_010000` (`pricing_settings.catalog`, `has_indexing`, `has_observatory`). Pull + `migrate --force` + `npm run build` + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Sitio público: [https://zentra.wcodex.cloud](https://zentra.wcodex.cloud)

| Dato | Valor |
|------|--------|
| Proveedor | Hostinger VPS KVM 2, São Paulo, Ubuntu 24.04 + CloudPanel |
| IP | `82.25.66.93` |
| Usuario del sitio | `wcodex-zentra` |
| Código | `/home/wcodex-zentra/htdocs/zentra.wcodex.cloud` |
| Document root | `…/public` |
| PHP | 8.3 |
| Repo | `https://github.com/wilder1994/Zentra.git` rama `main` |

Flujo: push local a `origin` (`wilder1994/Zentra`, `main`). El VPS solo hace `git pull` + composer/npm/migrate. No FTP ni ZIP. No `migrate:fresh` ni `db:wipe` en producción.

Si el commit añade roles o permisos (`config/access.php`), tras migrate corre `php artisan db:seed --class=RoleAndPermissionSeeder` (sync Spatie; no vacía datos). El resto de seeders no se corre salvo petición explícita.

Este deploy **no** hace `migrate:fresh`. Las `add_*` unificadas en `create_*` solo aplican en instalación limpia. En el VPS ya corrido, `migrate` solo aplica pendientes (p. ej. `user_module_grants`). Backup selectivo de empleados/PDFs: carpeta `zentra-YYYYMMDD` en el home del sitio; borrar **después** de restaurar y verificar, no en este pull.

Observatorio: migrate `2026_09_13_120000` (tipos + módulo). Tras ese migrate: `RoleAndPermissionSeeder` (permiso `observatory.events.update`). Intake `/o/{slug}` (solo colegios). API `/api/observatory/*`. Comunas: `resources/data/cali-comunas.geojson`, el mapa las pide en `/geo/cali-comunas.geojson` (relativo). **No** cargar `libraries=visualization`: Maps JS 3.65 quitó HeatmapLayer. PPTX: `GET /company/observatory/tablero.pptx` y `/client/observatory/tablero.pptx` (mismo permiso `observatory.view`; `route:cache` + `view:cache`). Cortes UX: `npm run build` + `view:cache`. Sin migrate ni seeder.

Avisos en español (13 sep 2026): `lang/es/*`, toast centrado, PWA `zentra-sup-v41`.

Colaborador + Clientes (13 sep 2026): `ClientController` / `ClientPolicy`. Corte PHP: pull + `view:cache` + `config:cache`. Sin migrate, seeder ni `npm run build`.

Puestos + mapas (14 sep 2026): varios puestos por instalación; pines cliente/instalación en Mi empresa y Supervisión. Pull + `view:cache` + `config:cache` + `route:cache`. Sin migrate ni seeder.

App de campo (14 sep 2026): PWA en `https://zentra.wcodex.cloud/campo/` (no hay DNS `zentra_supervision.wcodex.cloud`). APK v1.1 en `public/downloads/zentra-supervision.apk` (primer ingreso: usuario + clave). En VPS: `SUPERVISION_PWA_URL=https://zentra.wcodex.cloud/campo/` + pull + `route:cache` + `view:cache` + `config:cache`. Sin migrate ni seeder.

Observatorio Compartir link (14 sep 2026): modal con scroll y buscador si hay muchos clientes. Pull + `npm run build` + `view:cache`. Sin migrate ni seeder.

Observatorio campo (14 sep 2026): mapa pin + 1–3 fotos en PWA/APK. Migrate `2026_09_14_120000` (`photo_paths`). Pull + `migrate --force` + `view:cache` + `route:cache`. Copiar PWA `public/campo` (va en el git) y APK v1.2. Sin seeder. `npm run build` por el Blade de la ficha.

Landing welcome (14 sep 2026): scroll (`min-h-screen`), H1 Accesos/supervisión/observatorio, 3 cards, marca WCodex. Pull + `npm run build` + `view:cache`. Sin migrate ni seeder.

Observatorio fotos link + tipos empresa (14 sep 2026): `/o/{slug}` y panel rector con cámara/miniaturas (hasta 3, opcional). Leyenda empresa por slug. Pull + `npm run build` + `view:cache`. Sin migrate ni seeder.

Menú móvil paneles (14 sep 2026): hamburguesa + drawer en cliente/empresa/plataforma/portería. Pull + `npm run build` + `view:cache`. Sin migrate ni seeder.

Parafiscales planilla (14 sep 2026): recorte = copia del xlsx original (fondo/logo) + filas del cotizante; una carga sustituye la anterior. Overlay con %. Sin migrate. Pull + `view:cache` + `route:cache`.

Plan súper admin (14 sep 2026): ficha empresa aplica Accesos+Supervisión ya / fecha / al corte; cartera de clientes con scroll. Sin migrate ni seeder. Pull + `npm run build` + `route:cache` + `view:cache` + `config:cache`.

Tablero SIG + pánico (14 sep 2026): migrate `operational_alerts`. Resumen cliente e instalaciones (mapa, puestos, novedades, afiliación, gráfica). Pánico sidebar/APK. Overlay poll. Pull + `migrate --force` + `npm run build` + `view:cache` + `route:cache`. Copiar PWA `public/campo` (`zentra-sup-v44`). APK v1.3 en `public/downloads/zentra-supervision.apk`. Sin seeder. Artisan como `wcodex-zentra`.

APK v1.4 (14 sep 2026): GPS de turno no arranca hasta conceder ubicación + notificaciones (ya no cierra la app al reentrar con turno abierto). PWA `zentra-sup-v45`. Pull + `view:cache`. El APK va en git (`public/downloads/zentra-supervision.apk`). Sin migrate.

Alpine sidebar + overlay (14 sep 2026): `app.js` debe importar `panelSidebar` y `opsLiveAlerts` (sin el primero el tablero Observatorio no pinta mapa ni gráficas). Pull + `npm run build` + `view:cache`. Sin migrate.

Atención de pánicos (14 sep 2026): migrate `panic_attentions` + `RoleAndPermissionSeeder` (`ops.panic.attend`). Overlay pánico en bucle hasta Enterado/Atender. Pull + `migrate --force` + seeder de roles + `npm run build` + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Traza GPS En vivo (15 sep 2026): `BuildSupervisorTrailService` filtra precisión > 150 m, saltos > ~130 km/h y picos aislados. Sin migrate, seeder ni `npm`. Pull + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Permisos + overlay (15 sep 2026): catálogo de matriz (dashboard, instalaciones, pánicos, SIG, etc.) para **admin y colaborador**. Pánico y Observatorio independientes. Overlay palpitante; Observatorio también en bucle. Sin migrate de tablas. Pull + `RoleAndPermissionSeeder` (crea `company.installations.*`, `ops.sig.view` y rellena grants de `company-admin`) + `npm run build` + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Matriz cliente/instalaciones (15 sep 2026): catálogo partido (nodos, personas, vehículos, etc.). Empleados/documentos recortados a puestos. Migrate `2026_09_15_150000` + `RoleAndPermissionSeeder` + `npm run build` + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Ficha folio Observatorio (15 sep 2026): grilla 2×2; fila 1 mapa+datos `h-[28rem]`, acciones fijas al pie. Pull + `npm run build` + `view:cache`. Sin migrate ni seeder. Artisan como `wcodex-zentra`.

Carga de folios (15 sep 2026): medidor verde→rojo (`load_rate`). Título **Atención de folios**; leyenda Cerrados (verde, izq.) · En trámite · Total (rojo, der.). Pull + `npm run build` + `view:cache`. Sin migrate. Artisan como `wcodex-zentra`.

Pánico inmediato (15 sep 2026): clic dispara el aviso (panel y APK, sin confirmar). **Enterado** silencia solo a ese usuario; **Atender** quita overlay y sonido a todos. PWA `zentra-sup-v46`. APK v1.5 en `public/downloads/zentra-supervision.apk`. Pull + `npm run build` + `view:cache` + `route:cache`. Sin migrate ni seeder. Artisan como `wcodex-zentra`.

Selfie de perfil APK/PWA (16 sep 2026): círculo del turno con la foto de inicio (`data:` + `GET /api/supervision/shift-photo/start-selfie`). PWA `zentra-sup-v47`. APK v1.6. Pull + `view:cache` + `route:cache`. Sin migrate ni seeder. Artisan como `wcodex-zentra`.

Modalidades de puesto (15 sep 2026): Ajustes → Modalidades (`supervisor_post_modalities`, horas 1–24; semilla 8/12/24). El puesto elige del catálogo. Pull + `migrate --force` + `view:cache` + `route:cache`. Sin seeder ni `npm`. Artisan como `wcodex-zentra`.

Mapa Supervisión + ficha de turno (16 sep 2026): En vivo sin filtros; ruta GPS al clic; Historial solo cerrados (una ruta Roads). Ficha `kind=shift` se congela en `supervisor_shifts.sheet_snapshot` al cierre. Pull + `migrate --force` + `view:cache` + `route:cache`. Sin seeder ni `npm`. Artisan como `wcodex-zentra`.

Portería consola vigilante (17 sep 2026): pánico `POST /access/ops/panic`. Puerta/turno solo el `guardia`; Operar portería entra al Resumen. Ingreso unificado. Pull + `migrate --force` si falta `2026_09_17_150000` + `view:cache` + `route:cache`. Sin seeder ni `npm` si el HTML ya está. Artisan como `wcodex-zentra`.

Ingreso/salida dos pestañas (17 sep 2026): Movimiento (busca → Ingresa/Sale) + Registros (filtros). Migrate `2026_09_17_180000` (`destination_*`, `authorized_member_id`). Pull + `migrate --force` + `npm run build` + `view:cache` + `route:cache`. Sin seeder. Artisan como `wcodex-zentra`.

Resumen servicios vs revistas (21 sep 2026): puesto = servicio. Novedades de servicio = cambios de puesto + observaciones. Revistas en contenedor aparte. Pull + `npm run build` + `view:cache` + `route:cache`. Sin migrate ni seeder. Artisan como `wcodex-zentra`.

Preview planilla parafiscal (21 sep 2026): LibreOffice convierte el recorte `.xlsx` a PDF (cache `*.xlsx.preview.pdf`). Apt una vez: `apt-get install -y --no-install-recommends libreoffice-calc fonts-liberation`. Usuario `wcodex-zentra` debe poder ejecutar `/usr/bin/soffice`. Sin `soffice` no hay 500: tabla HTML + aviso. Pull + `view:cache` + `config:cache`. Sin migrate ni `npm`. Artisan como `wcodex-zentra`.

Documentos Ver vs Gestionar (21 sep 2026): `company.documents.view` solo preview. **Descargar** (PDF/xlsx) exige `company.documents.manage`. Pull + `npm run build` + `route:cache` + `view:cache`. Sin migrate ni seeder. Artisan como `wcodex-zentra`.

Cupo por instalación + revista 40 m + una sesión (28 sep 2026): migrate `2026_09_28_210000` (`users.single_session_token`, geo opcional en `supervisor_posts`). PWA `zentra-sup-v48`. APK v1.7 en `public/downloads/zentra-supervision.apk`. Pull + `migrate --force` + `npm run build` + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Favicon único (28 sep 2026): solo `public/favicon.ico`. `partials.favicon` añade `?v=` con `filemtime` para evitar caché. Pull + `view:cache`. Artisan como `wcodex-zentra`.

Suspender acceso (24 sep 2026): ficha empresa, bloque **Acceso al sistema** (Suspender / Reactivar / Archivar). Confirmación en modal del panel. Admin empresa solo lectura + banner. Resto bloqueado. Sin migrate ni seeder. Pull + `view:cache` + `route:cache`. Artisan como `wcodex-zentra`.

Tableros en vivo (15 sep 2026): Observatorio + SIG + **Mi empresa**. JSON al cambio (Reverb) y sondeo cada 12 s si el socket no está conectado. Crear folio también refresca (alerta Observatorio). Toast de quién cambió. Mapa de conjuntos sigue de un pintado. Pull + `npm run build` + `view:cache` + `route:cache` + `config:cache`.

Para WebSocket (si no, el sondeo basta):

1. En `.env` del VPS: `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID` / `KEY` / `SECRET` (valores propios), `REVERB_HOST=zentra.wcodex.cloud`, `REVERB_PORT=443`, `REVERB_SCHEME=https`, `REVERB_SERVER_HOST=127.0.0.1`, `REVERB_SERVER_PORT=6001` (8080 es Varnish/PHP), `REVERB_BROADCAST_HOST=127.0.0.1`, `REVERB_BROADCAST_PORT=6001`, `REVERB_BROADCAST_SCHEME=http`. Las `VITE_REVERB_*` apuntan al dominio público (`443` / `https`); `npm run build` **después** de fijarlas (preferible en el VPS). Si se construye en Laragon para subir `public/build`, exportar esas cuatro variables de producción en el shell **antes** del build; si no, el bundle queda con `localhost:8080`.
2. Proceso: `php8.3 artisan reverb:start --no-interaction` como `wcodex-zentra` (systemd o Supervisor). No hace falta `queue:work` (`ShouldBroadcastNow`).
3. Nginx (directivas extra CloudPanel), luego `nginx -t && systemctl reload nginx`:

```nginx
location /app {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Scheme $scheme;
    proxy_set_header SERVER_PORT $server_port;
    proxy_set_header REMOTE_ADDR $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_pass http://127.0.0.1:6001;
}
```

**Artisan cache siempre como `wcodex-zentra`.** Si `view:cache` corre como root, Gestionar ficha da 500 (`Permission denied` al escribir `storage/framework/views`). Tras el cache: `chown -R wcodex-zentra:wcodex-zentra "$SITE"`.

APK Supervisión: el VPS no lo fabrica. Va en el repo (`public/downloads/zentra-supervision.apk`). Tras pull: `route:cache` + `view:cache`. Descargas: `/company/descargas` y `/admin/descargas`.

```bash
SITE=/home/wcodex-zentra/htdocs/zentra.wcodex.cloud
cd "$SITE"
sudo -u wcodex-zentra git pull --ff-only origin main
sudo -u wcodex-zentra -H bash -lc "cd '$SITE' && php8.3 /usr/local/bin/composer install --no-dev --optimize-autoloader --no-interaction"
sudo -u wcodex-zentra -H bash -lc "cd '$SITE' && npm ci && npm run build"
sudo -u wcodex-zentra -H bash -lc "cd '$SITE' && php8.3 artisan migrate --force --no-interaction"
sudo -u wcodex-zentra -H bash -lc "cd '$SITE' && php8.3 artisan db:seed --class=RoleAndPermissionSeeder --force --no-interaction"
sudo -u wcodex-zentra -H bash -lc "cd '$SITE' && php8.3 artisan config:cache && php8.3 artisan route:cache && php8.3 artisan view:cache"
chown -R wcodex-zentra:wcodex-zentra "$SITE"
```

Cron del sitio: `* * * * * php8.3 artisan schedule:run`.

El indexador de Documentos no depende del MIME de `.mjs` (el worker se carga como blob). Si otro módulo ES falla en consola con `application/octet-stream`, en el vhost de CloudPanel (directivas extra de Nginx):

```nginx
types { application/javascript mjs; }
```

Luego `nginx -t && systemctl reload nginx`.
