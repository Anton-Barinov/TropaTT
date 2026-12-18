# Webhook Security

This document explains how TropaTT webhooks work and how to secure, verify, and operate them on self-hosted installations.

---

## What are webhooks?

Webhooks allow TropaTT to send real-time HTTP POST requests to external services when events happen in your workspace. For example, you can send a notification to Slack when a task status changes, or update an external CRM when a client record is created.

Webhook deliveries are queued in the database (`webhook_deliveries`) when a subscribed event is dispatched and are sent by the background worker (`runQueued()`), triggered from `web/cron.php` or the admin job runner. Delivery retries and signatures are handled server-side; the receiving endpoint only needs to verify the signature and process the JSON body.

---

## Authentication and signing model

Every webhook delivery with a configured secret includes an HMAC-SHA256 signature header that lets the receiving endpoint verify that the request comes from your TropaTT instance and has not been tampered with.

### Headers

Each webhook POST request includes:

```
Content-Type: application/json
X-Webhook-Event: task.status_changed
X-Webhook-Timestamp: 2026-12-18T10:30:00+00:00
X-Webhook-Signature: sha256=<hex>
```

- `X-Webhook-Event` — the event name (for example `task.status_changed`).
- `X-Webhook-Timestamp` — the ISO 8601 timestamp from the payload's `sent_at` field.
- `X-Webhook-Signature` — `sha256=` followed by the lowercase hexadecimal HMAC. It is omitted when the subscription has no secret configured.

### HMAC-SHA256 signing

The signature is computed as:

```
HMAC-SHA256(webhook_secret, sent_at + '.' + raw_json_body)
```

Where:
- `webhook_secret` — a secret key you generate and configure in the webhook subscription (stored encrypted with AES-256-GCM in the database)
- `sent_at` — the `sent_at` value in the JSON body, identical to `X-Webhook-Timestamp`
- `raw_json_body` — the exact raw JSON body of the webhook request, encoded with `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`

The hexadecimal digest is sent as `X-Webhook-Signature: sha256=<hex>`. Verify against the exact raw request bytes, not a re-serialized object.

### How to verify the signature on the receiving side

```php
<?php
// Example: PHP webhook receiver
$secret = getenv('RECEIVER_WEBHOOK_SECRET');
if (!is_string($secret) || $secret === '') {
    http_response_code(503);
    exit;
}

$body = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '';
$signatureHeader = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';

if ($body === false || !str_starts_with($signatureHeader, 'sha256=')) {
    http_response_code(403);
    echo 'Missing signature';
    exit;
}
$signature = substr($signatureHeader, 7);

// Compute expected signature
$expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

// Constant-time comparison
if (!hash_equals($expected, $signature)) {
    http_response_code(403);
    echo 'Invalid signature';
    exit;
}

$payload = json_decode($body, true);
$sent = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $timestamp);
if (!$sent || $sent->format(DateTimeInterface::ATOM) !== $timestamp
    || abs(time() - $sent->getTimestamp()) > 300
    || ($payload['sent_at'] ?? null) !== $timestamp
    || !is_string($payload['request_id'] ?? null) || $payload['request_id'] === '') {
    http_response_code(403);
    exit;
}
```

This snippet only authenticates the envelope. Before returning 2xx, atomically store the event with a unique key on the subscription and `request_id`. Acknowledge previously accepted duplicates without repeating the effect. Choose a freshness window that covers normal cron delays and retry intervals.

**Important:** Always use `hash_equals()` (or equivalent constant-time comparison) to compare signatures. Do not use `===` as it is vulnerable to timing attacks.

### Replay protection

The `sent_at` timestamp and `request_id` support receiver-side replay protection:

1. **Freshness window:** As a receiver, reject requests whose `sent_at` is outside an acceptable clock-skew window (for example 5 minutes / 300 seconds). TropaTT does not reject old deliveries on its own; enforcement belongs on the receiving service.
2. **Unique request per delivery:** Each queued delivery carries a fresh `request_id` in the payload body.
3. **Idempotency:** For critical operations, store processed `request_id` values and reject duplicates. Retries of the same queued delivery reuse the stored envelope and therefore the same `request_id`.

---

## Secret rotation

1. **Generate a strong secret:** Use a random 32+ character string:
   ```bash
   openssl rand -hex 32
   ```
2. **Configure in the admin panel:** Go to Admin → Webhooks → Edit → Secret.
3. **Rotate periodically:** Change the secret every 90 days or immediately if you suspect a compromise.
4. **Update receivers:** Any service consuming your webhooks needs the new secret.
5. **Zero-downtime rotation:** Keep both old and new secrets valid for 24 hours by accepting either signature during rotation.

Secrets are stored encrypted at rest (`secret_hash` column) using the installation's `WEBHOOK_SECRET_KEY`, which must be explicitly configured in production. Changing that key makes previously stored subscription secrets undecodable; re-enter subscription secrets after rotating the application key.

---

## Webhook payload format

Every webhook request has a consistent JSON envelope:

```json
{
    "event": "task.status_changed",
    "sent_at": "2026-12-18T10:30:00+00:00",
    "request_id": "rid_01J...",
    "data": {
        "task_id": 42,
        "task_public_id": "tsk_...",
        "old_status": "in_progress",
        "new_status": "done",
        "assignee_id": 7,
        "actor_id": 1,
        "organization_public_id": "org_..."
    }
}
```

- `event` — the event name; the same value is sent in `X-Webhook-Event`.
- `sent_at` — ISO 8601 generation time; the same value is sent in `X-Webhook-Timestamp`.
- `request_id` — unique ID for this delivery envelope.
- `data` — event-specific payload. Before queueing, keys containing `password`, `secret`, `token`, `api_key`, `authorization`, `cookie`, `backup_code`, keys ending in `_hash`, and financial fields (`cost_rate`, `bill_rate`, `cost_amount`, `bill_amount`) are removed recursively. Strings are truncated to 2000 bytes and nesting is capped at four levels. `organization_public_id` may be added to `data` by the dispatcher.

The exact fields in `data` depend on the event.

---

## Webhook event types

Subscriptions can list one or more event names, or `*` for all events. Event names follow `entity.action`:

| Event | Trigger | Common use |
|---|---|---|
| `task.created` | New task created | Sync to external project tracker |
| `task.updated` | Task fields changed | Update external dashboards |
| `task.status_changed` | Status transition | Notify Slack when task is done |
| `task.assignee_changed` | Assignee changed | Notify new assignee tools |
| `task.deleted` | Task removed | Clean up external references |
| `comment.added` | Comment added to a task | Mirror discussions |
| `project.created`, `project.updated`, `project.deleted` | Project changes | Sync project metadata |
| `client.created`, `client.updated`, `client.deleted` | Client record changes | Update external CRM |
| `counterparty.*`, `contact.*`, `company.*` | CRM record changes | Sync contacts and companies |
| `organization.*`, `user.*` | Workspace or user changes | Provisioning and offboarding |
| `cycle.*`, `intake.*`, `calendar_event.*`, `worklog.*` | Workflow records | Planning, calendar, time sync |
| `file.uploaded` | File attached to an entity | Trigger virus scan or backup |
| `chat.message_created`, `chat.message_updated`, `chat.message_deleted` | Team chat messages | Archive to external system |
| `knowledge_page.created`, `knowledge_page.updated`, `knowledge_page.published`, `knowledge_page.archived`, `knowledge_page.deleted` | Knowledge base changes | Search index sync |
| `module.installed`, `module.updated` | Marketplace lifecycle | External inventory tracking |
| `webhook.test` | Test delivery from Admin → Webhooks | Verify endpoint and signature |

The full event catalog is defined in `upload/api/system/library/module/ModuleEvents.php` (68 constants) plus module lifecycle events. Event names and payload fields are passed to webhook subscribers through `ModuleHookDispatcher`.

---

## Logging and monitoring

1. **Delivery logs** — The webhook delivery log is available in the admin panel (Admin → Webhooks → Deliveries) and through the API (`/api/v1/webhooks/deliveries`, `/api/v1/webhooks/{public_id}/deliveries`). Each record stores:
   - Event name and target URL
   - HTTP status code returned
   - Attempt count
   - `status` (`queued`, `sent`, `failed`, `error`), `dead_letter` flag and `last_error`
   - Created/updated timestamps

2. **Retry policy** — Queued deliveries are attempted up to `webhook.retry_attempts` times (default 3 total attempts). After an unsuccessful attempt the delivery is re-queued with `next_run_at = now + max(1, ceil(retry_backoff_ms / 1000)) * attempt` seconds (default `retry_backoff_ms = 200`, so 1 second, then 2 seconds). After the final attempt the row is marked dead-lettered (`dead_letter = 1`). The worker processes a bounded batch per cron run and does not implement HTTP `Retry-After`.

3. **Alerting** — Monitor webhook delivery failures in the admin panel. Repeated failures may indicate a misconfigured receiver.

---

## Shared hosting considerations

| Concern | Recommendation |
|---|---|
| **Outbound HTTP** | Most shared hosting allows outbound HTTP calls. If webhooks fail, check if your host blocks external connections. |
| **Execution time** | Queued webhook delivery runs in background jobs (`web/cron.php`). Ensure cron is configured (see [SHARED_HOSTING_GUIDE.md](SHARED_HOSTING_GUIDE.md)). |
| **IP whitelisting** | If your receiver requires an IP allowlist, note that shared hosting IPs may vary. Use signature verification instead. |
| **Payload size** | Webhook payloads are capped by event sanitization (strings max 2000 bytes, depth 4). Ensure your server's `post_max_size` is adequate. |
| **Rate limits** | TropaTT does not interpret `Retry-After`. A `429` response is treated as a failed attempt and retried on the normal schedule. |

---

## Best practices

1. **Always verify signatures** — Never process an unauthenticated webhook request. TropaTT signs every payload when a subscription secret is configured.

2. **Use HTTPS endpoints** — Allowed schemes default to `https` only; redirects are not followed and private-network endpoints are blocked in production by default. Delivery validation also pins DNS to the checked IPs when cURL is available.

3. **Respond quickly** — The sender waits up to `webhook.timeout_sec` (default 5 seconds) for a 2xx response. Process the event asynchronously if it takes longer.

4. **Make receivers idempotent** — A webhook may be delivered more than once (retries reuse the envelope, duplicate events may create new `request_id` values). Store processed `request_id` values and ignore duplicates.

5. **Limit retries** — If a receiver is down repeatedly, disable the webhook to avoid queue buildup.

6. **Audit your webhooks** — Regularly review the webhook list in the admin panel. Remove unused or test webhooks.

7. **Signature timestamp check** — Validate `X-Webhook-Timestamp` against a clock-skew window on the receiver to prevent replay attacks.

---

## Example: Verify webhook in Python

```python
import hashlib
import hmac
from datetime import datetime, timezone


def verify_webhook(body: bytes, timestamp: str, signature_header: str, secret: str, max_age: int = 300) -> bool:
    if not signature_header.startswith("sha256="):
        return False
    signature = signature_header[7:]

    # Check timestamp freshness (ISO 8601, may include an offset)
    try:
        sent_at = datetime.fromisoformat(timestamp.replace("Z", "+00:00"))
    except ValueError:
        return False
    if sent_at.tzinfo is None:
        sent_at = sent_at.replace(tzinfo=timezone.utc)
    if abs((datetime.now(timezone.utc) - sent_at).total_seconds()) > max_age:
        return False

    # Compute expected signature over timestamp + '.' + raw body
    expected = hmac.new(
        secret.encode(),
        timestamp.encode() + b"." + body,
        hashlib.sha256,
    ).hexdigest()

    return hmac.compare_digest(expected, signature)
```

## Example: Verify webhook in JavaScript (Node.js)

```javascript
const crypto = require('crypto');

function verifyWebhook(body, timestamp, signatureHeader, secret, maxAge = 300) {
    if (!signatureHeader.startsWith('sha256=')) return false;
    const signature = signatureHeader.slice('sha256='.length);

    // Check timestamp freshness
    const sentAt = Date.parse(timestamp);
    if (Number.isNaN(sentAt) || Math.abs(Date.now() - sentAt) > maxAge * 1000) return false;

    // Compute expected signature over timestamp + '.' + raw body
    const expected = crypto
        .createHmac('sha256', secret)
        .update(timestamp + '.' + body)
        .digest('hex');

    const expectedBytes = Buffer.from(expected, 'utf8');
    const signatureBytes = Buffer.from(signature, 'utf8');
    return expectedBytes.length === signatureBytes.length
        && crypto.timingSafeEqual(expectedBytes, signatureBytes);
}
```

---

## Troubleshooting webhooks

| Symptom | Likely cause | Fix |
|---|---|---|
| Delivery status stays `queued` | Cron not running | [Set up cron](SHARED_HOSTING_GUIDE.md#optional-configuration) |
| Receiver returns 403 | Wrong secret | Regenerate secret and update both sides |
| Receiver returns 404 | Wrong URL | Check the webhook endpoint URL |
| All deliveries show error | Outbound blocked | Ask host to allow outbound HTTPS on port 443 |
| Signature verification fails | Comparing parsed JSON instead of raw body, or wrong secret | Verify `HMAC(timestamp + '.' + rawBody)` against `sha256=` value |
| Delivery marked `dead_letter` | Receiver kept failing for 3 attempts | Fix receiver, then update/re-enable the webhook |
| Duplicate processing | Receiver not idempotent | Use `request_id` to deduplicate |
