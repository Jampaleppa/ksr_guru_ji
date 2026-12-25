# B2B Shop Owner Portal and WhatsApp Digests

## Owner portal

- Owners sign in and complete shop/KYC details at `/b2b/owner.php`.
- Product images and CSV catalogues are uploaded from the owner portal. New shops and products wait for admin review.
- Admins review the queues at `/admin/b2b-marketplace.php`.
- Approved shops and products appear at `/b2b/marketplace.php`.
- Owners must opt in to WhatsApp and can choose daily, weekly, and monthly summaries.

## WhatsApp setup

Use the existing WhatsApp Cloud API settings and configure:

```dotenv
WHATSAPP_PROVIDER=cloud_api
WHATSAPP_PHONE_NUMBER_ID=...
WHATSAPP_ACCESS_TOKEN=...
WHATSAPP_API_VERSION=v25.0
WHATSAPP_OTP_TEMPLATE_NAME=...
WHATSAPP_OTP_TEMPLATE_LANGUAGE=en_US
WHATSAPP_B2B_DIGEST_TEMPLATE_NAME=b2b_owner_digest
WHATSAPP_B2B_DIGEST_TEMPLATE_LANGUAGE=en_US
```

Create and obtain approval for a Meta message template with a fixed heading and one body placeholder, for example `Your KSR GURU JI shop update: {{1}}`. The formatted period and performance summary is sanitized into a single-line `|`-separated summary (zero `\r`, `\n`, `\t`, or `>4` consecutive spaces, compliant with Meta Cloud API template parameter rules) and passed as `{{1}}`. Set the template name and language to the approved values. An empty digest template setting makes Cloud API digest sends fail safely and records that failure in the owner notification log.

## Scheduler

Run these entries on the production host. Use the absolute path to this repository and PHP CLI. Schedule in `Asia/Kolkata` time:

```cron
CRON_TZ=Asia/Kolkata
0 8 * * * php /path/to/ksr_guru_ji_upload/scripts/cron_owner_updates.php --period=daily --window=completed
10 8 * * 1 php /path/to/ksr_guru_ji_upload/scripts/cron_owner_updates.php --period=weekly --window=completed
20 8 1 * * php /path/to/ksr_guru_ji_upload/scripts/cron_owner_updates.php --period=monthly --window=completed
```

### Window & CLI options

- `--period=daily|weekly|monthly` (also accepted as positional `daily|weekly|monthly`, defaults to `daily`).
- `--window=completed|current`:
  - When `--date` is omitted, cron defaults to `--window=completed` (yesterday for `daily`, last completed Mon–Sun ISO week for `weekly`, and last completed calendar month for `monthly`), so morning runs never lock out the current incomplete period via `uniq_b2b_notif_period`.
  - When `--date=YYYY-MM-DD` is provided without `--window`, it defaults to `current` so controlled historical backfills dispatch for that exact date's period unless `--window=completed` is explicitly requested.
- `--dry-run`: builds real metrics and formatted digest previews without writing `b2b_owner_notification_logs`, `whatsapp_logs`, `notifications`, or sending WhatsApp messages.
- `--shop-id=N`: targets a single shop ID.
- `--force`: forces a manual resend even when `(shop_id, period_type, period_key, 'whatsapp')` was already `sent` (persisting the manual resend under a unique `whatsapp_manual_*` channel row).

The dispatcher is idempotent per shop and period, scales via `WHERE id > ? ORDER BY id ASC LIMIT 200` keyset pagination, and records sent, skipped, and failed deliveries in `b2b_owner_notification_logs`.
