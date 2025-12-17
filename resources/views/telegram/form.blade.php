<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Telegram Message</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 720px; margin: 2rem auto; padding: 1rem; }
        .box { border: 1px solid #ddd; border-radius: 8px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        label { display: block; margin-bottom: 0.25rem; font-weight: 600; }
        input[type="text"], textarea { width: 100%; padding: 0.5rem; margin-bottom: 1rem; border: 1px solid #ccc; border-radius: 4px; font-size: 1rem; }
        select { width: 100%; padding: 0.5rem; margin-bottom: 1rem; border: 1px solid #ccc; border-radius: 4px; font-size: 1rem; }
        button { background: #0d6efd; color: #fff; border: none; padding: 0.6rem 1.1rem; border-radius: 4px; cursor: pointer; font-size: 1rem; }
        .status { margin-bottom: 1rem; padding: 0.75rem; border-radius: 4px; }
        .status.success { background: #e7f5e7; color: #0f5132; border: 1px solid #badbcc; }
        .status.error { background: #fdecea; color: #842029; border: 1px solid #f5c2c7; }
        .errors { margin-bottom: 1rem; padding: 0.75rem; border-radius: 4px; background: #fff4e5; border: 1px solid #ffe0b3; color: #8a5100; }
        .field-group { display: none; }
        .field-group.active { display: block; }
        small { display: block; color: #555; margin-top: -0.5rem; margin-bottom: 0.75rem; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Send Telegram Message</h2>

        @if (!empty($status))
            <div class="status success">{{ $status }}</div>
        @endif

        @if (!empty($error))
            <div class="status error">{{ $error }}</div>
        @endif

        @if ($errors && $errors->any())
            <div class="errors">
                <ul>
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ url('/telegram/send') }}" enctype="multipart/form-data">
            @csrf
            <label for="chat_id">Chat ID</label>
            <input id="chat_id" name="chat_id" type="text" value="{{ old('chat_id', $defaultChatId) }}" required>

            <label for="type">Type</label>
            <select id="type" name="type" required>
                @php $type = old('type', 'text'); @endphp
                <option value="text" @selected($type === 'text')>Text</option>
                <option value="photo" @selected($type === 'photo')>Photo (URL or path)</option>
                <option value="document" @selected($type === 'document')>Document (URL or path)</option>
                <option value="animation" @selected($type === 'animation')>GIF / Animation</option>
                <option value="contact" @selected($type === 'contact')>Contact</option>
                <option value="location" @selected($type === 'location')>Location</option>
                <option value="poll" @selected($type === 'poll')>Poll</option>
            </select>

            <div id="group-text" class="field-group">
                <label for="message">Message</label>
                <textarea id="message" name="message" rows="4">{{ old('message', 'Hello from Laravel Telegram form') }}</textarea>
            </div>

            <div id="group-photo" class="field-group">
                <label for="photo-file">Photo URL / path</label>
                <input id="photo-file" name="photo_file" type="text" value="{{ old('photo_file') }}">
                <label for="photo-upload">Or upload photo</label>
                <input id="photo-upload" name="photo_upload" type="file" accept="image/*">
                <label for="photo-caption">Caption (optional)</label>
                <input id="photo-caption" name="photo_caption" type="text" value="{{ old('photo_caption') }}">
                <small>Max upload 10MB.</small>
            </div>

            <div id="group-document" class="field-group">
                <label for="doc-file">Document URL / path</label>
                <input id="doc-file" name="document_file" type="text" value="{{ old('document_file') }}">
                <label for="doc-upload">Or upload document</label>
                <input id="doc-upload" name="document_upload" type="file">
                <label for="doc-filename">Filename override (optional)</label>
                <input id="doc-filename" name="document_filename" type="text" value="{{ old('document_filename') }}">
                <label for="doc-caption">Caption (optional)</label>
                <input id="doc-caption" name="document_caption" type="text" value="{{ old('document_caption') }}">
                <small>Max upload 20MB. Telegram accepts many types (pdf, doc, zip, etc.).</small>
            </div>

            <div id="group-animation" class="field-group">
                <label for="anim-file">GIF / Animation URL / path</label>
                <input id="anim-file" name="animation_file" type="text" value="{{ old('animation_file') }}">
                <label for="anim-upload">Or upload GIF</label>
                <input id="anim-upload" name="animation_upload" type="file" accept="image/gif,video/mp4,video/webm">
                <label for="anim-caption">Caption (optional)</label>
                <input id="anim-caption" name="animation_caption" type="text" value="{{ old('animation_caption') }}">
                <small>Max upload 20MB. Telegram supports GIF/MP4/WebM as animations.</small>
            </div>

            <div id="group-contact" class="field-group">
                <label for="contact-phone">Phone</label>
                <input id="contact-phone" name="phone" type="text" value="{{ old('phone') }}">
                <label for="contact-first">First name</label>
                <input id="contact-first" name="first_name" type="text" value="{{ old('first_name') }}">
                <label for="contact-last">Last name (optional)</label>
                <input id="contact-last" name="last_name" type="text" value="{{ old('last_name') }}">
            </div>

            <div id="group-location" class="field-group">
                <label for="loc-lat">Latitude</label>
                <input id="loc-lat" name="latitude" type="text" value="{{ old('latitude') }}">
                <label for="loc-lng">Longitude</label>
                <input id="loc-lng" name="longitude" type="text" value="{{ old('longitude') }}">
                <small>Example: 40.6892494 / -74.0466891</small>
            </div>

            <div id="group-poll" class="field-group">
                <label for="poll-question">Question</label>
                <input id="poll-question" name="question" type="text" value="{{ old('question') }}">
                <label for="poll-choices">Choices (comma separated)</label>
                <input id="poll-choices" name="choices" type="text" value="{{ old('choices', 'Option 1, Option 2') }}">
            </div>

            <button type="submit">Send</button>
        </form>
    </div>

    <script>
        const select = document.getElementById('type');
        const groups = {
            text: document.getElementById('group-text'),
            photo: document.getElementById('group-photo'),
            document: document.getElementById('group-document'),
            contact: document.getElementById('group-contact'),
            location: document.getElementById('group-location'),
            poll: document.getElementById('group-poll'),
            animation: document.getElementById('group-animation'),
        };

        function sync() {
            const val = select.value;
            Object.entries(groups).forEach(([key, el]) => {
                el.classList.toggle('active', key === val);
            });
        }

        select.addEventListener('change', sync);
        sync();
    </script>
</body>
</html>
