<!DOCTYPE html>
<html>
<head>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/knowurlocal-kyl-logo.svg') }}?v=3" sizes="any">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=3">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chatbot</title>

    <link rel="stylesheet" href="{{ asset('cssfiles/public_user/chatbot.css') }}?v={{ md5_file(public_path('cssfiles/public_user/chatbot.css')) }}">
    <script src="https://unpkg.com/@phosphor-icons/web@2.1.1"></script>

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="chatbot-feedback-url" content="{{ route('chatbot.feedback.store') }}">
    <meta name="broadcast-auth-endpoint" content="{{ url('/broadcasting/auth') }}">
    <meta name="realtime-driver" content="{{ config('broadcasting.default') }}">
    <meta name="reverb-app-key" content="{{ config('broadcasting.connections.reverb.key') }}">
    <meta name="reverb-host" content="{{ config('broadcasting.connections.reverb.options.host') }}">
    <meta name="reverb-port" content="{{ config('broadcasting.connections.reverb.options.port') }}">
    <meta name="reverb-scheme" content="{{ config('broadcasting.connections.reverb.options.scheme') }}">
    <meta name="realtime-debug" content="{{ app()->environment('local') ? 'true' : 'false' }}">
    <link rel="stylesheet" href="{{ asset('cssfiles/public_user/typography.css') }}?v=20261104-field-focus-reset&build={{ file_exists(public_path('cssfiles/public_user/typography.css')) ? filemtime(public_path('cssfiles/public_user/typography.css')) : time() }}">
    <link rel="stylesheet" href="{{ asset('cssfiles/components/image-placeholders.css') }}?v={{ file_exists(public_path('cssfiles/components/image-placeholders.css')) ? filemtime(public_path('cssfiles/components/image-placeholders.css')) : time() }}">
</head>
<body>
    
    <!-- floating button -->
    <div id="chat-toggle">💬</div>

    <!-- overlay -->
    <div id="chat-overlay"></div>

    <!-- chatbot panel -->
    <div id="chatbot">

        <div id="chat-container">
            <button id="drag-handle">━━</button>

            <button id="chat-close">
                <i class="fa-solid fa-xmark"></i>
            </button>
            
            <div id="chatbox">
                <div id="chat-header">
                    <img src="{{asset('images/logo.png')}}">
                    <p>Need help with an agency service? Ask about requirements, procedures, office hours, and more.</p>
                </div>
            </div>

            <button
                type="button"
                id="chat-send"
                class="chatbot-btn"
                aria-label="Send message"
            >
                <img
                    src="{{ asset('images/logo.png') }}"
                    alt=""
                    aria-hidden="true"
                >
            </button>

        </div>
    </div>
    

    <div id="image-modal" aria-hidden="true">
        <button type="button" id="image-close" aria-label="Close image preview">
            <i class="ph-light ph-x"></i>
        </button>
        <img id="modal-img" alt="FAQ image preview" hidden>
        <x-image-placeholder type="image" class="chatbot-image-preview-placeholder" :hidden="true" />
    </div>

    @vite('resources/js/echo.js')
    <script src="{{ asset('jsfiles/public_user/qrcode-core.js') }}?v={{ filemtime(public_path('jsfiles/public_user/qrcode-core.js')) }}"></script>
    <script src="{{ asset('jsfiles/public_user/chatbot.js') }}?v={{ md5_file(public_path('jsfiles/public_user/chatbot.js')) }}"></script>
</body>
</html>
