import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Primary actions pinned to the bottom of the screen on phones, where the
 * thumb is; on wider screens it falls back into the page flow.
 */
export default function StickyFooter({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className="bg-background/95 border-border fixed inset-x-0 bottom-0 z-10 border-t pb-[env(safe-area-inset-bottom)] backdrop-blur sm:static sm:z-auto sm:mt-8 sm:border-0 sm:bg-transparent sm:pb-0 sm:backdrop-blur-none">
            <div
                className={cn(
                    'mx-auto flex w-full max-w-2xl flex-col gap-2.5 px-5 pt-3 pb-5 sm:px-0 sm:pt-0 sm:pb-0',
                    className,
                )}
            >
                {children}
            </div>
        </div>
    );
}
