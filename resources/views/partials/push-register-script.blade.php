{{--
    Browser push sign-up, shared by the order alarm (partials/order-alert-script)
    and the dashboard's Stock alerts panel (owner, 2026-11-30). Best-effort:
    an unsupported browser, a refused prompt or no VAPID key simply does
    nothing. Include inside @once.
--}}
<script>
    window.staffPush = {
        key: @js(config('services.vapid.public_key')),

        supported() {
            return !!this.key && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        },

        // 'unsupported' | 'blocked' | 'off' | 'on'
        async state() {
            if (!this.supported()) return 'unsupported';
            if (Notification.permission === 'denied') return 'blocked';
            if (Notification.permission !== 'granted') return 'off';
            try {
                const registration = await navigator.serviceWorker.getRegistration('/sw.js');
                return registration && await registration.pushManager.getSubscription() ? 'on' : 'off';
            } catch (e) {
                return 'off';
            }
        },

        // Asks for permission when it hasn't been given or refused yet, then
        // saves this device's subscription against the signed-in person.
        async register() {
            if (!this.supported()) return;
            try {
                const registration = await navigator.serviceWorker.register('/sw.js');

                let permission = Notification.permission;
                if (permission === 'default') {
                    permission = await Notification.requestPermission();
                }
                if (permission !== 'granted') return;

                let subscription = await registration.pushManager.getSubscription();
                if (!subscription) {
                    subscription = await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: this.keyBytes(),
                    });
                }

                await fetch('{{ route('push.subscribe') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(subscription.toJSON()),
                });
            } catch (e) {
                // Non-critical.
            }
        },

        // PushManager.subscribe() needs the VAPID public key as raw bytes,
        // not the base64url string PHP hands the page.
        keyBytes() {
            const padding = '='.repeat((4 - (this.key.length % 4)) % 4);
            const base64 = (this.key + padding).replace(/-/g, '+').replace(/_/g, '/');
            return Uint8Array.from([...window.atob(base64)].map((char) => char.charCodeAt(0)));
        },
    };
</script>
