{{--
    Applies the stored theme before first paint. Pages render with the dark
    class on <html> by default, so this script only needs to act when the
    visitor explicitly chose the light theme.
--}}
<script>
    (function () {
        try {
            if (localStorage.getItem('theme') === 'light') {
                document.documentElement.classList.remove('dark');
            }
        } catch (error) {
            // storage unavailable — keep the dark default
        }
    })();
</script>
