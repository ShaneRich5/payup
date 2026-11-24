import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import DetailLayout from '@/layouts/detail-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { initializeSentry } from '@/lib/sentry';
import { registerServiceWorker } from '@/lib/service-worker';

initializeSentry();
registerServiceWorker();

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const detailPages = [
    'bills/create',
    'bills/edit',
    'bills/show',
    'bills/splits',
    'payment-methods/preview',
];

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('preview/'):
            case name === 'payment-requests/show':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case detailPages.includes(name):
                return DetailLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#0B6E4F',
    },
});

// This will set light / dark mode on load...
initializeTheme();
