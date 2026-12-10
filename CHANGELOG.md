# Changelog

Todos los cambios relevantes de este proyecto se documentan aquí.

## 0.1.0 — 2026-12-10

- Esqueleto del paquete `luinuxscl/lnx-webhooks` y host de pruebas con el kit `lnx`.
- Catálogo de eventos declarado por módulos (`WebhookEventRegistry` y `webhook.ping`).
- Firma y verificación según Standard Webhooks v1 (`StandardWebhookSigner`).
- Modelos `WebhookEndpoint` y `WebhookDelivery`, emisión con `Webhooks::dispatch`, `ping` y `simulateWhen`.
- Entrega en cola con reintentos (`DeliverWebhook`), guarda SSRF (`WebhookUrlGuard`) y poda diaria (`webhooks:prune`).
- Recepción verificada y deduplicada en `POST /webhooks/in/{slug}` con manejadores por módulo (`WebhookHandlerRegistry`, `WebhookHandler`, `ReceivedWebhook`, `ProcessWebhookReceipt`).
- Pantallas Livewire de administración para salida (`/webhooks`) y entrada (`/webhooks/sources`) protegidas por `lnx-webhooks.manage`.
