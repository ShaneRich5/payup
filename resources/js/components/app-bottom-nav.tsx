import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { primaryNavItems } from '@/lib/primary-nav';

export function AppBottomNav() {
    const { currentUrl } = useCurrentUrl();

    return (
        <nav
            aria-label="Primary"
            className="border-border bg-background fixed inset-x-0 bottom-0 z-10 border-t pb-[env(safe-area-inset-bottom)] sm:hidden"
        >
            <div className="mx-auto flex h-16 max-w-3xl items-stretch">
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
                            className={cn(
                                'text-muted-foreground flex flex-1 flex-col items-center justify-center gap-1 text-xs font-medium transition-colors',
                                isActive && 'text-foreground',
                            )}
                        >
                            {Icon && <Icon className="size-5" />}
                            {item.title}
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
