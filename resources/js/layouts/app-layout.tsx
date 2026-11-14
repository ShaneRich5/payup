import type { ReactNode } from 'react';
import { AppBottomNav } from '@/components/app-bottom-nav';
import { AppHeader } from '@/components/app-header';

/**
 * The shell for the top-level tabs (Bills, People, Get paid) and settings:
 * logo header, and the bottom tab bar on phones.
 */
export default function AppLayout({ children }: { children: ReactNode }) {
    return (
        <div className="bg-background text-foreground flex min-h-svh flex-col">
            <AppHeader />
            <main className="mx-auto w-full max-w-2xl flex-1 px-5 pt-2 pb-28 sm:pt-8 sm:pb-12">
                {children}
            </main>
            <AppBottomNav />
        </div>
    );
}
