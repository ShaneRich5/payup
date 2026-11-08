import type { ReactNode } from 'react';
import { AppHeader } from '@/components/app-header';

/**
 * The shell for drill-in screens (a bill, assigning items, editing). Phones
 * get the page's own back header and sticky actions instead of the logo
 * header and tab bar; wider screens keep the regular header.
 */
export default function DetailLayout({ children }: { children: ReactNode }) {
    return (
        <div className="bg-background text-foreground flex min-h-svh flex-col">
            <AppHeader className="hidden sm:block" />
            <main className="mx-auto w-full max-w-2xl flex-1 px-5 pt-3.5 pb-40 sm:pt-8 sm:pb-12">
                {children}
            </main>
        </div>
    );
}
