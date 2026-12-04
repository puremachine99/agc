import { createInertiaApp, usePage } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import GuestLayout from '@/layouts/guest/GuestLayout.vue';
import PortalLayout from '@/layouts/portal/PortalLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { installDebugCapture } from '@/lib/debugCapture';
import { initializeFlashToast } from '@/lib/flashToast';
import { installStaleBuildRecovery } from '@/lib/staleBuildRecovery';

/** The name set under Website (shared as a page prop), else the build-time one. */
function appName(): string {
    return (
        (usePage().props?.name as string | undefined) ||
        import.meta.env.VITE_APP_NAME ||
        'Laravel'
    );
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName()}` : appName()),
    layout: (name) => {
        switch (true) {
            // Rendered directly by the exception handler (bootstrap/app.php)
            // for requests that never matched a route at all — the `web`
            // middleware group (and its shared `auth` prop) never ran, so
            // this page must not depend on AppLayout's sidebar/user menu.
            case name === 'Error':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('landing/'):
            case name.startsWith('portal/auth/'):
                return GuestLayout;
            case name.startsWith('portal/'):
                return PortalLayout;
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// Reloads tabs left open across a deploy instead of failing to load a page...
installStaleBuildRecovery();

// Remembers recent JS errors & failed requests for "Laporkan Error"...
installDebugCapture();

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
