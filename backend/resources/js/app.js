import { createApp, h, nextTick } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { initEcho } from './echo';
import CustomSelect from './Components/CustomSelect.vue';
import vTooltip from './Directives/vTooltip';
import { isChunkLoadError, attemptChunkRecovery } from './Utils/chunkRecovery';

// Expose Echo to window for real-time Reverb events
window.initEcho = initEcho;

// Cross-boundary navigation safeguard & stale Vite chunk self-healing
let pendingVisitHref = null;

if (typeof window !== 'undefined') {
    // 1. Tangkap event preload error resmi dari Vite (chunk JS/CSS hash lama 404 pasca deploy)
    window.addEventListener('vite:preloadError', (event) => {
        event.preventDefault();
        attemptChunkRecovery(pendingVisitHref || window.location.href);
    });

    // 2. Fallback tangkap dynamic import rejection yang tidak tertangkap oleh handler lokal
    window.addEventListener('unhandledrejection', (event) => {
        if (isChunkLoadError(event.reason)) {
            event.preventDefault();
            attemptChunkRecovery(pendingVisitHref || window.location.href);
        }
    });

    // 3. Sinkronisasi aman saat tab dipulihkan dari Back-Forward Cache (bfcache) browser
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            try {
                router.reload({ preserveScroll: true });
            } catch (e) {
                // Abaikan jika router belum siap
            }
        }
    });

    router.on('before', (event) => {
        try {
            const visitUrl = event.detail.visit.url;
            const currentPath = window.location.pathname;
            const targetHref = visitUrl instanceof URL ? visitUrl.href : new URL(visitUrl, window.location.origin).href;
            const targetPath = (visitUrl instanceof URL ? visitUrl.pathname : new URL(visitUrl, window.location.origin).pathname);

            pendingVisitHref = targetHref;

            const isCurrentPendaftar = currentPath.startsWith('/pendaftar') || currentPath.startsWith('/admin') || currentPath.startsWith('/operasional');
            const isTargetPendaftar = targetPath.startsWith('/pendaftar') || targetPath.startsWith('/admin') || targetPath.startsWith('/operasional');

            if (isCurrentPendaftar !== isTargetPendaftar) {
                event.preventDefault();
                window.location.href = targetHref;
            }
        } catch (e) {
            // fallback gracefully to standard visit
        }
    });

    router.on('finish', () => {
        pendingVisitHref = null;
    });
}
createInertiaApp({
    title: (title) => title || 'SEMARAK ALIYAH XIV 2026',
    resolve: async (name) => {
        try {
            return await resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue'));
        } catch (err) {
            if (isChunkLoadError(err) && attemptChunkRecovery(pendingVisitHref || window.location.href)) {
                // Tahan promise sementara browser melakukan navigasi penuh ke bundle versi terbaru
                return new Promise(() => {});
            }
            throw err;
        }
    },
    setup({ el, App, props, plugin }) {
        window.__pageProps = props.initialPage.props;
        if (props.initialPage.props.reverb) {
            window.Echo = initEcho({
                ...props.initialPage.props.reverb,
                forceNew: true
            });
        }

        const app = createApp({ render: () => h(App, props) });
        app.use(plugin);
        app.component('CustomSelect', CustomSelect);
        app.component('custom-select', CustomSelect);
        app.directive('tooltip', vTooltip);
        app.config.globalProperties.$echo = window.Echo;
        app.mount(el);
        const signalPageReady = () => {
            try {
                window.__semarakPageReady = true;
                window.dispatchEvent(new CustomEvent('semarak:page-ready'));
            } catch (e) {}
        };
        nextTick(() => {
            if (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function') {
                window.requestAnimationFrame(signalPageReady);
            } else {
                signalPageReady();
            }
        });
        return app;
    },
    progress: {
        color: '#f59e0b',
        showSpinner: true,
    },
});
