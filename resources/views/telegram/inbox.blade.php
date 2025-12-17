<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telegram Inbox</title>
    <style>
        :root {
            --bg: #f3f5f9;
            --panel: #ffffff;
            --primary: #1d4ed8;
            --muted: #6b7280;
            --border: #e5e7eb;
            --shadow: 0 10px 25px rgba(0,0,0,0.05);
        }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 0; font-family: "Inter", "Segoe UI", system-ui, -apple-system, sans-serif; background: var(--bg); color: #111827; }
        .page { display: flex; min-height: 100vh; height: 100vh; }
        .sidebar { width: 320px; background: var(--panel); border-right: 1px solid var(--border); display: flex; flex-direction: column; }
        .sidebar-header { padding: 1rem; border-bottom: 1px solid var(--border); }
        .search { width: 100%; padding: 0.65rem 0.75rem; border-radius: 12px; border: 1px solid var(--border); font-size: 0.95rem; }
        .section-title { padding: 0.75rem 1rem 0.35rem; color: var(--muted); font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.02em; }
        .contact-list { overflow-y: auto; flex: 1; }
        .contact { display: flex; align-items: center; gap: 0.75rem; padding: 0.85rem 1rem; border-bottom: 1px solid var(--border); cursor: default; }
        .contact:hover { background: #f8fafc; }
        .avatar { width: 42px; height: 42px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; color: #fff; background: #0ea5e9; }
        .contact-body { flex: 1; }
        .contact-name { font-weight: 600; margin-bottom: 0.15rem; }
        .contact-sub { color: var(--muted); font-size: 0.9rem; }
        .status-dot { width: 8px; height: 8px; border-radius: 50%; background: #10b981; }

        .content { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
        .header { padding: 1rem 1.5rem; background: var(--panel); border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 0.75rem; }
        .header .avatar { width: 48px; height: 48px; font-size: 1rem; }
        .header h2 { margin: 0; font-size: 1.1rem; }
        .header .sub { color: var(--muted); font-size: 0.95rem; }

        .threads { padding: 1.25rem; flex: 1; overflow-y: auto; }
        .bubble { background: #f8fafc; border: 1px solid var(--border); border-radius: 12px; padding: 1rem 1.25rem; box-shadow: var(--shadow); margin-bottom: 1rem; }
        .bubble .meta { color: var(--muted); font-size: 0.9rem; margin-bottom: 0.35rem; display: flex; gap: 0.65rem; flex-wrap: wrap; }
        .bubble .text { font-size: 1rem; margin-bottom: 0.4rem; }
        .bubble .media { margin: 0.35rem 0; }
        .bubble img, .bubble video, .bubble audio { max-width: 100%; border-radius: 10px; border: 1px solid var(--border); }
        .bubble details { margin-top: 0.25rem; }
        .bubble summary { cursor: pointer; color: var(--muted); }
    </style>
</head>
<body>
    <div class="page">
        <aside class="sidebar">
            <div class="sidebar-header">
                <input class="search" type="text" placeholder="Search contacts" disabled>
            </div>
            <div class="section-title">Contacts</div>
            <div class="contact-list">
                @php
                    $list = isset($allThreads) ? $allThreads : $threads;
                    $list = $list->sortByDesc(function ($msgs) {
                        return optional($msgs->last())->created_at;
                    });
                @endphp
                @forelse ($list as $chatId => $msgs)
                    @php
                        $latest = $msgs->sortByDesc('created_at')->first();
                        $title = trim(($latest->chat_title ?: '') . ' ' . ($latest->from_first_name . ' ' . $latest->from_last_name));
                        $title = $title ?: ($latest->from_username ?: 'Unknown');
                        $initials = strtoupper(mb_substr($title, 0, 1));
                        $rawLast = is_array($latest->payload) ? $latest->payload : json_decode($latest->payload, true);
                        $mediaLast = $rawLast['media'] ?? ($rawLast['resolved_photo'] ?? ($latest->media ?? []));
                        $mediaLast = is_array($mediaLast) ? $mediaLast : (is_object($mediaLast) ? (array) $mediaLast : []);
                        $lastKind = $mediaLast['kind'] ?? (!empty($mediaLast['file_id']) ? 'photo' : null);
                        $lastMsg = $latest->body ?: ($lastKind ? '['.$lastKind.']' : '[no text]');
                    @endphp
                    <a class="contact" href="{{ url('/telegram/inbox?chat_id='.$chatId) }}" style="text-decoration:none; color:inherit;">
                        <div class="avatar">{{ $initials }}</div>
                        <div class="contact-body">
                            <div class="contact-name">{{ $title }}</div>
                            <div class="contact-sub">{{ $lastMsg }}</div>
                        </div>
                        <div class="status-dot"></div>
                    </a>
                @empty
                    <div class="contact" style="justify-content:center;">No contacts</div>
                @endforelse
            </div>
        </aside>

        <main class="content">
            <div id="toast" style="position:fixed; top:16px; right:16px; z-index:9999; display:none; min-width:240px; padding:0.75rem 1rem; border-radius:10px; box-shadow:0 10px 25px rgba(0,0,0,0.15); color:#fff;"></div>
            @php
                $firstThread = $threads->first();
            @endphp
            @if ($firstThread)
                @php
                    $firstMsg = $firstThread->first();
                    $title = trim(($firstMsg->chat_title ?: '') . ' ' . ($firstMsg->from_first_name . ' ' . $firstMsg->from_last_name));
                    $title = $title ?: ($firstMsg->from_username ?: 'Unknown');
                    $initials = strtoupper(mb_substr($title, 0, 1));
                @endphp
                <div class="header">
                    <div class="avatar">{{ $initials }}</div>
                    <div>
                        <h2>{{ $title }}</h2>
                        <div class="sub">{{ $firstMsg->chat_type ?? 'chat' }} • Chat ID: {{ $firstMsg->chat_id }}</div>
                    </div>
                </div>
            @endif

            <div class="threads">
                @include('telegram.partials.threads', ['threads' => $threads])
            </div>

            @if(request()->query('chat_id'))
                <div style="padding: 1rem 1.5rem;">
                    <form method="POST" action="{{ url('/telegram/reply') }}" enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:0.75rem;">
                        @csrf
                        <input type="hidden" name="chat_id" value="{{ request()->query('chat_id') }}">
                        <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                            <label><input type="radio" name="type" value="text" checked> Text</label>
                            <label><input type="radio" name="type" value="photo"> Photo</label>
                            <label><input type="radio" name="type" value="document"> Document</label>
                            <label><input type="radio" name="type" value="animation"> Animation/GIF</label>
                            <label><input type="radio" name="type" value="contact"> Contact</label>
                            <label><input type="radio" name="type" value="location"> Location</label>
                            <label><input type="radio" name="type" value="poll"> Poll</label>
                        </div>
                        <div class="reply-fields">
                            <div data-type="text">
                                <textarea name="message" rows="2" placeholder="Type a reply..." style="width:100%; padding:0.75rem; border-radius:10px; border:1px solid var(--border); font-size:1rem;"></textarea>
                            </div>
                            <div data-type="photo" style="display:none;">
                                <input type="file" name="photo_upload" accept="image/*">
                                <input type="text" name="photo_file" placeholder="Or URL/path" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                                <input type="text" name="photo_caption" placeholder="Caption (optional)" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                            </div>
                            <div data-type="document" style="display:none;">
                                <input type="file" name="document_upload">
                                <input type="text" name="document_file" placeholder="Or URL/path" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                                <input type="text" name="document_filename" placeholder="Filename (optional)" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                                <input type="text" name="document_caption" placeholder="Caption (optional)" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                            </div>
                            <div data-type="animation" style="display:none;">
                                <input type="file" name="animation_upload" accept="image/gif,video/mp4,video/webm">
                                <input type="text" name="animation_file" placeholder="Or URL/path" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                                <input type="text" name="animation_caption" placeholder="Caption (optional)" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                            </div>
                            <div data-type="contact" style="display:none;">
                                <input type="text" name="phone" placeholder="Phone" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border);">
                                <input type="text" name="first_name" placeholder="First name" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                                <input type="text" name="last_name" placeholder="Last name (optional)" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                            </div>
                            <div data-type="location" style="display:none;">
                                <input type="text" name="latitude" placeholder="Latitude" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border);">
                                <input type="text" name="longitude" placeholder="Longitude" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                            </div>
                            <div data-type="poll" style="display:none;">
                                <input type="text" name="question" placeholder="Question" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border);">
                                <input type="text" name="choices" placeholder="Choices (comma separated)" style="width:100%; padding:0.6rem; border-radius:8px; border:1px solid var(--border); margin-top:0.35rem;">
                            </div>
                        </div>
                        <button type="submit" style="align-self:flex-end; padding:0.75rem 1rem; border:none; border-radius:10px; background:var(--primary); color:#fff; cursor:pointer;">Send</button>
                    </form>
                </div>
            @endif
        </main>
    </div>
    <script>
        const threadsEl = document.querySelector('.threads');
        const params = new URLSearchParams(window.location.search);
        const chatId = params.get('chat_id') || '';
        const toast = document.getElementById('toast');

        function showToast(message, type = 'success') {
            if (!toast) return;
            toast.textContent = message;
            toast.style.background = type === 'success' ? '#10b981' : '#ef4444';
            toast.style.display = 'block';
            setTimeout(() => { toast.style.display = 'none'; }, 3000);
        }

        // Show flash messages
        @if (session('status'))
            showToast(@json(session('status')), 'success');
        @endif
        @if (session('error'))
            showToast(@json(session('error')), 'error');
        @endif
        async function refreshThreads() {
            try {
                const res = await fetch(`/api/telegram/messages${chatId ? '?chat_id=' + encodeURIComponent(chatId) : ''}`);
                if (!res.ok) return;
                const data = await res.json();
                if (data.html && threadsEl) {
                    const atBottom = Math.abs((threadsEl.scrollHeight - threadsEl.clientHeight) - threadsEl.scrollTop) < 50;
                    threadsEl.innerHTML = data.html;
                    if (atBottom) {
                        threadsEl.scrollTop = threadsEl.scrollHeight;
                    }
                }
            } catch (e) {
                // ignore
            }
        }
        setInterval(refreshThreads, 5000);

        // Reply form type toggles
        const typeRadios = document.querySelectorAll('input[name="type"]');
        const typeSections = document.querySelectorAll('.reply-fields > div[data-type]');
        function syncType() {
            const val = document.querySelector('input[name="type"]:checked')?.value || 'text';
            typeSections.forEach(el => {
                el.style.display = el.dataset.type === val ? 'block' : 'none';
            });
        }
        typeRadios.forEach(r => r.addEventListener('change', syncType));
        syncType();
        // Scroll to bottom on load
        if (threadsEl) {
            threadsEl.scrollTop = threadsEl.scrollHeight;
        }
    </script>
</body>
</html>
