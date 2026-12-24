import 'ant-design-vue/dist/reset.css';
import '../css/app.css';

import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import Antd from 'ant-design-vue';
import dayjs from 'dayjs';
import 'dayjs/locale/id';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

dayjs.locale('id');

const appName = import.meta.env.VITE_APP_NAME || 'Clinic Inventory';
const pages = import.meta.glob<{ default: DefineComponent & { layout?: unknown } }>('./Pages/**/*.vue', {
    eager: true,
});

// Clear prefetched tab cache immediately whenever any mutating request finishes
// so stock balances, transactions, and master data are never stale.
router.on('finish', (event) => {
    const method = event.detail.visit.method;
    if (method && method.toLowerCase() !== 'get') {
        router.flushAll();
    }
});

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    defaults: {
        prefetch: {
            cacheFor: ['30s', '5m'],
            hoverDelay: 50,
        },
    },
    resolve: (name) => {
        const page = pages[`./Pages/${name}.vue`];
        if (!page) {
            throw new Error(`Inertia page not found: ./Pages/${name}.vue`);
        }

        if (page.default.layout === undefined) {
            page.default.layout = name.startsWith('Auth/') ? GuestLayout : AuthenticatedLayout;
        }

        return page;
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });
        app.use(plugin);
        app.use(Antd);
        app.config.globalProperties.$route = window.route;
        app.mount(el);
    },
    progress: false,
});
