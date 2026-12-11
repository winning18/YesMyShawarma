{{--
    Facebook Pixel (the facebook_pixel module, owner 2026-12-11): customer
    pages only, and only for a customer who accepted cookies — before they
    choose, or if they decline, nothing from Facebook loads. Facebook's
    script (about 90 KB) waits until the page has finished loading, so
    ordering is never slowed. Each event carries the same ID the server sent
    to the Conversions API, so Facebook counts it once. FacebookPixel decides
    which events a business may send.
--}}
@php $facebookPixel = app(\App\Services\Marketing\FacebookPixel::class); @endphp
@if ($facebookPixel->activeFor(request()))
    <script>
        (function () {
            var events = @json($facebookPixel->pendingEvents(request()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            var f = window, n;
            if (f.fbq) return;
            n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
            if (! f._fbq) f._fbq = n;
            n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
            fbq('init', @json($facebookPixel->pixelId()));
            fbq('track', 'PageView');
            events.forEach(function (e) { fbq('track', e.name, e.data, { eventID: e.id }); });
            function load() {
                var s = document.createElement('script');
                s.async = true;
                s.src = 'https://connect.facebook.net/en_US/fbevents.js';
                document.head.appendChild(s);
            }
            document.readyState === 'complete' ? load() : window.addEventListener('load', load);
        })();
    </script>
@endif
