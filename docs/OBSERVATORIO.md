# Observatorio (tablero + API)

Intake de reportes escolares y seguimiento de eventos. No es portería ni PQRS de Supervisión.

**Última actualización:** 27 noviembre 2026

## Piezas

| Pieza | Qué es |
|--------|--------|
| **Reporte** | Denuncia. Canal (`source`) + quién (`reporter_role`). Puede llevar pin (lat/lng). |
| **Evento** | Incidente. Folio `EV-000123`. Varios reportes del mismo colegio y tipo se unen si el evento sigue abierto y el último reporte de ese tipo fue hace menos de 1 hora (`OBSERVATORY_MERGE_WINDOW_MINUTES`). Cerrado nunca recibe más reportes. El admin de esa instalación puede unir folios a mano o sacar un reporte a un folio nuevo. |

## Fuentes

En la ficha: `tipo · Canal · Rol · fecha` y abajo el nombre, o **Anónimo**.

| Quién | Dónde | Canal · Rol |
|--------|--------|-------------|
| Alumno, padre, vecino | Link `/o/{slug}` | Link público · Alumno / Padre / Vecino |
| Rector / apoyo | Panel `/client/observatory` (ya tienen usuario) | Panel · Rector / Apoyo |
| Supervisor de patrulla | PWA Supervisión → Observatorio | App de patrulla · Supervisor |
| Vigilante | Minuta, novedad, si la instalación es colegio y tiene puerta | App de patrulla · Vigilante |
| Software de Secretaría | `POST /api/observatory/reports` | API · Sistema externo |

Anónimo (todas las superficies): aviso «se oculta tu nombre y teléfono; solo se muestra la denuncia». No se guarda nombre, teléfono ni `reported_by_user_id`. Sí quedan canal y rol.

## Público `/o/{slug}`

Ejemplo: `/o/palmas-del-ingenio`. Solo instalaciones con perfil de sitio `observatory_community` (por defecto Colegio) y activas. Tres pasos, móvil, sin app:

1. Colegio (nombre o DANE)
2. Qué pasó + tipo (amenaza / riña / hurto / otro) + mapa satélite (pin en el colegio; se arrastra) + hasta 3 fotos (cámara y miniatura; opcional)
3. Quién eres (alumno / padre / vecino) + anónimo o identificado + «Recordarme en este teléfono»

Aviso de menores (Normoteca). Anónimo no guarda nombre ni teléfono. Alumno: el nombre de ese reporte no se guarda en el teléfono (Ley 1581). Padre/vecino: si marcan recordarme, el siguiente ingreso en **ese** celular salta a rellenar colegio/hecho. Otro celular empieza de nuevo.

Si no mueven el pin, se guarda el del colegio. Sin pin de colegio ni API, las coordenadas quedan vacías.

En el Tablero, **Compartir link** abre el modal con la URL `/o/{slug}` (Copiar / Cerrar). El listado hace scroll (`max-h` 90vh); con más de 6 clientes hay buscador. Rector y apoyo reportan desde **Nuevo reporte** (botón en el header del panel cliente, slot `$actions`). Empresa o admin del cliente ven el botón; al abrir, el sistema dice que con ese usuario no pueden reportar.

## App de patrulla

Turno abierto. Entrada **Observatorio** (aparte de la revista). Colegio, tipo, texto, **mapa con pin arrastrable**, **1 a 3 fotos** (cámara, miniaturas; la primera es obligatoria), anónimo. Colegios de la empresa en el paquete offline. `POST /api/supervision/observatory/reports` con `photos[]` y lat/lng.

Un reporte nuevo no abre el centro. Suena solo para quien gestiona el módulo, hasta que cierra el aviso, atiende o toca el pin. En el mapa el pin del folio Nuevo palpita en rojo y el mapa hace zoom una sola vez; al abrirlo después solo palpita. Clic en la instalación muestra su tarjeta (nombre, dirección, comuna, DANE, puestos, guardas y compartir) y, si el folio sigue Nuevo, la del reporte a la izquierda, con fuente, observación y enlace al folio. Las dos quedan a 1 px de la cabeza del pin y del mismo tamaño. Otro clic en el pin o la X la cierra. Al tocar otro pin, la tarjeta anterior se va. La primera fila del tablero (mapa, convenciones y reportes) queda un 15 % más alta. El contorno del pin palpita en neón mientras el folio sigue Nuevo, y el grupo que lo esconde al alejar el zoom también. El recorrido del supervisor se pide al hacer clic; el punto GPS solo mueve la moto. En otra página el aviso va abajo a la derecha: Ver mapa y cerrar para quien ve Observatorio, y Atender para quien lo gestiona. Notificaciones, entre el nombre y Cerrar sesión, se llena al abrir la página y cuando el canal avisa. Si el canal se cae, esa lista se pide cada 12 segundos. **Quien reporta no oye ni ve la alerta.** La lista sale de `GET /company/ops/alerts.json` y `/client/ops/alerts.json`, al abrir y cuando el canal avisa. El pánico por usuario lo oyen quienes tienen **Atención de pánicos** o **Supervisión**; Observatorio no alcanza, y viceversa. Quien tiene `ops.panic.attend` ve **Atender** (ficha en `/company/panics`); el primero se queda la ficha y la lista deja de devolver ese pánico: overlay y sonido se apagan en todos. **Enterado** silencia y recuerda el id en ese navegador; los demás siguen oyendo. El botón Pánico (panel y APK) dispara al toque, sin confirmar.

## Minuta

En el libro de minuta (`/access/guard_logs`), asunto **Novedad** y ubicación de un **colegio con puerta**: check «También al Observatorio» + tipo + anónimo. Sin puerta de colegio, no se muestra. No es el pánico.

## Estados

`nuevo` → `en_atencion` → `cerrado`. **Los gestiona el admin de instalaciones** de esa instalación (`client-installation-admin` con `installation_permission=admin`) y, desde el panel empresa, quien tenga **Gestionar** en Observatorio (admin de empresa; colaboradores según su matriz), en la ficha:

- **Agregar:** observación obligatoria. Desde Nuevo pasa a En atención. Si ya está en atención, el folio no cambia y la nota va a la bitácora.
- **Cerrar folio:** solo En atención; observación obligatoria. No se reabre.

Cancelar cierra el recuadro, no el folio. El apoyo ve, reporta y no cambia estado ni une. `client-admin` y la empresa con **Ver** solo leen. El botón **Nuevo reporte** se ve siempre en el panel cliente (y si la empresa opera el cliente); si el usuario no es rector/apoyo, al abrir dice que con ese usuario no puede reportar.

El mismo admin (o la empresa con Gestionar) puede **unir** otro folio del mismo colegio o **sacar** un reporte a un folio nuevo (el evento debe tener al menos dos reportes). No se une ni se saca de un evento cerrado.

## Quién ve

| Actor | Superficie |
|--------|------------|
| Comunidad | `/o/{slug}` |
| Admin instalaciones / apoyo | `/client/observatory/events` — solo sus instalaciones. Solo el administrador (no el apoyo) cambia estado, une folios o saca un reporte. Ambos pueden **Nuevo reporte**. |
| Admin del cliente | Mismo listado, todo el cliente. Ve **Nuevo reporte** pero no puede enviarlo. Sin cambiar estado ni unir. |
| Empresa | `/company/observatory/events` — clientes de la empresa. Con **Gestionar** (`observatory.events.update`): cambia estado y pasa reportes. Con **Ver**: solo lectura. Tipos, umbrales, delitos, cifras y log se parametrizan en Ajustes (`company.settings.manage`). |
| Colaborador con Observatorio | Mismo panel empresa. Grant a nivel empresa: todos los clientes y el **detalle** del evento. Grant a cliente o instalación: ese alcance. |
| Supervisor | PWA Observatorio |
| Vigilante | Minuta → Observatorio si hay puerta de colegio |
| Software de Secretaría | API key creada en Ajustes de empresa → Observatorio → API keys, o por el súper admin en Integraciones API. Solo los endpoints y clientes que se le dieron |

Permisos de operación: `observatory.view`, `observatory.events.update`. Parametrizar el motor y las API keys: `company.settings.view` (ver) y `company.settings.manage` (cambiar). Tras el alta de un permiso nuevo: `php artisan db:seed --class=RoleAndPermissionSeeder`. Este corte no agrega permisos.

## Pasar reporte

En la ficha (`/client/observatory/events/{id}` o `/company/observatory/events/{id}`), el admin de esa instalación o la empresa con Gestionar pasa un reporte a un folio nuevo, a uno existente de la misma sede o a otra instalación de la misma empresa (en el panel cliente, del mismo cliente). El destino puede estar nuevo, en atención o cerrado y no cambia de estado. La justificación es obligatoria. El reporte lleva código `RP-` + id y no cambia al moverse. La bitácora de origen y la de destino anotan ese código. Si el folio abierto se queda sin reportes, se cierra para seguir consultándolo. De un folio cerrado no se sacan reportes. En la novedad solo está el texto «Pasar reporte»; el clic abre un modal al centro con la instalación, el folio de esa instalación y el porqué. `client-admin`, apoyo y empresa con Ver no ven el texto.

## Tablero y Eventos

Pestañas **Tablero** | **Eventos** (cuelgan del header, no van dentro de la barra).

- **Encabezado** (slot `actions`, empresa y cliente): Tablero = `[Periodo] [Filtros (n)] [Compartir link] [Descargar PPTX]`; Eventos = `[Periodo] [Buscar] [Filtros (n)]`. Periodo = `period-picker` de Supervisión; sin `from/to` se usa 1 ene del año → hoy. Buscar, solo en Eventos, filtra la tabla al escribir sin recargar: folio, sede, cliente, riesgo, estado y fecha de todos los folios del periodo y de los filtros ya aplicados (`GET …/observatory/events/rows.json`, tope 1000). Si se borra el texto, vuelven los 20 de la página. Filtros (`observatoryFilters`, `partials/filters-panel`): buscador de cliente o instalación (`client_id` / `installation_id`; en cliente solo sus instalaciones), Estado, Tipo de evento (slug), Comuna y, en Eventos, «Texto o folio» (`q`: título, reporte, instalación, DANE, cliente, estado, riesgo, fecha, `EV-000024` o `24`). Chips con × y «Limpiar todo». Todo filtra tarjetas, mapa, gráficas, medidor, eventos, en vivo y PPTX (`ObservatoryFilters`). Grano automático: hasta 62 días por día, más por mes. Sin botón API. En el encabezado del mapa van Eventos, Nuevos, En atención y Cerrados como texto, más Mapa y Satélite. Sobre el mapa van Exógeno, Endógeno, los modos y el botón Catálogo: abre el listado del suiche, a la derecha, con fondo casi transparente, y el clic filtra como antes la leyenda. La fila es mapa 60 %, convenciones y supervisores 20 % y reportes 20 %. No hay tarjetas de KPI ni los catálogos de riesgo al lado del mapa. **Todas** encuadra Cali y pinta las 22 comunas. Una comuna hace zoom a ese polígono. La moto se ve siempre. El primer clic acerca el mapa a su recorrido; el segundo quita la línea y vuelve a mostrar todo el mapa. Los reportes van en la tercera columna, como un párrafo corto. Solo entran clientes con Observatorio: una revista, alarma o apoyo de un cliente que solo tiene Supervisión no sale ahí. En Mi empresa el listado sigue con todos. El mismo listado está en Mi empresa. En el encabezado del mapa cada cifra va junto a su texto (Eventos 12) y se actualiza con el aviso en vivo. Segunda fila, tres columnas iguales: **Atención de folios** más el total de folios (media dona con el mismo grosor de anillo que Fuentes, un poco más grande y centrada en el hueco; puntas y cortes rectos; solo se pinta el color del estado que tiene folios). La leyenda Cerrados / En trámite / Nuevos baja al borde de la tarjeta. Un centímetro sobre el borde del arco va la tarjetica digital de Gestión (marco hundido, visor iluminado; texto y porcentaje en la misma línea y del mismo tamaño). Gestión = `(cerrados + en trámite × 0,5) / total`: sube al cerrar (completo) o al pasar a trámite (la mitad). Un folio nuevo no suma. · **Fuentes** (dona con el valor dentro; la leyenda baja al borde de la tarjeta) · **Orígenes** (cilindros horizontales, en este orden: Alumno, Padre, Vecino, Usuario panel, Usuario API, Usuario app patrulla; se suma otro origen agregando una fila en `BuildObservatoryBoardService::originDefinitions`; en cero se ve el tubo vacío y la etiqueta). Tercera fila, tres columnas iguales: **Tendencia** y, en la misma fila, Por día o Por mes según el periodo (línea) · **Delitos** y, en la misma fila, los más reportados (un cilindro de 22 px por delito; una comuna del encabezado limita el conteo; sin comuna es toda la ciudad; si no caben, scroll interno) · **Reportes por instalación** (cilindro de 22 px por sede, partido por delito; buscador que ignora tildes; scroll interno). La tarjeta de esas barras titula la fila y dice Total de reportes y Esta barra. Orígenes usa el mismo cilindro y ocupa el alto de la tarjeta. Fuentes, Orígenes y Tendencia usan una paleta diferenciada, o el color que la empresa eligió con la brocha (solo gestión del Observatorio). Delitos y cada tramo de la sede usan el color del delito. Las barras quedan del grosor de la dona (22 px). Si no caben en el alto fijo de la tarjeta, el scroll es interno. Las tarjetas del tablero llevan el verde y el borde de la ficha. Atención de folios sigue en rojo, naranja y verde. Esos gráficos usan los filtros del encabezado. Cuarta fila, ancho completo: **Riesgo por instalación** (ranking por R final, scroll interno, buscador de sede que ignora tildes, sin subtítulo). El semáforo es un cilindro horizontal de ECharts (mismo trazo que los cilindros acostados de Decowandy: cuerpo recto, tapa plana a la izquierda y disco solo en la punta). El color sale de la banda del motor. Si no hay R final, el tubo queda vacío. Los gráficos son ECharts y se cargan solo en el tablero. En vivo: sin sondeo periódico. Reverb avisa al guardar un reporte, al cambiar un folio, al pasar un reporte, y también con revista, alarma y apoyo. Ese aviso pide el tablero una vez y redibuja tendencia, delitos, instalaciones, fuentes, orígenes, riesgo por instalación y el semáforo. Si los números no cambiaron, los gráficos no se vuelven a crear. El PPTX sigue mencionando los días con más reportes. El mapa abre en Endógeno agrupado. El PPTX usa los mismos filtros; solo cifras. Tema claro: `.obs-card` usa `--ui-surface`; los gráficos leen `data-theme` al pintarse. Alpine: `panelSidebar` (layout) + `observatoryBoard` / `observatoryMap`. Si `app.js` no registra `panelSidebar`, el mapa y las gráficas quedan en blanco.
- **Eventos:** tabla folio / instalación / tipo / estado / abierto / Ver (+ cliente en empresa). **Ver** abre la ficha. El buscador del encabezado recorre todos los folios de esa vista, no solo la página de 20.

## Ficha

Cuatro celdas compactas: mapa, ficha, novedades y bitácora, con el verde del sistema y el color del estado. En pantallas medianas y grandes con altura suficiente caben sin scroll de página. Si la pantalla es baja o es un teléfono, la página hace scroll y cada celda conserva el suyo. La ficha, las novedades y la bitácora siempre hacen scroll interno. El mapa abre en la comuna de esa sede y solo pinta ese polígono; los agrupados son los reportes de ese folio. La ficha muestra folio, estado, sede, dirección, comuna, DANE, cliente y apertura; si está cerrado, quién y cuándo. Versión = 1 + filas de bitácora; el ícono dice por qué cambió. Cada fila de la bitácora lleva la versión que produjo. Cada novedad muestra su `RP-`. Fotos y video van en miniaturas del mismo tamaño; el clic abre un modal al centro y, si hay más de una, se pasa a los lados. Rector: Agregar / Cerrar folio.

## API

Para el software de Secretaría (u otro sistema). La **API key** la crea el administrador de empresa en **Ajustes → Observatorio → API keys** (`/company/ajustes`, permiso `company.settings.manage`) o el súper admin en la ficha de empresa → **Integraciones API** (`/admin/companies/{id}/integraciones`). Es de un usuario de la empresa (existente o externo colaborador con Observatorio en Ver, en toda la empresa o en clientes elegidos) y solo abre los endpoints marcados. Encabezado `Authorization: Bearer <key>`. Sin el permiso: 403 `code=api_key_ability`; revocada o vencida: 401. Una key vieja no gana sola escritura ni `observatory.risks.read`: hay que regenerarla o crear otra. `last_used_at` queda en la key aunque se revoque. El token personal (`POST /api/auth/login`) sigue funcionando. No censo ni portería.

El primer llamado de una integración es `GET /api/auth/me`. La respuesta trae `api_abilities`: esas cadenas son el techo de la key. `*` significa todas. El sistema que se conecta reparte a sus usuarios un subconjunto de ese techo; no inventa permisos que la key no tiene. Si `api_abilities` no viene, la key es de una versión anterior y hay que regenerarla.

La key de escritura no puede pertenecer al rol `company-admin`. Ese usuario solo consulta: `POST /api/observatory/events` y `POST /api/observatory/reports` responden 403 con el texto «La empresa solo consulta el Observatorio.». El usuario externo que crea Zentra es `colaborador`.

No hay webhook del Observatorio. El de WhatsApp (`/api/webhooks/meta`) no abre folios. Para enterarse de cambios se consulta `GET /api/observatory/events?updated_since=` con fecha ISO (`updated_at` mayor o igual). El listado ya trae `contains_minor_media` y `updated_at`; no hace falta pedir el detalle de cada folio solo por esa marca. Cada página trae 20 eventos: el corte completo se arma recorriendo `page` hasta `meta.last_page`.

| Método | Ruta | Scope | Quién |
|--------|------|--------|--------|
| GET | `/api/auth/me` | la key | Devuelve el usuario y `api_abilities` |
| GET | `/api/observatory/events` | `observatory.events.read` | Secretaría, rector/apoyo (sus instalaciones), empresa. Filtros del listado más `updated_since`. Cada fila trae `contains_minor_media` y `updated_at` |
| GET | `/api/observatory/events/{id}` | `observatory.events.read` | Igual. Si el reporte es de un menor, oculta nombre, teléfono, fotos, video y GPS (`contains_minor_media`) |
| GET | `/api/observatory/events/export` | `observatory.events.read` | Mismos filtros del listado, incluido `updated_since`. JSON o CSV. Tope 2000 filas (`X-Export-Limit`, `X-Export-Truncated`) |
| POST | `/api/observatory/events` | `observatory.events.write` | Abre folio. Misma unión de 1 h (mismo colegio y riesgo). La empresa no. `201`: `folio`, `merged` y `report` con `id` (número de reporte), `event_id`, `folio` y `merged` |
| PATCH | `/api/observatory/events/{id}` | `observatory.events.write` | Estado nuevo → en atención → cerrado, y/o responsable (`assigned_to_user_id` de un usuario de Zentra que cubra el colegio). `nota` de al menos 10 caracteres. Una nota sin cambio de estado solo se acepta si el folio ya está en atención. Un cerrado no se reabre. `200`: `{ "event": { ... } }` |
| GET | `/api/observatory/board` | `observatory.board.read` | Cifras. No cambia umbrales |
| GET | `/api/observatory/sites` | `observatory.sites.read` | Colegios e instalaciones del alcance |
| GET | `/api/observatory/risks` | `observatory.risks.read` | Banda, R final y alertas sin acuse. No cambia el motor |
| POST | `/api/observatory/reports` | `observatory.reports.write` | Canal API. Rector/apoyo o Sistema externo según el usuario. Empresa no |
| GET | `/api/observatory/openapi.json` | sesión de Ajustes o key `observatory.*` | Contrato. Ya no es público y no envía CORS `*` |
| GET | `/docs/observatory` | `company.settings.view` o `manage`, o súper admin | Swagger |

Alumno o vecino menor de edad no puede ir anónimo y exige `minor_treatment_accepted`. El POST de folio reutiliza el mismo servicio que el reporte y no crea folio vacío. El número que se muestra al usuario es `RP-` más el `id` del reporte, rellenado a 6 dígitos, y el folio `EV-` que viene en `folio`. Hay que guardar los dos.

Esa API no es el webhook de WhatsApp. La key sale de Ajustes o de Integraciones API; el webhook entra solo y no crea folios. El contrato vivo es `GET /api/observatory/openapi.json` y los PDF de Ajustes → Observatorio → API keys.

## WhatsApp (buzón)

App **Observatorio SJ** (`114531311572242`), cuenta `1563910605572064`, número **+57 310 246 6733**. No usa el 315 ni el 555.

| | |
|--|--|
| Verificación | `GET /api/webhooks/meta` (`hub.mode=subscribe`, token, `hub.challenge`) |
| Mensajes | `POST /api/webhooks/meta` con `X-Hub-Signature-256` (`sha256=` + HMAC del cuerpo y `META_APP_SECRET`) |
| Política | `GET /privacidad` |

`.env`: `META_APP_SECRET`, `META_WEBHOOK_VERIFY_TOKEN`, `META_PHONE_NUMBER_ID`. En producción el id del 310 es `1390897910781326`. Otro id responde 200 y no se guarda. Sin secreto o con firma mala: 403.

`ReceiveMetaWebhookService` escribe en `meta_webhook_messages` (`message_id` único, texto, tipo, remitente, fecha). Un estado sin `messages` no crea fila. Si no guarda, el log `meta.webhook.skipped` deja el id y el campo (sale como error porque `LOG_LEVEL=error`); no incluye el texto ni el teléfono de quien escribe.

La cuenta tiene que estar suscrita a la app (`POST /{cuenta}/subscribed_apps`). El botón de prueba de Meta no usa el 310.

### Conversación guiada (27 nov 2026)

Cada mensaje nuevo del 310 dispara `ProcessMetaWebhookMessage` (cola) → `MetaObservatoryBot`. Estado en `meta_conversations` (una abierta por `wa_id`; vence a los `META_CONVERSATION_TTL_MINUTES`, 120 por defecto; «cancelar» la cierra). La pregunta sale en texto y, si cabe, con botones. Graph devuelve un id; si el acuse es `failed`, se anota código y título y se reenvía el texto guardado (`WhatsAppOutboundReceipt`).

Un mensaje por paso:

1. Política. «Hola, el Observatorio de SJ Seguridad Privada está disponible para atenderte…» y el enlace `/privacidad`. Botones: Sí acepto, No acepto. Si acepta, no se vuelve a preguntar en ese teléfono (`authorization_accepted_at`). No acepto cancela.
2. ¿Quién eres? Alumno, Padre o Vecino (`ObservatoryReporterRole::publicOptions()`). Rector, apoyo y campo no salen aquí.
3. ¿Eres mayor de edad?
4. ¿Guardamos quién eres, si eres mayor de edad, el número y el nombre de contacto? Si sí, el siguiente reporte salta los pasos 2, 3 y 4. Si no, se preguntan otra vez. El nombre va en `observatory_reporter_memories.contact_name`. Un adulto guardado vence a los 12 meses; un menor no vence.
5. Sede: escribe el nombre o envía la ubicación y elige de la lista. Solo colegios con perfil Observatorio comunidad.
6. ¿Por qué situación quieres reportar? Los riesgos activos de la empresa. No hay texto libre: el cuerpo del reporte queda con el nombre del riesgo.
7. Evidencia: hasta 2 fotos y 1 video de 30 s / 20 MB, o Listo.
8. ¿Cómo deseas realizar el reporte? Anónimo o Con mi nombre. Un menor no va en anónimo.
9. Cierre: «Gracias por tu reporte RP-000151. Fue registrado con éxito en la instalación [nombre], en el folio EV-000151.»

Si la misma persona repite sede y tipo dentro de la ventana de 1 h, no se crea otro reporte. Al final llama a `SubmitObservatoryReportService` con `source=whatsapp`.

Si es anónimo, al cerrar se borran nombre y teléfono de `meta_conversations` y `meta_webhook_messages`.

`.env`: `META_OBSERVATORY_CLIENT_ID` (82 = Secretaría de Educación en producción), `META_ACCESS_TOKEN` (token permanente de usuario del sistema, solo en el VPS), `META_GRAPH_VERSION` (`v27.0`), `META_CONVERSATION_TTL_MINUTES`. Sin token o cliente, el bot no hace nada (log `meta.bot.unconfigured`). El cliente debe estar activo y con Observatorio.

Envío y descarga de fotos: `WhatsAppGateway` (`CloudApiWhatsAppGateway`). Solo responde dentro de las 24 h del último mensaje del usuario.

## Riesgos (pestaña)

La empresa entra desde **Ajustes → Observatorio**. API keys y Motor de riesgos abren página completa (`/company/ajustes/integraciones` y `/company/ajustes/riesgos`), no un modal. En el motor quedan cuatro pantallas: umbrales y pesos, delitos y reportes, log y cifras por comuna. No hay pestaña Riesgos en el Observatorio de empresa (siguen Tablero y Eventos). Guardar pide `company.settings.manage` (`PUT /company/observatory/risk` y `company/observatory/crimes*`). Acusar una alerta y la operación diaria del tablero siguen en `observatory.events.update`.

La pestaña se llama **Riesgos**. La matriz de criticidad es 5×5: impacto por probabilidad o urgencia, cruce 1–25. El peso que entra al motor es `((cruce) / 25) × 10`, así que 5×5 sigue valiendo 10. R comuna, R sede y R final no cambian: siguen en 0–100, con α, β, γ, decaimiento λ y la escala K. R comuna es el año calendario, no el periodo del tablero. R sede suma el histórico con decaimiento. Sin coordenada ni vereda, la sede dice «Sin comuna / sin geolocalización» y su R comuna queda en 0.

El nivel de una celda 5×5 es crítico desde 20, alto desde 12, medio desde 6 y el resto bajo. Esos colores son los mismos del semáforo de R final, pero la escala no: cada celda es el producto 1–5 × 1–5, así que el número salta (de 16 a 20 no hay 17, 18 ni 19). El semáforo de 0–100 sigue siendo continuo, con los umbrales de Ajustes. La leyenda lista solo los productos que existen en cada banda. Ayuda, en cada pantalla del motor, son pasos cortos con flecha y las pastillas Bajo, Medio, Alto y Crítico. Volver y Ayuda quedan a la derecha. En comunas, Guardar sigue en esa fila. En el motor, Historial abre el registro completo: fecha, quién y el cambio en español, sin claves internas. En delitos y en reportes las columnas quedan iguales: Nombre, Impacto 1–5, Probabilidad o Urgencia 1–5, Cruce 1–25, Peso 0–10, Nivel y Acciones.

El log muestra 20 reportes por página, del más reciente al más antiguo. La búsqueda filtra al escribir, por número, instalación, comuna o tipo, y el modal filtra por instalación, tipo, banda del cruce, folio y fechas. La tabla se actualiza sin recargar la pantalla. Esa banda usa los mismos cortes del motor. Limpiar quita la búsqueda y los filtros y deja solo esa sección. El aporte se calcula en la página visible y no es un filtro. El semáforo de R final sigue los umbrales 0–100. La banda inferior solo aparece en el cilindro cuando el umbral bajo es mayor que 0; si es 0, el protocolo inferior se muestra como banda opcional. El log del aporte usa la escala 0–10 (crítico desde 8, alto desde 4.8, medio desde 2.4) y no se compara con 30 / 60 / 80.

Un folio cerrado conserva el 100 % de su aporte ya decaído. Si la empresa baja ese factor, el log muestra el aporte ya multiplicado y la leyenda «Cerrado · factor N%». Ese es el valor que entra en R sede.

Cada guardado de parámetros, catálogos 5×5 o cifras deja un registro con el valor anterior, el nuevo y quién lo hizo. En el motor se anotan la última revisión y la próxima. El tablero muestra el protocolo operativo de cada banda.

Con las alertas activas, la primera vez que una sede cae en alto o crítico se avisa una sola vez. Si la banda no cambia, no se duplica. Si se apagan, solo se actualiza la banda observada; al encenderlas no se avisan cambios que ocurrieron mientras estaban pausadas. «Marcar revisada» guarda quién y cuándo. En la ficha de la instalación, el perfil de sitio que ya existe se completa con horario crítico (diurno, nocturno o 24/7) y una nota de contexto. El tablero los muestra bajo el nombre de la sede.

Arriba, la empresa carga los delitos del mapa (nombre y color) y las cifras del año. La grilla se llama **Cifras por comuna**: una tabla de las 22 comunas y otra de las 93 veredas y 2 sectores rurales de Cali (Acuerdo 0636 de 2026, códigos `v01`–`v95`). Cada tabla tiene su buscador: oculta la columna (también el ancho fijo) y no distingue tildes ni ceros a la izquierda. Enter en un número o en el buscador no guarda; solo el botón Guardar. Ocultar una columna no la borra al guardar. Eso no sale de los reportes. Abajo siguen los tipos del link y de WhatsApp, uno por cliente. Semilla endógena en 1–5: Amenaza 4×4, Riña 3×3, Hurto 3×3, Otro 2×3. Los ejes que estaban entre 6 y 10 se escalaron a 1–5 (10 y 9 quedan en 5, 8 y 7 en 4, 6 en 3).

En el mapa el suiche es **Exógeno / Endógeno**. El periodo es el del encabezado del tablero. Las cifras de riesgo están por año: un periodo de un año pinta ese año y, si cruza dos, se suman.

- **Exógeno:** solo la comuna, sin pines de instalación. Agrupado es la dona en el centro de cada comuna. Mapa de calor es solo el polígono, de azul a rojo. Comuna es el círculo blanco con la cantidad, uno por comuna. El delito en cero no se pinta. La leyenda filtra el delito.
- **Endógeno:** Agrupado (dona en la instalación), Mapa de calor (punto de color en la instalación) e Instalaciones (círculo blanco con la cantidad), con los reportes del periodo. Sin reportes queda el mismo pin del modo, con total 0. Al alejar, las sedes se juntan: dona o círculo con el total del grupo, y en calor un punto del color del grupo, sin número. Las motos de los supervisores no entran en el grupo y quedan por encima. Una sede fuera de comuna usa las cifras de su vereda para el R comuna; comunas y veredas se normalizan por separado.

## Tipos (catálogo del cliente)

Los crea y edita el **admin del cliente**. En la empresa los cambia quien tiene `company.settings.manage` (pestaña Tipos: buscador de cliente en el encabezado; crear, editar, activar/desactivar, eliminar). `observatory.events.update` ya no edita tipos. Con reportes no se borra (se desactiva); siempre queda uno activo. **Copiar estos tipos a otros clientes** crea en los destinos los que falten por nombre (sin tildes ni mayúsculas) y no toca los existentes (`ManageObservatoryReportTypesService`). Semilla: Amenaza N3, Riña N2, Hurto N2, Otro N1. El link `/o/{slug}`, el panel, la PWA y la minuta usan esos tipos. En el tablero empresa (Todos), leyenda, chips y gráficos agrupan por slug para no repetir el mismo tipo de cada cliente.

Puntaje del colegio = suma de niveles de sus reportes. Tablero: líneas por tipo (día/mes/año) y días pico.

## Mapa

En Endógeno entran las instalaciones activas con coordenadas de clientes que tienen Observatorio, aunque no tengan reportes. En Exógeno el mapa no pinta instalaciones: solo la comuna (dona, polígono o círculo). Sin latitud y longitud una sede no se puede colocar en Endógeno. Gota = reporte. En el tablero de empresa el mapa lista todos los turnos abiertos, con el recorrido ya en los datos del turno. El clic pinta esa ruta y la encuadra; otro clic, o elegir otro supervisor, quita la línea anterior y encuadra motos e instalaciones. En el de cliente, solo si ese cliente tiene también Supervisión. No pinta pines de revista, alarma ni apoyo. Modos del suiche: Agrupado, Mapa de calor y Comuna o Instalaciones. El calor de riesgo pinta el polígono; el de reportes es un punto. Google quitó `HeatmapLayer` en Maps JS 3.65. La gota lleva margen en el SVG para que Maps no recorte la punta al acercar. Requiere `GOOGLE_MAPS_API_KEY`. El intake público `/o/{slug}` solo lista perfiles con Observatorio comunidad.

Capa y filtro: **22 comunas urbanas de Cali** (IDESC), ruta relativa `/geo/cali-comunas.geojson`. Cada polígono muestra su nombre. El texto no captura el clic. En Agrupado, Instalaciones y Comuna el nombre queda detrás del pin; en Mapa de calor sigue sobre el color. En Exógeno, si hay dona o círculo, el nombre queda debajo del número. **Todas** (sin `?comuna=`) encuadra Cali y pinta las 22. Una comuna recorta y hace zoom a ese polígono. Fuera del perímetro: **Fuera de Cali**.

La **ficha de la instalación** usa la misma capa: al poner el pin, si cae en una comuna de Cali se guarda y se muestra la comuna IDESC (contorno en el mapa de al lado). Si el pin no cae en una comuna, el área queda en **Zona rural** y un selector lista las veredas y sectores rurales de Cali (`CaliVeredaCatalog`). La elegida se guarda con `area_kind` vereda y la etiqueta «nombre · corregimiento». Fuera de Cali no hay polígono. En la misma ficha, el horario crítico y la nota de contexto alimentan la fila de riesgo del tablero; el perfil de sitio sigue siendo el catálogo que ya existía (Colegio, Conjunto/PH, Bodega, Oficina, Otro).

## Módulo

En la ficha del cliente, checkbox **Observatorio**. Si no está chuleado, no aparece en el sidebar del cliente. Empresa siempre ve `/company/observatory`.

## Pliego (Anexo 7.5)

Texto literal: fuentes diversas + origen. Visita: Secretaría de Educación de Cali.

| Pedido | Estado |
|--------|--------|
| Maestro, mapa, pines, calor, intake, folio, bitácora, tablero, API | Hecho |
| Priorización configurable | Hecho: catálogo tipo + nivel + color |
| Filtros/capas territoriales | Hecho: comunas urbanas Cali (IDESC). No cubren el Valle |
| Salida de resultados (export) | PPTX del tablero filtrado, fondo claro, 8 láminas: portada, resumen, atención y fuentes, orígenes y tendencia, delitos y reportes, top 20 de riesgo por instalación, riesgo delictivo por comuna y cierre. Gráficos con el mismo formato de ejes/etiquetas que Supervisión. Se arma solo al descargar. El botón baja el archivo sin salir del tablero. |

## Siguiente

v1 del Anexo 7.5 cerrada. El WhatsApp guiado abre folios con texto, fotos y un video. Falta la bandeja de revisión (ver `PENDIENTES.md`).
