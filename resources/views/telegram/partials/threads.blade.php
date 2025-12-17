@forelse ($threads as $chatId => $msgs)
    @php
        $first = $msgs->first();
        $title = trim(($first->chat_title ?: '') . ' ' . ($first->from_first_name . ' ' . $first->from_last_name));
        $title = $title ?: ($first->from_username ?: 'Unknown');
    @endphp
    @foreach ($msgs as $msg)
        @php
            $raw = is_array($msg->payload) ? $msg->payload : json_decode($msg->payload, true);
            $resolvedPhoto = $raw['resolved_photo'] ?? null;
            $photoList = $raw['message']['photo'] ?? ($raw['channel_post']['photo'] ?? []);
            $mediaRaw = $raw['media'] ?? ($resolvedPhoto ?? $msg->media ?? []);
            if (!$mediaRaw && (!empty($raw['local_path']) || !empty($raw['remote_url']))) {
                $mediaRaw = $raw;
            }
            $media = is_array($mediaRaw) ? $mediaRaw : (is_object($mediaRaw) ? (array) $mediaRaw : []);
            $mediaKind = $media['kind'] ?? (!empty($media['file_id']) ? 'photo' : null);
            if (!$mediaKind && (!empty($media['remote_url']) || !empty($media['local_path']))) {
                $mediaKind = 'document';
            }
            $displayText = $msg->body ?? $msg->text ?? ($mediaKind ? '['.$mediaKind.']' : '[no text]');
        @endphp
        <div class="bubble">
            <div class="meta">
                <span>{{ $title }}</span>
                <span>Update: {{ $msg->update_id }}</span>
                <span>Msg: {{ $msg->message_id ?? 'n/a' }}</span>
                <span>{{ $msg->created_at }}</span>
            </div>
            <div class="text">{{ $displayText }}</div>

            @if (!empty($media['file_id']) || !empty($media['local_path']) || !empty($media['remote_url']))
                @php
                    $local = $media['local_path'] ?? null;
                    $remote = $media['remote_url'] ?? null;
                    $kind = $mediaKind ?? ($remote || $local ? 'document' : 'photo');
                    $src = null;

                    if (!empty($media['file_id'])) {
                        $src = $local ? asset(ltrim($local, '/')) : ($remote ?: route('telegram.file', ['fileId' => $media['file_id']]));
                    } else {
                        $src = $local ? asset(ltrim($local, '/')) : $remote;
                    }
                @endphp

                @if ($src)
                    <div class="media">
                        @if (in_array($kind, ['photo', 'sticker']))
                            <img src="{{ $src }}" alt="{{ $kind }}">
                        @elseif(in_array($kind, ['animation', 'video']))
                            <video controls width="360">
                                <source src="{{ $src }}">
                            </video>
                        @elseif(in_array($kind, ['audio','voice']))
                            <audio controls>
                                <source src="{{ $src }}">
                            </audio>
                        @elseif($kind === 'document')
                            <a href="{{ $src }}" target="_blank" rel="noopener">Download document ({{ $media['file_name'] ?? 'file' }})</a>
                        @else
                            <a href="{{ $src }}" target="_blank" rel="noopener">Download {{ $kind }}</a>
                        @endif
                        <div class="muted">{{ ucfirst($kind) }} @if(!empty($media['file_id'])) file_id: {{ $media['file_id'] }} @endif</div>
                    </div>
                @endif
            @elseif(!empty($photoList))
                <div class="muted">Photo available (file_ids): {{ collect($photoList)->pluck('file_id')->implode(', ') }}</div>
            @endif

            <details>
                <summary>Raw payload</summary>
                <pre>{{ json_encode($raw, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre>
            </details>
        </div>
    @endforeach
@empty
    <div class="bubble">No messages stored yet.</div>
@endforelse
