import type { ReactNode } from 'react';
import { AppBottomNav } from '@/components/app-bottom-nav';
import { AppHeader } from '@/components/app-header';

export default function AppLayout({ children }: { children: ReactNode }) {
    return (
        <div className="bg-background text-foreground flex min-h-svh flex-col">
            <AppHeader />
            <main className="mx-auto w-full max-w-3xl flex-1 px-4 py-6 pb-24 sm:pb-6">
                {children}
            </main>
            <AppBottomNav />
        </div>
    );
}
