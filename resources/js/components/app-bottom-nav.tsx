import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { primaryNavItems } from '@/lib/primary-nav';

export function AppBottomNav() {
    const { currentUrl } = useCurrentUrl();

    return (
        <nav
            aria-label="Primary"
            className="border-border bg-card fixed inset-x-0 bottom-0 z-10 border-t pb-[env(safe-area-inset-bottom)] sm:hidden"
        >
            <div className="mx-auto grid max-w-2xl grid-cols-4 px-2 pt-1.5 pb-3">
                {primaryNavItems.map((item) => {
                    const isActive = item.matchPrefixes.some((prefix) =>
                        currentUrl.startsWith(prefix),
                    );
                    const Icon = item.icon;

                    return (
                        <Link
                            key={item.title}
                            href={item.href}
                            prefetch
                            aria-current={isActive ? 'page' : undefined}
                            className={cn(
                                'text-muted-foreground flex h-14 flex-col items-center justify-center gap-1 text-xs font-semibold transition-colors',
                                isActive && 'text-foreground font-bold',
                            )}
                        >
                            {Icon && <Icon className="size-5.5" />}
                            {item.title}
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
