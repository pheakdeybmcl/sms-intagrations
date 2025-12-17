# Omni-channel messaging architecture

This note describes a scalable pattern to support many chat vendors (Telegram, WhatsApp, Messenger, Viber, etc.) with one inbox and one code path.

## Core data model (channel-agnostic)
- `contacts`: `tenant_id`, `channel` (telegram/whatsapp/...), `external_id` (chat/user/phone), `display_name`, `avatar_url`, `profile_json` (raw profile fields), timestamps. Index `(tenant_id, channel, external_id)`.
- `conversations`: `tenant_id`, `contact_id`, `status` (open/closed), `assignee_id`, `last_message_at`, `extra_json` (labels/routing), timestamps.
- `messages`: `tenant_id`, `conversation_id`, `direction` (in/out), `channel`, `type` (text/photo/doc/etc.), `body`, `media_url`, `provider_message_id`, `status` (received/sent/delivered/read/failed), `payload_json` (raw/parsed provider payload), timestamps. Index `(conversation_id, created_at)` and `(channel, provider_message_id)`.
- `channel_integrations`: `tenant_id`, `channel`, encrypted credentials, `settings_json` (webhook secret, etc.), `active`, timestamps.

Keep the schema stable; use JSON columns to store channel-specific details instead of adding columns per vendor.

## Inbound flow (all channels)
1) Webhook per channel:
   - Telegram: Bot API `setWebhook`
   - WhatsApp Cloud: webhook URL in Meta app settings
   - Messenger: subscribe webhook with Page/App
   - Viber: `set_webhook`
2) Webhook handler pattern: verify signature/secret → parse payload → extract channel user ID + profile → **publish event to queue/Kafka** and return 200 quickly.
3) Inbound consumer: upsert contact (by `channel + external_id`), find/create open conversation, insert message (direction = in) with `payload_json`, update `last_message_at`. Apply routing/labels as needed.

## Outbound flow (replies)
1) Dashboard posts reply → create outbound message (direction = out, status = pending) → publish to queue/Kafka.
2) Sender consumer picks it up, picks adapter by `channel`, calls provider API, stores `provider_message_id`, updates `status` (sent/failed).
3) Delivery/read callbacks: provider webhooks send updates → validate → publish delivery event → consumer updates `messages.status` (and/or append to `payload_json`).

## Channel adapters
- Define one interface (e.g., `sendText`, `sendMedia`, `markRead`); implement per channel (TelegramBotAPI, WhatsApp Cloud, Messenger Send API, Viber, future channels).
- Only adapters know provider quirks (24h window for WhatsApp/Messenger, rate limits, required media URLs, etc.).
- ChannelManager selects the adapter based on `channel` when sending.

## Scalability and reliability
- Keep webhooks thin; do heavy work in workers/consumers.
- Idempotency: dedupe inbound on `(channel, provider_message_id)`; dedupe outbound retries similarly.
- Queue/Kafka absorbs spikes and decouples webhook/API from DB writes.
- Store media in object storage (S3/minio); keep `media_url` in messages.
- Multi-tenant: include `tenant_id` on all tables/queries and channel credentials.

## Adding a new channel later
1) Add a webhook endpoint that validates that provider’s signature/secret and publishes an inbound event in the common shape.
2) Implement an adapter for send/read operations that maps the common interface to the provider API.
3) Register credentials in `channel_integrations`. No schema change needed; contacts/conversations/messages stay the same.

## Minimal example payloads (Telegram)
- Contact `profile_json`:
  ```json
  {"username":"smithpheakdey","language_code":"en","first_name":"Pheakdey","last_name":"Soeurn"}
  ```
- Inbound message `payload_json`:
  ```json
  {"chat":{"id":-1001862499333,"title":"Advance Linux","type":"channel"},"from":{"id":6093746020,"username":"smithpheakdey"},"date":1765940971,"text":"hi"}
  ```
- Outbound message `payload_json` (text):
  ```json
  {"request":{"chat_id":-1001862499333,"text":"Hello!"},"response":{"ok":true,"result":{"message_id":20001}}}
  ```

## Telegram implementation (current repo)
- Webhook: `POST /api/webhooks/telegram` (set via Bot API `setWebhook` with `secret_token`). Verifies `X-Telegram-Bot-Api-Secret-Token` against `channel_integrations.settings_json.secret_token` (falls back to env).
- Persistence: `messages` table (`tenant_id`, `conversation_id`, `channel`, `direction`, `kind`, chat/from info, body, media URL/JSON, raw payload JSON). `contacts`, `conversations`, `channel_integrations`, and `users.telegram_chat_id` (for quick routing) are created in the consolidated migration.
- UI: `/telegram/inbox` groups messages by chat (latest first per chat) with raw payload expandable; auto-refreshes and supports replying with media types.
- Sending: `/telegram/form` (simple demo) and `/telegram/inbox` reply form use `TelegramDynamic` notification and `Notification::route('telegram', $chatId)`; the bot token is pulled from `channel_integrations.credentials.bot_token` (falls back to env).
- Setup steps (Telegram, local dev with ngrok):
  1) `cp .env.example .env && composer install && php artisan key:generate`
  2) `php artisan migrate:fresh`
  3) Go to `/integrations` and add: channel=telegram, bot_token, secret_token (stored in JSON). Env is a fallback.
  4) Start Laravel: `php artisan serve --host=127.0.0.1 --port=8000`
  5) Start tunnel: `ngrok http 8000` (note the HTTPS URL).
  6) Set webhook:
     ```
     curl -X POST "https://api.telegram.org/bot<token>/setWebhook" \
       --data-urlencode "url=https://<ngrok-host>/api/webhooks/telegram" \
       --data-urlencode "secret_token=<secret>"
     ```
  7) Send a message to your bot in Telegram; see it in `/telegram/inbox`.
  8) Reply from the UI; media goes to `public/media`.

Setup steps:
1) `.env`: `TELEGRAM_BOT_TOKEN` and `TELEGRAM_WEBHOOK_SECRET`.
2) Run ngrok or use a public domain; set webhook:
   ```
   curl -X POST "https://api.telegram.org/bot<token>/setWebhook" \
     -d "url=https://<your-host>/api/webhooks/telegram&secret_token=<secret>"
   ```
3) Migrate: `php artisan migrate`.
4) Run server + tunnel; send a message to the bot; view `/telegram/inbox`.
4) Optional: swap tunnels/domains as needed; update webhook URL accordingly.

## Schema reference (example, MySQL-ish)
```sql
CREATE TABLE contacts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  channel VARCHAR(50) NOT NULL,
  external_id VARCHAR(191) NOT NULL,
  display_name VARCHAR(191) NULL,
  avatar_url VARCHAR(512) NULL,
  profile_json JSON NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY uniq_contact (tenant_id, channel, external_id)
);

CREATE TABLE conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  contact_id BIGINT UNSIGNED NOT NULL,
  status ENUM('open','closed') DEFAULT 'open',
  assignee_id BIGINT UNSIGNED NULL,
  last_message_at TIMESTAMP NULL,
  extra_json JSON NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY contact_idx (contact_id),
  KEY tenant_status_idx (tenant_id, status),
  CONSTRAINT fk_conv_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
);

CREATE TABLE messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  direction ENUM('in','out') NOT NULL,
  channel VARCHAR(50) NOT NULL,
  type VARCHAR(50) NOT NULL, -- text/gif/photo/document/animation/contact/location/poll/etc.
  body TEXT NULL,
  media_url VARCHAR(512) NULL,
  provider_message_id VARCHAR(191) NULL,
  status ENUM('received','pending','sent','delivered','read','failed') DEFAULT 'received',
  payload_json JSON NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY convo_time_idx (conversation_id, created_at),
  KEY provider_idx (channel, provider_message_id),
  CONSTRAINT fk_msg_convo FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
);

CREATE TABLE channel_integrations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  channel VARCHAR(50) NOT NULL,
  credentials TEXT NOT NULL, -- store encrypted JSON (e.g., bot token, app secret)
  settings_json JSON NULL,   -- webhook secret, base URLs, etc.
  active TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY uniq_integration (tenant_id, channel)
);
```

Notes:
- Use JSON columns to avoid schema churn per vendor.
- Index `(tenant_id, channel, external_id)` for fast contact lookup; `(channel, provider_message_id)` for idempotency/delivery updates.
- Store media in object storage; keep the URL in `media_url`.
- For multi-tenant, include `tenant_id` in every query and index. Encrypt secrets in `credentials`.
