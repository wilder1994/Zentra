{{-- Secciones extra del «Manual de Integración» (Swagger y respuestas). --}}
<h2>8. La documentación (Swagger)</h2>
<p><strong>Swagger</strong> es una página que lista todos los endpoints del Observatorio: qué datos pide cada uno, qué responde y qué errores puede dar. Sirve para conocer la API y probarla con una key real <strong>sin escribir código</strong>.</p>
<ul>
    <li>Página: <code>{{ $docsUrl }}</code> (la abre quien gestiona los ajustes de la empresa, o soporte de Zentra).</li>
    <li>Contrato para el técnico: <code>{{ $specUrl }}</code>. Se importa en Postman, Insomnia o cualquier Swagger y muestra lo mismo.</li>
</ul>

<h2>9. Autorizar con la key</h2>
<ol>
    <li>Abre la documentación y pulsa el botón verde <strong>Autorizar</strong>.</li>
    <li>Pega la key <strong>sin</strong> la palabra «Bearer» y pulsa <strong>Autorizar</strong>. Debe decir «Autorizado».</li>
    <li>Cierra la ventana. Los candados de los endpoints quedan cerrados: ya van con la key.</li>
    <li>Al terminar, vuelve a <strong>Autorizar → Quitar key</strong> para que el navegador no guarde la key.</li>
</ol>

<h2>10. Probar los endpoints uno por uno</h2>
<ol>
    <li>Abre un endpoint, por ejemplo <code>GET /api/observatory/events</code> (Listar eventos).</li>
    <li>Llena los filtros que necesites (todos son opcionales): estado, fechas, colegio, búsqueda, <code>updated_since</code> y página.</li>
    <li>Pulsa <strong>Ejecutar</strong>.</li>
    <li>Swagger muestra el comando <code>curl</code> enviado (la key aparece como <code>TU_API_KEY</code>), la dirección consultada y la respuesta del servidor.</li>
</ol>
<table>
    <tr><th>Endpoint</th><th>Para qué</th><th>Permiso de la key</th></tr>
    <tr><td><code>GET /api/auth/me</code></td><td>Usuario de la key y <code>api_abilities</code> (techo)</td><td>La key misma</td></tr>
    <tr><td><code>GET /api/observatory/events</code></td><td>Listar eventos. Acepta <code>updated_since</code>. Cada fila trae <code>contains_minor_media</code> y <code>updated_at</code>. No hay webhook</td><td>Eventos: listar, ver y exportar</td></tr>
    <tr><td><code>GET /api/observatory/events/{id}</code></td><td>Ver un folio con sus reportes</td><td>Eventos: listar, ver y exportar</td></tr>
    <tr><td><code>GET /api/observatory/events/export?format=json|csv</code></td><td>Exportar los mismos filtros del listado. Tope 2000 filas</td><td>Eventos: listar, ver y exportar</td></tr>
    <tr><td><code>POST /api/observatory/events</code></td><td>Abrir un folio con el primer reporte. Si el mismo colegio y riesgo siguen abiertos dentro de 1 hora, se une (<code>merged</code>). El 201 trae el número de reporte (<code>report.id</code>) y el folio</td><td>Eventos: abrir y actualizar</td></tr>
    <tr><td><code>PATCH /api/observatory/events/{id}</code></td><td>Cambiar estado (nuevo → en atención → cerrado) y/o responsable de Zentra. La nota tiene al menos 10 caracteres. Una nota sola solo vale si el folio ya está en atención. Un cerrado no se reabre</td><td>Eventos: abrir y actualizar</td></tr>
    <tr><td><code>GET /api/observatory/risks</code></td><td>Banda, R final y alertas sin acuse. No cambia umbrales</td><td>Riesgos y alertas</td></tr>
    <tr><td><code>GET /api/observatory/board</code></td><td>Cifras del tablero</td><td>Tablero (cifras)</td></tr>
    <tr><td><code>GET /api/observatory/sites</code></td><td>Colegios e instalaciones del alcance</td><td>Colegios e instalaciones</td></tr>
    <tr><td><code>POST /api/observatory/reports</code></td><td>Crear un reporte</td><td>Crear reportes</td></tr>
</table>
<p class="note">Alumno y vecino deben indicar si son mayores de edad. Un menor no puede ir anónimo ni enviarse sin autorización de tratamiento. En la lectura, si <code>is_adult</code> es falso, no vienen nombre, teléfono, fotos, video ni GPS; si había archivo, <code>contains_minor_media</code> es verdadero. Fotos: máximo 2 de 10 MB. Video: 20 MB y 30 segundos.</p>
<p class="note">Las pruebas son reales: abrir un folio o crear un reporte escribe en el Observatorio. Para explorar usa una key de solo lectura.</p>

<h2>11. Las respuestas son datos (JSON), no una página</h2>
<p>La API no devuelve pantallas ni páginas web: devuelve <strong>datos en formato JSON</strong> para que el otro sistema los guarde o los muestre a su manera. Ejemplo de un evento:</p>
<pre>{
  "data": [
    {
      "folio": "EV-000024",
      "status": "en_atencion",
      "status_label": "En atención",
      "title": "Hurto",
      "opened_at": "2026-10-06T10:10:22-05:00",
      "reports_count": 2,
      "contains_minor_media": false,
      "updated_at": "2026-10-06T11:00:00-05:00",
      "installation": { "name": "IE Santa Librada", "dane_code": "176001000201" },
      "client": { "name": "Palmas del Ingenio" }
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "total": 1 }
}</pre>

<h2>12. Respuestas posibles</h2>
<table>
    <tr><th>Código</th><th>Qué significa</th><th>Qué hacer</th></tr>
    <tr><td><code>200</code></td><td>Todo bien: llegaron los datos.</td><td>Nada.</td></tr>
    <tr><td><code>201</code></td><td>Se creó el reporte (o se unió a un folio abierto del mismo colegio y tipo).</td><td>Guardar <code>report.id</code> (número de reporte) y <code>folio</code>.</td></tr>
    <tr><td><code>401</code></td><td>La key es inválida, fue revocada o regenerada, o venció.</td><td>Pedir una key nueva a soporte.</td></tr>
    <tr><td><code>403</code></td><td>La key no tiene ese permiso (<code>code: api_key_ability</code>), el usuario es el administrador de la empresa (solo consulta) o el dato está fuera de su alcance.</td><td>Revisar el permiso y el usuario de la key, o usar un colegio del alcance.</td></tr>
    <tr><td><code>422</code></td><td>Faltan datos o están mal (p. ej. texto muy corto, tipo inexistente).</td><td>Leer <code>errors</code> en la respuesta y corregir.</td></tr>
</table>
