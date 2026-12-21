import { isExportFrame, serveExportFrame } from '@genie/ui/lib/page-export';
import { createInertiaApp } from '@inertiajs/vue3';
import { trackBackTrail } from '@/composables/useBackTrail';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { configureDashboardExport } from '@/lib/page-export';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

configureDashboardExport();

// Default View's export frame (`@genie/ui/lib/page-export`) shares the tab's
// session storage: it captures itself and stays off Back's trail.
if (isExportFrame()) {
    void serveExportFrame();
} else {
    trackBackTrail();
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
    pages: {
        path: './pages',
        extension: '.vue',
        lazy: true,
    },
});
