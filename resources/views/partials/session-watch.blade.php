@auth
    <meta name="session-login-url" content="{{ route('login') }}">
    <meta name="session-ping-url" content="{{ route('session.ping') }}">
    <script src="{{ asset('js/session-watch.js') }}"></script>
@endauth
