import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { LanguageProvider } from '@/contexts/LanguageContext';
import { initializeTheme } from '@/hooks/use-appearance';
import { initializeFontSize } from '@/hooks/use-font-size';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import LockedAccountLayout from '@/layouts/locked-account-layout';
import SettingsLayout from '@/layouts/settings/layout';
import StudentLayout from '@/layouts/student-layout';
import '@/lib/i18n';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const staffPortalPrefixes = [
    'Admin/',
    'registrar/',
    'finance/',
    'hr/',
    'lecturer/',
];

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name === 'Student/fees/locked':
                return LockedAccountLayout;
            case name.startsWith('Student/'):
                return StudentLayout;
            case staffPortalPrefixes.some((prefix) => name.startsWith(prefix)):
                return AppLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <LanguageProvider>
                <TooltipProvider delayDuration={0}>
                    {app}
                    <Toaster />
                </TooltipProvider>
            </LanguageProvider>
        );
    },
    progress: {
        color: '#0A7D3E',
    },
});

initializeTheme();
initializeFontSize();
