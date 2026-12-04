<?php

declare(strict_types=1);

namespace App\Services\Observatory;

final class BuildObservatoryOpenApiSpec
{
    /**
     * @return array<string, mixed>
     */
    public function execute(): array
    {
        $server = rtrim((string) config('app.url'), '/');

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Zentra Observatorio API',
                'version' => '1.1.0',
                'description' => implode("\n\n", [
                    'Eventos y riesgos escolares del **Observatorio**. No incluye censo, portería ni facturación.',
                    'Autenticación: **API key** entregada por soporte de Zentra. En cada petición: `Authorization: Bearer {api_key}` y `Accept: application/json`. En esta página: botón **Autorizar** → pega la key (sin la palabra «Bearer»).',
                    'Primer llamado: `GET /api/auth/me`. `api_abilities` es el techo de la key. `*` significa todas. El sistema integrado reparte a sus usuarios solo un subconjunto de esa lista.',
                    'Alcance: la key solo entra a los endpoints que se le dieron y solo ve los clientes y colegios de su usuario. El usuario `company-admin` no puede abrir reportes: responde 403 «La empresa solo consulta el Observatorio.».',
                    'Sincronización: no hay webhook de folios. Se consulta `GET /api/observatory/events?updated_since=` (fecha ISO, `updated_at` mayor o igual). El listado ya incluye `contains_minor_media` y `updated_at`.',
                    'Duración: una key sin fecha de vencimiento funciona hasta que se revoque o regenere; con fecha, deja de funcionar al pasar ese día.',
                    'Respuestas en JSON. `401` = key inválida, revocada o vencida. `403` = la key no tiene ese permiso (`code: api_key_ability`), el usuario es la empresa que solo consulta, o el dato está fuera de su alcance.',
                    'Un reporte nuevo se une al folio abierto del mismo colegio y riesgo endógeno si el último de ese riesgo tiene menos de 1 hora. El `201` trae `report.id` (número de reporte) y `folio`.',
                ]),
            ],
            'servers' => [
                ['url' => $server, 'description' => 'Zentra'],
            ],
            'tags' => [
                ['name' => 'Sesión', 'description' => 'Login personal (uso interno). Las integraciones usan API key: no lo necesitan.'],
                ['name' => 'Observatorio', 'description' => 'Eventos, reportes y riesgos'],
            ],
            'paths' => [
                '/api/auth/login' => [
                    'post' => [
                        'tags' => ['Sesión'],
                        'summary' => 'Login personal (no se usa con API key)',
                        'operationId' => 'observatoryLogin',
                        'security' => [],
                        'requestBody' => $this->jsonBody([
                            'email' => ['type' => 'string', 'format' => 'email', 'example' => 'admin@palmasdelingenio.test'],
                            'password' => ['type' => 'string', 'format' => 'password'],
                            'device_name' => ['type' => 'string', 'example' => 'secretaria-gis'],
                        ], ['email', 'password']),
                        'responses' => [
                            '200' => $this->jsonResponse('Token emitido', [
                                'token' => ['type' => 'string'],
                                'user' => ['type' => 'object'],
                            ]),
                            '422' => $this->error(422, 'Credenciales inválidas'),
                        ],
                    ],
                ],
                '/api/auth/me' => [
                    'get' => [
                        'tags' => ['Sesión'],
                        'summary' => 'Techo de la API key',
                        'operationId' => 'observatoryMe',
                        'responses' => [
                            '200' => $this->jsonResponse('Usuario de la key y habilidades del token', [
                                'api_abilities' => [
                                    'type' => 'array',
                                    'items' => ['type' => 'string'],
                                    'description' => 'Habilidades Sanctum de esta key. `*` significa todas.',
                                ],
                            ]),
                            '401' => $this->error(401, 'Key inválida, revocada o vencida'),
                        ],
                    ],
                ],
                '/api/observatory/events' => [
                    'get' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Listar eventos',
                        'description' => '20 eventos por página. El corte completo se recorre con `page` hasta `meta.last_page`. `updated_since` filtra por `updated_at`.',
                        'operationId' => 'listObservatoryEvents',
                        'parameters' => [
                            $this->query('status', 'nuevo | en_atencion | cerrado'),
                            $this->query('from', 'Fecha inicial (Y-m-d)'),
                            $this->query('to', 'Fecha final (Y-m-d)'),
                            $this->query('installation_id', 'Filtrar por colegio', 'integer'),
                            $this->query('q', 'Buscar instalación, DANE o título'),
                            $this->query('client_id', 'Solo empresa: acotar a un cliente', 'integer'),
                            $this->query('updated_since', 'ISO 8601. Solo eventos con updated_at mayor o igual'),
                            $this->query('page', 'Página', 'integer'),
                        ],
                        'responses' => [
                            '200' => $this->jsonResponse('Listado paginado', [
                                'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Event']],
                                'meta' => ['$ref' => '#/components/schemas/PageMeta'],
                            ]),
                            '401' => $this->error(401, 'Key inválida, revocada o vencida'),
                            '403' => $this->error(403, 'Sin permiso o fuera de alcance'),
                        ],
                    ],
                    'post' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Abrir folio',
                        'operationId' => 'createObservatoryEvent',
                        'description' => 'Requiere «Eventos: abrir y actualizar». No abre un folio vacío: crea el primer reporte y, si el mismo colegio y riesgo siguen abiertos dentro de la hora, lo une. La empresa que solo consulta recibe 403.',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => ['schema' => ['$ref' => '#/components/schemas/NewReport']],
                                'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/NewReportFiles']],
                            ],
                        ],
                        'responses' => [
                            '201' => $this->jsonResponse('Folio creado o unido', [
                                'folio' => ['type' => 'string'],
                                'merged' => ['type' => 'boolean'],
                                'report' => ['$ref' => '#/components/schemas/CreatedReport'],
                            ]),
                            '401' => $this->error(401, 'Key inválida, revocada o vencida'),
                            '403' => $this->error(403, 'Sin permiso o colegio fuera de alcance'),
                            '422' => $this->error(422, 'Validación'),
                        ],
                    ],
                ],
                '/api/observatory/events/export' => [
                    'get' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Exportar eventos',
                        'operationId' => 'exportObservatoryEvents',
                        'description' => 'Mismos filtros del listado. `format=json` o `format=csv`. Máximo 2000 filas. Si hay más, `meta.truncated` o el encabezado `X-Export-Truncated` queda en 1.',
                        'parameters' => [
                            $this->query('format', 'json | csv'),
                            $this->query('status', 'nuevo | en_atencion | cerrado'),
                            $this->query('from', 'Fecha inicial (Y-m-d)'),
                            $this->query('to', 'Fecha final (Y-m-d)'),
                            $this->query('installation_id', 'Filtrar por colegio', 'integer'),
                            $this->query('q', 'Buscar instalación, DANE o título'),
                            $this->query('client_id', 'Solo empresa: acotar a un cliente', 'integer'),
                            $this->query('updated_since', 'ISO 8601. Solo eventos con updated_at mayor o igual'),
                        ],
                        'responses' => [
                            '200' => ['description' => 'Archivo JSON o CSV'],
                            '401' => $this->error(401, 'Key inválida, revocada o vencida'),
                            '403' => $this->error(403, 'Sin permiso'),
                        ],
                    ],
                ],
                '/api/observatory/events/{id}' => [
                    'get' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Ver folio',
                        'operationId' => 'showObservatoryEvent',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => [
                            '200' => $this->jsonResponse('Evento con reportes', [
                                'event' => ['$ref' => '#/components/schemas/EventDetail'],
                            ]),
                            '404' => $this->error(404, 'No encontrado'),
                        ],
                    ],
                    'patch' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Estado o responsable',
                        'operationId' => 'updateObservatoryEvent',
                        'description' => 'Requiere «Eventos: abrir y actualizar». El estado solo avanza de nuevo a en atención y de en atención a cerrado. `nota` es obligatoria (mínimo 10). Una nota sin cambio de estado solo se guarda si el folio ya está en atención. Un cerrado no se reabre. `assigned_to_user_id` es un id de usuario de Zentra que cubra el colegio, no un id del sistema integrado. Cada cambio queda en la bitácora.',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'requestBody' => $this->jsonBody([
                            'status' => ['type' => 'string', 'enum' => ['en_atencion', 'cerrado'], 'nullable' => true],
                            'assigned_to_user_id' => ['type' => 'integer', 'nullable' => true],
                            'nota' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 2000],
                        ], ['nota']),
                        'responses' => [
                            '200' => $this->jsonResponse('Folio actualizado', [
                                'event' => ['$ref' => '#/components/schemas/Event'],
                            ]),
                            '403' => $this->error(403, 'Sin permiso o fuera de alcance'),
                            '422' => $this->error(422, 'Transición o responsable inválido'),
                        ],
                    ],
                ],
                '/api/observatory/risks' => [
                    'get' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Riesgo por instalación',
                        'operationId' => 'observatoryRisks',
                        'description' => 'Requiere «Riesgos y alertas». No cambia umbrales. Devuelve banda, R final y alertas sin acuse.',
                        'parameters' => [
                            $this->query('client_id', 'Solo empresa: acotar a un cliente', 'integer'),
                        ],
                        'responses' => [
                            '200' => $this->jsonResponse('Instalaciones del alcance', [
                                'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/InstallationRisk']],
                            ]),
                            '403' => $this->error(403, 'Sin permiso'),
                        ],
                    ],
                ],
                '/api/observatory/board' => [
                    'get' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Tablero y riesgos',
                        'operationId' => 'observatoryBoard',
                        'parameters' => [
                            $this->query('from', 'Fecha inicial (Y-m-d)'),
                            $this->query('to', 'Fecha final (Y-m-d)'),
                            $this->query('client_id', 'Solo empresa: acotar a un cliente', 'integer'),
                        ],
                        'responses' => [
                            '200' => $this->jsonResponse('KPIs, tendencia, tipos, canales y ranking', [
                                'board' => ['$ref' => '#/components/schemas/Board'],
                            ]),
                        ],
                    ],
                ],
                '/api/observatory/sites' => [
                    'get' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Colegios del alcance',
                        'operationId' => 'observatorySites',
                        'parameters' => [
                            $this->query('q', 'Nombre o DANE'),
                            $this->query('client_id', 'Solo empresa: acotar a un cliente', 'integer'),
                        ],
                        'responses' => [
                            '200' => $this->jsonResponse('Colegios activos', [
                                'sites' => [
                                    'type' => 'array',
                                    'items' => ['$ref' => '#/components/schemas/Site'],
                                ],
                                'kinds' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                            ]),
                        ],
                    ],
                ],
                '/api/observatory/reports' => [
                    'post' => [
                        'tags' => ['Observatorio'],
                        'summary' => 'Crear reporte',
                        'operationId' => 'createObservatoryReport',
                        'description' => 'Requiere el permiso «Crear reportes» en la API key. El canal queda en API. Quién reporta queda aparte: Sistema externo, o rector o apoyo si escribe el administrador de la sede. Un segundo reporte del mismo riesgo y la misma sede, dentro de la hora, se une al folio abierto. Las pruebas en esta página crean reportes reales.',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/NewReport'],
                                ],
                                'multipart/form-data' => [
                                    'schema' => [
                                        'allOf' => [
                                            ['$ref' => '#/components/schemas/NewReport'],
                                            ['type' => 'object', 'properties' => [
                                                'photos' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary']],
                                                'video' => ['type' => 'string', 'format' => 'binary'],
                                            ]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => [
                            '201' => $this->jsonResponse('Reporte creado o unido a un folio abierto', [
                                'report' => ['$ref' => '#/components/schemas/CreatedReport'],
                            ]),
                            '401' => $this->error(401, 'Key inválida, revocada o vencida'),
                            '403' => $this->error(403, 'Sin permiso «Crear reportes» o colegio fuera de alcance'),
                            '422' => $this->error(422, 'Validación'),
                        ],
                    ],
                ],
            ],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'API key',
                        'description' => 'Pega la API key entregada por soporte (sin «Bearer»).',
                    ],
                ],
                'schemas' => [
                    'Event' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'example' => 12],
                            'folio' => ['type' => 'string', 'example' => 'EV-000012'],
                            'status' => ['type' => 'string', 'enum' => ['nuevo', 'en_atencion', 'cerrado']],
                            'status_label' => ['type' => 'string'],
                            'title' => ['type' => 'string'],
                            'opened_at' => ['type' => 'string', 'format' => 'date-time'],
                            'closed_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                            'assigned_to' => ['type' => 'object', 'nullable' => true],
                            'reports_count' => ['type' => 'integer'],
                            'contains_minor_media' => ['type' => 'boolean', 'description' => 'Algún reporte del folio tiene fotos o video de un menor. El listado ya lo trae.'],
                            'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                            'installation' => ['$ref' => '#/components/schemas/Site'],
                            'client' => ['$ref' => '#/components/schemas/Client'],
                        ],
                    ],
                    'EventDetail' => [
                        'allOf' => [
                            ['$ref' => '#/components/schemas/Event'],
                            ['type' => 'object', 'properties' => [
                                'reports' => [
                                    'type' => 'array',
                                    'items' => ['$ref' => '#/components/schemas/Report'],
                                ],
                            ]],
                        ],
                    ],
                    'Report' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'kind' => ['type' => 'string'],
                            'kind_label' => ['type' => 'string'],
                            'score' => ['type' => 'number', 'description' => 'Cruce 5×5, de 1 a 25: impacto × urgencia'],
                            'band' => ['type' => 'string', 'enum' => ['INFERIOR', 'BAJO', 'MEDIO', 'ALTO', 'CRITICO'], 'description' => 'Semáforo del motor. INFERIOR solo si el puntaje queda bajo UMBRAL_BAJO.'],
                            'color' => ['type' => 'string'],
                            'source' => ['type' => 'string', 'enum' => ['link', 'whatsapp', 'campo', 'api', 'panel'], 'description' => 'Canal: link público, WhatsApp, app de patrulla, API o panel'],
                            'source_label' => ['type' => 'string'],
                            'reporter_role' => ['type' => 'string', 'description' => 'Quién originó el reporte. Varía en cada uno.'],
                            'reporter_role_label' => ['type' => 'string'],
                            'body' => ['type' => 'string'],
                            'is_anonymous' => ['type' => 'boolean'],
                            'is_adult' => ['type' => 'boolean', 'nullable' => true],
                            'contains_minor_media' => ['type' => 'boolean', 'description' => 'Hay fotos o video de un menor. Las URL no se entregan.'],
                            'reporter_name' => ['type' => 'string', 'nullable' => true],
                            'reporter_phone' => ['type' => 'string', 'nullable' => true],
                            'photo_url' => ['type' => 'string', 'nullable' => true],
                            'video_url' => ['type' => 'string', 'nullable' => true],
                            'latitude' => ['type' => 'number', 'nullable' => true],
                            'longitude' => ['type' => 'number', 'nullable' => true],
                            'created_at' => ['type' => 'string', 'format' => 'date-time'],
                        ],
                    ],
                    'NewReport' => [
                        'type' => 'object',
                        'required' => ['installation_id', 'kind', 'body'],
                        'properties' => [
                            'installation_id' => ['type' => 'integer'],
                            'kind' => ['type' => 'string', 'description' => 'Slug del catálogo de riesgo endógeno'],
                            'body' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 2000],
                            'is_anonymous' => ['type' => 'boolean', 'default' => false],
                            'reporter_role' => ['type' => 'string', 'description' => 'alumno y vecino exigen is_adult. Un menor no puede ir anónimo y exige minor_treatment_accepted.'],
                            'is_adult' => ['type' => 'boolean', 'nullable' => true],
                            'minor_treatment_accepted' => ['type' => 'boolean'],
                            'reporter_name' => ['type' => 'string'],
                            'reporter_phone' => ['type' => 'string'],
                            'latitude' => ['type' => 'number'],
                            'longitude' => ['type' => 'number'],
                        ],
                    ],
                    'NewReportFiles' => [
                        'allOf' => [
                            ['$ref' => '#/components/schemas/NewReport'],
                            ['type' => 'object', 'properties' => [
                                'photos' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string', 'format' => 'binary']],
                                'video' => ['type' => 'string', 'format' => 'binary', 'description' => 'Hasta 20 MB y 30 segundos'],
                            ]],
                        ],
                    ],
                    'InstallationRisk' => [
                        'type' => 'object',
                        'properties' => [
                            'installation_id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'band' => ['type' => 'string'],
                            'r_final' => ['type' => 'number'],
                            'alerts' => ['type' => 'array', 'items' => ['type' => 'object']],
                        ],
                    ],
                    'CreatedReport' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'Número de reporte. Se muestra como RP- más este id, rellenado a 6 dígitos.'],
                            'event_id' => ['type' => 'integer'],
                            'folio' => ['type' => 'string', 'description' => 'Folio del evento, por ejemplo EV-000012.'],
                            'merged' => ['type' => 'boolean'],
                        ],
                    ],
                    'Site' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'dane_code' => ['type' => 'string', 'nullable' => true],
                            'city' => ['type' => 'string', 'nullable' => true],
                            'latitude' => ['type' => 'number', 'nullable' => true],
                            'longitude' => ['type' => 'number', 'nullable' => true],
                        ],
                    ],
                    'Client' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'slug' => ['type' => 'string'],
                        ],
                    ],
                    'Board' => [
                        'type' => 'object',
                        'properties' => [
                            'total' => ['type' => 'integer'],
                            'nuevo' => ['type' => 'integer'],
                            'en_atencion' => ['type' => 'integer'],
                            'cerrado' => ['type' => 'integer'],
                            'closed_rate' => ['type' => 'integer', 'description' => 'Porcentaje de eventos cerrados (0 si no hay)'],
                            'load_rate' => ['type' => 'integer', 'description' => 'Gestión: (cerrados + en trámite × 0,5) / total × 100'],
                            'trend' => ['$ref' => '#/components/schemas/Series'],
                            'kinds' => ['$ref' => '#/components/schemas/Series'],
                            'sources' => ['$ref' => '#/components/schemas/Series'],
                        ],
                    ],
                    'Series' => [
                        'type' => 'object',
                        'properties' => [
                            'labels' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'values' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        ],
                    ],
                    'PageMeta' => [
                        'type' => 'object',
                        'properties' => [
                            'current_page' => ['type' => 'integer'],
                            'last_page' => ['type' => 'integer'],
                            'per_page' => ['type' => 'integer'],
                            'total' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            'security' => [
                ['bearerAuth' => []],
            ],
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private function jsonBody(array $properties, array $required = []): array
    {
        return [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'required' => $required,
                        'properties' => $properties,
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function jsonResponse(string $description, array $properties): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => $properties,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function query(string $name, string $description, string $type = 'string'): array
    {
        return [
            'name' => $name,
            'in' => 'query',
            'required' => false,
            'description' => $description,
            'schema' => ['type' => $type],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(int $status, string $description): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'message' => ['type' => 'string'],
                            'errors' => ['type' => 'object'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
