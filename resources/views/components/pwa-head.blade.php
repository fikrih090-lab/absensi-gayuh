<link rel="manifest" href="{{ asset('manifest.webmanifest?v=1') }}">
<meta name="theme-color" content="#4A5578">
<script>
    (function () {
        try {
            var saved = window.localStorage.getItem('absensi_theme');
            var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            var isDark = saved ? saved === 'dark' : prefersDark;
            document.documentElement.classList.toggle('dark', isDark);
            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) {
                meta.setAttribute('content', isDark ? '#161D2E' : '#4A5578');
            }
        } catch (e) {}
    })();
</script>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Absensi GayuhNet">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png?v=3') }}">
<link rel="icon" type="image/png" href="{{ asset('images/logo-gayuh.png?v=3') }}">
<link rel="shortcut icon" href="{{ asset('favicon.ico?v=3') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png?v=3') }}">
<link rel="apple-touch-icon-precomposed" sizes="180x180" href="{{ asset('apple-touch-icon.png?v=3') }}">
