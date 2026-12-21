import { isExportFrame, serveExportFrame } from '@genie/ui/lib/page-export';
import { createInertiaApp } from '@inertiajs/vue3';
import { configureCdpExport } from './pageExport';
import { startEmbedded } from './records';
import { startTrail } from './trail';
import { startLeaveGuard } from './unsaved';

const appName = import.meta.env.VITE_APP_NAME || 'Customer Data Platform';

// The top bar's Excel export asks the CDP's server for its workbook.
configureCdpExport();

if (isExportFrame()) {
    // Export's Default View, in a hidden frame: the page captures itself and hands the file to the tab. It shares the
    // tab's session storage, so it stays off the tab's trail.
    void serveExportFrame();
} else {
    // A record page in a slide-in's frame listens to its visits before the first page loads.
    startEmbedded();
    // The pages this tab goes through, for each page's Back.
    startTrail();
    // Back and Forward over unsaved work ask before Inertia draws the page again.
    startLeaveGuard();
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    progress: {
        color: '#4B5563',
    },
    pages: {
        path: './pages',
        extension: '.vue',
        lazy: true,
    },
});
