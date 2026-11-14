import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { primaryNavItems } from '@/lib/primary-nav';
import { dashboard } from '@/routes';

export function AppHeader({ className }: { className?: string }) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const { currentUrl } = useCurrentUrl();

    return (
        <header
            className={cn(
                'bg-background/90 sm:border-border z-10 backdrop-blur sm:sticky sm:top-0 sm:border-b',
                className,
            )}
        >
            <div className="mx-auto flex h-18 w-full max-w-2xl items-center gap-6 px-5 sm:h-16">
                <Link
                    href={dashboard()}
                    prefetch
                    className="flex items-center gap-2"
                >
                    <AppLogo />
                </Link>

                <nav className="hidden flex-1 items-center gap-1 sm:flex">
                    {primaryNavItems.map((item) => {
                        const isActive = item.matchPrefixes.some((prefix) =>
                            currentUrl.startsWith(prefix),
                        );

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                prefetch
                                aria-current={isActive ? 'page' : undefined}
                                className={cn(
                                    'text-muted-foreground hover:text-foreground hover:bg-accent rounded-full px-3.5 py-2 text-sm font-semibold transition-colors',
                                    isActive && 'text-foreground bg-card',
                                )}
                            >
                                {item.title}
                            </Link>
                        );
                    })}
                </nav>

                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            className="border-input bg-card hover:bg-accent ml-auto flex size-11 items-center justify-center rounded-full border transition-colors sm:ml-0"
                        >
                            <Avatar className="size-full rounded-full">
                                <AvatarImage
                                    src={auth.user?.avatar}
                                    alt={auth.user?.name}
                                />
                                <AvatarFallback className="rounded-full bg-transparent text-[15px] font-bold">
                                    {getInitials(auth.user?.name ?? '')}
                                </AvatarFallback>
                            </Avatar>
                            <span className="sr-only">Account menu</span>
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="w-56" align="end">
                        {auth.user && <UserMenuContent user={auth.user} />}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
