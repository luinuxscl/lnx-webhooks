# lnx-webhooks

Webhooks firmados con [Standard Webhooks](https://www.standardwebhooks.com/) para aplicaciones del kit [lnx](https://github.com/luinuxscl/lnx). Permite emitir eventos de dominio hacia receptores externos y recibir webhooks entrantes verificados, con catálogo de eventos y manejadores declarados por cada módulo.

Una aplicación emite hechos sin saber quién escucha; cada receptor se suscribe desde la interfaz de administración o recibe eventos entrantes en una ruta dedicada, desacoplando emisor y receptor.

Licencia MIT.

---

## Instalación

1. Añade el repositorio VCS al `composer.json` de la aplicación anfitriona e instala el paquete:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/luinuxscl/lnx-webhooks.git"
    }
  ]
}
```

```bash
composer require luinuxscl/lnx-webhooks
```

2. Ejecuta las migraciones y sincroniza permisos (el permiso único `lnx-webhooks.manage` se concede al rol `admin`):

```bash
php artisan migrate
php artisan permissions:sync
```

3. Activa el envío en `.env` y mantén un worker de colas en marcha (`DeliverWebhook` y `ProcessWebhookReceipt` se ejecutan en cola):

```env
WEBHOOKS_ENABLED=true
WEBHOOKS_ALLOW_PRIVATE=false
WEBHOOKS_RETENTION_DAYS=30
```

| Variable | Por defecto | Descripción |
|---|---|---|
| `WEBHOOKS_ENABLED` | `false` | Habilita el envío de entregas de salida (`Webhooks::dispatch`). |
| `WEBHOOKS_ALLOW_PRIVATE` | `false` | Permite destinos con IPs privadas/locales (omite la guarda SSRF). |
| `WEBHOOKS_RETENTION_DAYS` | `30` | Días de retención para entregas y recepciones antes de podarlas. |

4. El paquete programa a diario el comando de poda `webhooks:prune` para eliminar registros de `webhook_deliveries` y `webhook_receipts` anteriores a `WEBHOOKS_RETENTION_DAYS`:

```bash
php artisan webhooks:prune
```

Las pantallas de administración quedan disponibles en `/webhooks` (salida) y `/webhooks/sources` (entrada) bajo el permiso `lnx-webhooks.manage`.

---

## Para módulos

### Declarar eventos

Registra los tipos de evento de tu módulo en el `boot()` de su `ServiceProvider` usando `WebhookEventRegistry::register`. Cada tipo debe seguir el formato `modulo.evento` (`^[a-z0-9_]+(\.[a-z0-9_]+)+$`) y pertenecer a un único paquete:

```php
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;

public function boot(WebhookEventRegistry $events): void
{
    $events->register('crm', [
        'contact.created' => [
            'label' => 'Contacto creado',
            'description' => 'Se emite al registrar un contacto nuevo.',
        ],
    ]);
}
```

El paquete registra `webhook.ping` bajo la clave `lnx-webhooks` para pruebas de conexión y lo excluye de `WebhookEventRegistry::subscribable()`.

### Emitir eventos

Usa `Webhooks::dispatch()` con el tipo registrado, el arreglo `data` serializado y, opcionalmente, un `WebhookActor` (`WebhookActor::user()` o `WebhookActor::client()`), `$changes` y `$occurredAt`:

```php
use Luinuxscl\LnxWebhooks\Support\WebhookActor;
use Luinuxscl\LnxWebhooks\Webhooks;

app(Webhooks::class)->dispatch(
    type: 'contact.created',
    data: ['id' => 42, 'name' => 'Ana Pérez'],
    actor: WebhookActor::user($user->id, $user->name),
);
```

Las entregas se crean en `webhook_deliveries` y el job `DeliverWebhook` se despacha con `DB::afterCommit()`, por lo que no sale nada si la transacción se revierte.

### Modo simulado

Para entornos demo o de pruebas sin tráfico HTTP real, registra un callback con `Webhooks::simulateWhen()`. Cuando devuelve `true`, `DeliverWebhook` marca la entrega como `succeeded` sin hacer peticiones externas:

```php
app(Webhooks::class)->simulateWhen(fn (): bool => config('app.demo', false));
```

### Recibir eventos

Implementa la interfaz `WebhookHandler` y registra la clase en `WebhookHandlerRegistry::on()` desde el `boot()` de tu módulo. El manejador recibe un `ReceivedWebhook` de solo lectura:

```php
use Luinuxscl\LnxWebhooks\Handlers\ReceivedWebhook;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandler;

final class SyncContactHandler implements WebhookHandler
{
    public function handle(ReceivedWebhook $webhook): void
    {
        // $webhook->source (slug de la fuente)
        // $webhook->messageId, $webhook->type, $webhook->timestamp
        // $webhook->actor, $webhook->data, $webhook->changes
    }
}
```

```php
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandlerRegistry;

public function boot(WebhookHandlerRegistry $handlers): void
{
    $handlers->on('crm', 'contact.created', SyncContactHandler::class);
}
```

---

## Formato del cuerpo y cabeceras

Cada entrega envía un `POST` con `Content-Type: application/json` y las tres cabeceras de Standard Webhooks v1:

```http
POST /tu-ruta HTTP/1.1
Content-Type: application/json
webhook-id: 9b6f0c1e-4d1a-4a8e-9a63-2a4f5c0f7d21
webhook-timestamp: 1765368000
webhook-signature: v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=
```

```json
{
  "type": "contact.created",
  "timestamp": "2026-12-10T12:00:00+00:00",
  "version": 1,
  "actor": {
    "type": "user",
    "id": 7,
    "name": "Luis"
  },
  "data": {
    "id": 42,
    "name": "Ana Pérez"
  },
  "changes": null
}
```

- `webhook-id` coincide con el UUID de la entrega (`WebhookDelivery::$uuid`). Úsalo para deduplicar reintentos.
- `actor` es `null` cuando el evento lo dispara el sistema, o `{"type": "user"|"client", "id": ..., "name": "..."}`.
- `changes` es `null` o un objeto con los cambios declarados por el emisor.

---

## Verificar la firma en el receptor

Reglas de verificación según Standard Webhooks v1:

1. El contenido firmado es `"{webhook-id}.{webhook-timestamp}.{cuerpo}"` usando el **cuerpo crudo** tal como llegó, sin re-serializar el JSON.
2. La clave HMAC-SHA256 es el resultado de decodificar en Base64 lo que sigue al prefijo `whsec_` del secreto.
3. Cada firma en `webhook-signature` tiene la forma `v1,<base64>`. La cabecera puede traer **varias firmas separadas por espacios** (rotación); basta con que una coincida.
4. Compara los digests en **tiempo constante** (`hash_equals` / `crypto.timingSafeEqual`).
5. Rechaza la petición si `webhook-timestamp` difiere en más de **300 segundos** (hacia atrás o hacia adelante) respecto al reloj del receptor.

### curl (enviar una petición firmada de prueba)

```bash
SECRET='whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'
ID='msg_p5jXN8AQM9LWM0D4loKWxJek'
TS=$(date +%s)
BODY='{"type":"webhook.ping","timestamp":"2026-12-10T12:00:00Z","version":1,"actor":null,"data":{"message":"ping"},"changes":null}'

KEY_HEX=$(printf '%s' "${SECRET#whsec_}" | base64 -d | od -An -tx1 | tr -d ' \n')
SIG=$(printf '%s.%s.%s' "$ID" "$TS" "$BODY" \
  | openssl dgst -sha256 -mac HMAC -macopt "hexkey:$KEY_HEX" -binary \
  | base64)

curl -X POST https://tu-app.test/webhooks/in/mi-fuente \
  -H 'Content-Type: application/json' \
  -H "webhook-id: $ID" \
  -H "webhook-timestamp: $TS" \
  -H "webhook-signature: v1,$SIG" \
  --data-binary "$BODY"
```

### PHP (sin dependencias)

```php
function verifyStandardWebhook(
    string $rawBody,
    ?string $id,
    ?string $timestamp,
    ?string $signatureHeader,
    string $secret,
    int $tolerance = 300,
): bool {
    if (! $id || ! $timestamp || ! $signatureHeader || ! preg_match('/^-?\d+$/', $timestamp)) {
        return false;
    }

    if (abs(time() - (int) $timestamp) > $tolerance) {
        return false;
    }

    if (! str_starts_with($secret, 'whsec_')) {
        return false;
    }

    $key = base64_decode(substr($secret, 6), true);
    if ($key === false || $key === '') {
        return false;
    }

    $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$rawBody}", $key, true));

    foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $part) {
        if (str_starts_with($part, 'v1,') && hash_equals($expected, substr($part, 3))) {
            return true;
        }
    }

    return false;
}

// $rawBody = file_get_contents('php://input'); // o $request->getContent() en Laravel
```

### Node.js

```js
import crypto from 'node:crypto';

export function verifyStandardWebhook(rawBody, headers, secret, tolerance = 300) {
  const id = headers['webhook-id'];
  const timestamp = headers['webhook-timestamp'];
  const signatureHeader = headers['webhook-signature'];

  if (!id || !timestamp || !signatureHeader || !/^-?\d+$/.test(timestamp)) {
    return false;
  }

  if (Math.abs(Math.floor(Date.now() / 1000) - Number(timestamp)) > tolerance) {
    return false;
  }

  if (!secret.startsWith('whsec_')) {
    return false;
  }

  const key = Buffer.from(secret.slice(6), 'base64');
  if (key.length === 0) {
    return false;
  }

  const expected = crypto
    .createHmac('sha256', key)
    .update(`${id}.${timestamp}.${rawBody}`)
    .digest();

  for (const part of signatureHeader.trim().split(/\s+/)) {
    if (!part.startsWith('v1,')) continue;
    const candidate = Buffer.from(part.slice(3), 'base64');
    if (candidate.length === expected.length && crypto.timingSafeEqual(expected, candidate)) {
      return true;
    }
  }

  return false;
}
// En Express usa express.raw({ type: 'application/json' }) para conservar el cuerpo crudo.
```

---

## Recepción

El paquete expone la ruta pública (sin middleware `web`, sin sesión y sin CSRF, con `throttle:60,1`):

```
POST /webhooks/in/{slug}
```

Códigos de respuesta de `ReceiveWebhookController`:

| Código | Motivo |
|---|---|
| `404` | No existe una fuente con ese `slug` o la fuente está desactivada. |
| `401` | Faltan cabeceras (`webhook-id`, `webhook-timestamp`, `webhook-signature`), el timestamp excede los 300 s, el secreto es inválido o ninguna firma coincide. |
| `400` | El cuerpo no es JSON válido o no incluye una clave `type` no vacía. |
| `422` | El evento `type` no está en la lista de eventos aceptados por la fuente. |
| `200` | Recepción aceptada y encolada (`ProcessWebhookReceipt`). |

Los reintentos o envíos duplicados con el mismo `webhook-id` para la misma fuente se detectan mediante el índice único `[source_id, message_id]` de `webhook_receipts` y responden `200` sin volver a encolar ni reprocesar el manejador.

---

## Conectar dos aplicaciones

1. **En la aplicación emisora** (`/webhooks`, pestaña **Salida**): crea un endpoint con la URL de destino y los eventos que quieres enviar. Abre su ficha y copia el secreto (`whsec_…`).
2. **En la aplicación receptora** (`/webhooks/sources`, pestaña **Entrada**): crea una fuente con un `slug`, pega el secreto copiado del emisor y lista los tipos de evento aceptados.
3. **Copia la URL de recepción** que muestra la fuente (`/webhooks/in/{slug}`) y pégala como URL del endpoint en la aplicación emisora.
4. Usa **Enviar prueba** en la emisora para confirmar la entrega (`webhook.ping`); recuerda incluir `webhook.ping` en los eventos aceptados de la fuente si quieres probarlo contra ella.

---

## Entrega y seguridad

- **Reintentos y timeout:** `DeliverWebhook` intenta hasta **3 veces** con espera de **30 s** y **120 s** entre reintentos, y un timeout HTTP de **10 s** (`lnx-webhooks.timeout`). `ProcessWebhookReceipt` también usa 3 intentos con backoff `[30, 120]`.
- **Desactivación automática:** una respuesta `410 Gone` desactiva el endpoint de inmediato. Alcanzar **20 fallos consecutivos** (`lnx-webhooks.max_consecutive_failures`) también desactiva el endpoint.
- **Protección SSRF (`WebhookUrlGuard`):** solo se permiten URLs `https://` (`http://` únicamente cuando `APP_ENV=local`). Se rechazan IPs privadas, loopback, link-local, CGNAT y multicast (A y AAAA) salvo que `WEBHOOKS_ALLOW_PRIVATE=true`. La validación se ejecuta al guardar y antes de cada envío, fijando la conexión a las IPs resueltas (`CURLOPT_RESOLVE`) para evitar DNS rebinding.
- **Secretos cifrados:** `WebhookEndpoint` y `WebhookSource` almacenan el campo `secret` con cast `encrypted` de Laravel y nunca se registran en logs.

---

## Desarrollo

El paquete se prueba montado sobre un checkout del kit `lnx`:

```bash
composer test
```

`bin/test-host.sh` prepara el host en `~/.cache/lnx-webhooks-host` (sobrescribible con `WEBHOOKS_HOST_DIR`) usando la referencia `LNX_REF` (`v2.1.1` por defecto) y ejecuta Pint, Larastan (nivel 7) y Pest.
