<?php

use App\Models\User;
use App\Http\Controllers\TelegramInboxController;
use App\Http\Controllers\TelegramFileController;
use App\Http\Controllers\TelegramReplyController;
use App\Http\Controllers\ChannelIntegrationController;
use App\Notifications\TelegramDynamic;
use App\Notifications\TelegramTest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/test-telegram', function () {
    $user = User::firstOrCreate(
        ['email' => 'test@example.com'],
        [
            'name' => 'Test User',
            'password' => Hash::make('password'),
        ]
    );

    $chatId = env('TELEGRAM_TEST_CHAT_ID', '-1001862499333');

    // temporary: set it once (replace with your real $chatId)
    $user->telegram_chat_id = $chatId;
    $user->save();

    $user->notify(new TelegramTest());

    return 'Sent!';
});

Route::get('/telegram/form', function () {
    return view('telegram.form', [
        'defaultChatId' => env('TELEGRAM_TEST_CHAT_ID', ''),
        'status' => session('status'),
        'error' => session('error'),
    ]);
});

Route::post('/telegram/send', function (Request $request) {
    $baseRules = [
        'chat_id' => ['required', 'string'],
        'type' => ['required', 'in:text,photo,document,animation,contact,location,poll'],
    ];

    $extraRules = match ($request->input('type')) {
        'photo' => [
            'photo_file' => ['nullable', 'string', 'required_without:photo_upload'],
            'photo_upload' => ['nullable', 'file', 'required_without:photo_file', 'max:10240'],
            'photo_caption' => ['nullable', 'string', 'max:1024'],
        ],
        'document' => [
            'document_file' => ['nullable', 'string', 'required_without:document_upload'],
            'document_upload' => ['nullable', 'file', 'required_without:document_file', 'max:20480'],
            'document_filename' => ['nullable', 'string', 'max:255'],
            'document_caption' => ['nullable', 'string', 'max:1024'],
        ],
        'animation' => [
            'animation_file' => ['nullable', 'string', 'required_without:animation_upload'],
            'animation_upload' => ['nullable', 'file', 'required_without:animation_file', 'max:20480'],
            'animation_caption' => ['nullable', 'string', 'max:1024'],
        ],
        'contact' => [
            'phone' => ['required', 'string'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
        ],
        'location' => [
            'latitude' => ['required', 'string'],
            'longitude' => ['required', 'string'],
        ],
        'poll' => [
            'question' => ['required', 'string', 'max:255'],
            'choices' => ['required', 'string'],
        ],
        default => [
            'message' => ['required', 'string', 'max:4096'],
        ],
    };

    $validated = $request->validate(array_merge($baseRules, $extraRules));

    $cleanup = [];

    $payload = match ($validated['type']) {
        'photo' => function () use ($validated, $request, &$cleanup) {
            $file = $validated['photo_file'] ?? null;
            if ($request->hasFile('photo_upload')) {
                $stored = $request->file('photo_upload')->store('telegram_uploads');
                $file = storage_path('app/' . $stored);
                $file = realpath($file) ?: $file;
                $cleanup[] = $file;
            }

            return [
                'file' => $file,
                'caption' => $validated['photo_caption'] ?? null,
            ];
        },
        'document' => function () use ($validated, $request, &$cleanup) {
            $file = $validated['document_file'] ?? null;
            if ($request->hasFile('document_upload')) {
                $stored = $request->file('document_upload')->store('telegram_uploads');
                $file = storage_path('app/' . $stored);
                $file = realpath($file) ?: $file;
                $cleanup[] = $file;
            }

            return [
                'file' => $file,
                'filename' => $validated['document_filename'] ?? null,
                'caption' => $validated['document_caption'] ?? null,
            ];
        },
        'animation' => function () use ($validated, $request, &$cleanup) {
            $file = $validated['animation_file'] ?? null;
            if ($request->hasFile('animation_upload')) {
                $stored = $request->file('animation_upload')->store('telegram_uploads');
                $file = storage_path('app/' . $stored);
                $file = realpath($file) ?: $file;
                $cleanup[] = $file;
            }

            return [
                'file' => $file,
                'caption' => $validated['animation_caption'] ?? null,
            ];
        },
        'contact' => [
            'phone' => $validated['phone'],
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? null,
        ],
        'location' => [
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
        ],
        'poll' => [
            'question' => $validated['question'],
            'choices' => collect(explode(',', $validated['choices']))
                ->map(fn ($c) => trim($c))
                ->filter()
                ->values()
                ->all(),
        ],
        default => [
            'message' => $validated['message'],
        ],
    };

    if ($payload instanceof \Closure) {
        $payload = $payload();
    }

    if ($validated['type'] === 'poll' && count($payload['choices']) < 2) {
        return back()
            ->withInput()
            ->with('error', 'Poll needs at least two choices.');
    }

    if (in_array($validated['type'], ['photo', 'document', 'animation']) && empty($payload['file'])) {
        return back()->withInput()->with('error', 'File is required.');
    }

    if (in_array($validated['type'], ['photo', 'document', 'animation']) && !empty($payload['file'])) {
        $filePath = $payload['file'];
        if (str_starts_with($filePath, '/')) {
            if (!is_file($filePath) || !is_readable($filePath)) {
                return back()->withInput()->with('error', 'Uploaded file is not readable.');
            }
        }
    }

    try {
        Notification::route('telegram', $validated['chat_id'])
            ->notify(new TelegramDynamic($validated['type'], $payload, $validated['chat_id']));
    } catch (\Throwable $e) {
        foreach ($cleanup as $path) {
            @unlink($path);
        }

        return back()
            ->withInput()
            ->with('error', $e->getMessage());
    }

    foreach ($cleanup as $path) {
        @unlink($path);
    }

    return back()->with('status', 'Message sent');
});

Route::get('/telegram/inbox', [TelegramInboxController::class, 'index']);
Route::get('/telegram/file/{fileId}', [TelegramFileController::class, 'show'])->name('telegram.file');
Route::post('/telegram/reply', [TelegramReplyController::class, 'send']);

Route::get('/integrations', [ChannelIntegrationController::class, 'index']);
Route::post('/integrations', [ChannelIntegrationController::class, 'store']);
