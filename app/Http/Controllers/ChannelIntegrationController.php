<?php

namespace App\Http\Controllers;

use App\Models\ChannelIntegration;
use Illuminate\Http\Request;

class ChannelIntegrationController extends Controller
{
    public function index()
    {
        $integrations = ChannelIntegration::orderBy('channel')->get();

        return view('integrations.index', [
            'integrations' => $integrations,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'integer'],
            'channel' => ['required', 'string', 'max:50'],
            'bot_token' => ['nullable', 'string'],
            'secret_token' => ['nullable', 'string'],
            'telegram_bot_token' => ['nullable', 'string'],
            'telegram_secret_token' => ['nullable', 'string'],
            'whatsapp_access_token' => ['nullable', 'string'],
            'whatsapp_phone_number_id' => ['nullable', 'string'],
            'whatsapp_business_account_id' => ['nullable', 'string'],
            'whatsapp_verify_token' => ['nullable', 'string'],
            'messenger_page_token' => ['nullable', 'string'],
            'messenger_app_secret' => ['nullable', 'string'],
            'messenger_verify_token' => ['nullable', 'string'],
            'viber_auth_token' => ['nullable', 'string'],
            'viber_webhook_events' => ['nullable', 'string'],
            'discord_bot_token' => ['nullable', 'string'],
            'discord_application_id' => ['nullable', 'string'],
            'discord_public_key' => ['nullable', 'string'],
            'credentials_json' => ['nullable', 'string'],
            'settings_json' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
        ]);

        $credentials = [];
        $settings = [];

        // Parse JSON blobs first
        if (!empty($data['credentials_json'])) {
            $credentials = json_decode($data['credentials_json'], true) ?: [];
        }
        if (!empty($data['settings_json'])) {
            $settings = json_decode($data['settings_json'], true) ?: [];
        }

        // Generic overrides
        if (!empty($data['bot_token'])) {
            $credentials['bot_token'] = $data['bot_token'];
        }
        if (isset($data['secret_token'])) {
            $settings['secret_token'] = $data['secret_token'];
        }

        // Channel-specific shortcuts
        switch ($data['channel']) {
            case 'telegram':
                if (!empty($data['telegram_bot_token'])) {
                    $credentials['bot_token'] = $data['telegram_bot_token'];
                }
                if (!empty($data['telegram_secret_token'])) {
                    $settings['secret_token'] = $data['telegram_secret_token'];
                }
                break;
            case 'whatsapp':
                if (!empty($data['whatsapp_access_token'])) {
                    $credentials['access_token'] = $data['whatsapp_access_token'];
                }
                if (!empty($data['whatsapp_phone_number_id'])) {
                    $credentials['phone_number_id'] = $data['whatsapp_phone_number_id'];
                }
                if (!empty($data['whatsapp_business_account_id'])) {
                    $credentials['business_account_id'] = $data['whatsapp_business_account_id'];
                }
                if (!empty($data['whatsapp_verify_token'])) {
                    $settings['verify_token'] = $data['whatsapp_verify_token'];
                }
                break;
            case 'messenger':
                if (!empty($data['messenger_page_token'])) {
                    $credentials['page_token'] = $data['messenger_page_token'];
                }
                if (!empty($data['messenger_app_secret'])) {
                    $credentials['app_secret'] = $data['messenger_app_secret'];
                }
                if (!empty($data['messenger_verify_token'])) {
                    $settings['verify_token'] = $data['messenger_verify_token'];
                }
                break;
            case 'viber':
                if (!empty($data['viber_auth_token'])) {
                    $credentials['auth_token'] = $data['viber_auth_token'];
                }
                if (!empty($data['viber_webhook_events'])) {
                    $events = collect(explode(',', $data['viber_webhook_events']))
                        ->map(fn ($v) => trim($v))
                        ->filter()
                        ->values()
                        ->all();
                    if ($events) {
                        $settings['webhook_events'] = $events;
                    }
                }
                break;
            case 'discord':
                if (!empty($data['discord_bot_token'])) {
                    $credentials['bot_token'] = $data['discord_bot_token'];
                }
                if (!empty($data['discord_application_id'])) {
                    $credentials['application_id'] = $data['discord_application_id'];
                }
                if (!empty($data['discord_public_key'])) {
                    $settings['public_key'] = $data['discord_public_key'];
                }
                break;
            default:
                // custom/other uses provided JSON or generic fields
                break;
        }

        ChannelIntegration::updateOrCreate(
            ['tenant_id' => $data['tenant_id'], 'channel' => $data['channel']],
            [
                'credentials' => json_encode($credentials),
                'settings_json' => $settings,
                'active' => $data['active'] ?? true,
            ]
        );

        return redirect()->back()->with('status', 'Saved');
    }
}
