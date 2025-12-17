<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Channel Integrations</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6; margin: 0; padding: 0; color: #111827; }
        .wrap { max-width: 980px; margin: 32px auto; background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
        h1 { margin-top: 0; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input[type="text"], input[type="number"], textarea, select { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 8px; font-family: inherit; }
        button { margin-top: 16px; padding: 10px 16px; background: #1d4ed8; color: #fff; border: none; border-radius: 8px; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { padding: 10px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        .tag { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; background: #e0f2fe; color: #075985; }
        .muted { color: #6b7280; font-size: 14px; white-space: pre-wrap; }
        .flash { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; color: #0f5132; background: #d1e7dd; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; }
        .card { padding: 12px; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; }
        .label-inline { font-weight: 600; display: inline-block; margin-bottom: 6px; }
        .spacer { height: 12px; }
    </style>
</head>
<body>
    <div class="wrap">
        <h1>Channel Integrations</h1>
        @if (session('status'))
            <div class="flash">{{ session('status') }}</div>
        @endif
        <form method="POST" action="{{ url('/integrations') }}">
            @csrf
            <label>Tenant ID
                <input type="number" name="tenant_id" value="1" required>
            </label>
            <label>Channel</label>
            <select name="channel" id="channel-select" required>
                <option value="telegram">telegram</option>
                <option value="whatsapp">whatsapp</option>
                <option value="messenger">messenger</option>
                <option value="viber">viber</option>
                <option value="discord">discord</option>
                <option value="custom">custom/other</option>
            </select>
            <div class="muted" id="channel-hint" style="margin-top:8px; padding:8px; border-left:3px solid #d1d5db; background:#f9fafb;"></div>

            <div data-channel-fields="telegram" class="card" style="margin-top:10px; display:none;">
                <strong>Telegram</strong>
                <label>Bot Token
                    <input type="text" name="telegram_bot_token" placeholder="bot_token from BotFather">
                </label>
                <label>Webhook Secret
                    <input type="text" name="telegram_secret_token" placeholder="secret_token for webhook validation">
                </label>
            </div>

            <div data-channel-fields="whatsapp" class="card" style="margin-top:10px; display:none;">
                <strong>WhatsApp Cloud</strong>
                <label>Access Token
                    <input type="text" name="whatsapp_access_token" placeholder="Meta access token">
                </label>
                <label>Phone Number ID
                    <input type="text" name="whatsapp_phone_number_id" placeholder="Phone number ID">
                </label>
                <label>Business Account ID
                    <input type="text" name="whatsapp_business_account_id" placeholder="Business account ID">
                </label>
                <label>Verify Token (webhook)
                    <input type="text" name="whatsapp_verify_token" placeholder="Verify token">
                </label>
            </div>

            <div data-channel-fields="messenger" class="card" style="margin-top:10px; display:none;">
                <strong>Messenger</strong>
                <label>Page Access Token
                    <input type="text" name="messenger_page_token" placeholder="Page token">
                </label>
                <label>App Secret
                    <input type="text" name="messenger_app_secret" placeholder="App secret">
                </label>
                <label>Verify Token (webhook)
                    <input type="text" name="messenger_verify_token" placeholder="Verify token">
                </label>
            </div>

            <div data-channel-fields="viber" class="card" style="margin-top:10px; display:none;">
                <strong>Viber</strong>
                <label>Auth Token
                    <input type="text" name="viber_auth_token" placeholder="Bot access token">
                </label>
                <label>Webhook Events (comma-separated)
                    <input type="text" name="viber_webhook_events" placeholder="message,seen,delivered">
                </label>
            </div>

            <div data-channel-fields="discord" class="card" style="margin-top:10px; display:none;">
                <strong>Discord</strong>
                <label>Bot Token
                    <input type="text" name="discord_bot_token" placeholder="Bot token (secret)">
                </label>
                <label>Application ID
                    <input type="text" name="discord_application_id" placeholder="Application ID (public)">
                </label>
                <label>Public Key
                    <input type="text" name="discord_public_key" placeholder="Public key for verifying interactions">
                </label>
            </div>

            <details style="margin-top:12px;">
                <summary style="cursor:pointer; font-weight:600;">Advanced (optional)</summary>
                <div class="spacer"></div>
                <label class="label-inline">Generic overrides (optional)</label>
                <input type="text" id="token-input" name="bot_token" placeholder="Bot token or app token">
                <input type="text" id="secret-input" name="secret_token" placeholder="Secret / verify token">

                <div class="spacer"></div>
                <label>Credentials JSON (optional)</label>
                <textarea name="credentials_json" rows="3" placeholder='e.g. {"bot_token":"xxx"}'></textarea>

                <label>Settings JSON (optional)</label>
                <textarea name="settings_json" rows="3" placeholder='e.g. {"secret_token":"xxx","app_id":"..."}'></textarea>
            </details>
            <label>
                <input type="checkbox" name="active" value="1" checked> Active
            </label>
            <button type="submit">Save integration</button>
        </form>

        <h2>Existing</h2>
        <table>
            <thead>
                <tr>
                    <th>Tenant</th>
                    <th>Channel</th>
                    <th>Active</th>
                    <th>Webhook Secret</th>
                    <th>Creds (JSON)</th>
                    <th>Updated</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($integrations as $int)
                    <tr>
                        <td>{{ $int->tenant_id }}</td>
                        <td><span class="tag">{{ $int->channel }}</span></td>
                        <td>{{ $int->active ? 'yes' : 'no' }}</td>
                        <td class="muted">{{ $int->settings_json['secret_token'] ?? '' }}</td>
                        <td class="muted">{{ $int->credentials }}</td>
                        <td class="muted">{{ $int->updated_at }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No integrations saved.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="spacer"></div>
        <h2>Quick hints per channel</h2>
        <div class="grid">
            <div class="card">
                <strong>Telegram</strong>
                <div class="muted">credentials_json: {"bot_token":"<token>"}<br>settings_json: {"secret_token":"<webhook_secret>"}</div>
            </div>
            <div class="card">
                <strong>WhatsApp Cloud</strong>
                <div class="muted">credentials_json: {"access_token":"<meta_access_token>","phone_number_id":"<id>","business_account_id":"<id>"}<br>settings_json: {"verify_token":"<webhook_verify_token>"}</div>
            </div>
            <div class="card">
                <strong>Messenger</strong>
                <div class="muted">credentials_json: {"page_token":"<page_access_token>","app_secret":"<app_secret>"}<br>settings_json: {"verify_token":"<webhook_verify_token>"}</div>
            </div>
            <div class="card">
                <strong>Viber</strong>
                <div class="muted">credentials_json: {"auth_token":"<bot_access_token>"}<br>settings_json: {"webhook_events":["message","seen","delivered"]}</div>
            </div>
        </div>
    </div>
    <script>
        const channelSelect = document.getElementById('channel-select');
        const hint = document.getElementById('channel-hint');
        const channelSections = document.querySelectorAll('[data-channel-fields]');

        const hints = {
            telegram: {
                hint: 'Telegram: credentials_json {"bot_token":"<token>"}, settings_json {"secret_token":"<webhook_secret>"}',
            },
            whatsapp: {
                hint: 'WhatsApp Cloud: credentials_json {"access_token":"...","phone_number_id":"...","business_account_id":"..."}, settings_json {"verify_token":"..."}',
            },
            messenger: {
                hint: 'Messenger: credentials_json {"page_token":"...","app_secret":"..."}, settings_json {"verify_token":"..."}',
            },
            viber: {
                hint: 'Viber: credentials_json {"auth_token":"<bot_access_token>"}, settings_json {"webhook_events":["message","seen","delivered"]}',
            },
            discord: {
                hint: 'Discord: credentials_json {"bot_token":"<token>","application_id":"<id>"}, settings_json {"public_key":"<public_key>"}',
            },
            custom: {
                hint: 'Use JSON fields to provide any keys your channel needs.',
            },
        };

        function syncChannelFields() {
            const v = channelSelect.value;
            const cfg = hints[v] || hints.custom;
            hint.textContent = cfg.hint;
            channelSections.forEach(sec => {
                sec.style.display = sec.dataset.channelFields === v ? 'block' : 'none';
            });
        }

        channelSelect.addEventListener('change', syncChannelFields);
        syncChannelFields();
    </script>
</body>
</html>
