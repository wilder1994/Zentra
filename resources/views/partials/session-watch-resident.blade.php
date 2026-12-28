@auth('resident')
    <meta name="session-login-url" content="{{ route('resident-app.login') }}">
    <meta name="session-ping-url" content="{{ url('/r/session/ping') }}">
    <script src="{{ asset('js/session-watch.js') }}"></script>
@endauth
