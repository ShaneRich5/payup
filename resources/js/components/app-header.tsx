import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { dashboard } from '@/routes';

export function AppHeader() {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    return (
        <header className="border-border bg-background sticky top-0 z-10 border-b">
            <div className="mx-auto flex h-14 w-full max-w-3xl items-center px-4">
                <Link
                    href={dashboard()}
                    prefetch
                    className="flex items-center gap-2"
                >
                    <AppLogo />
                </Link>

                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="ghost"
                            className="ml-auto size-9 rounded-full p-1"
                        >
                            <Avatar className="size-8 rounded-full">
                                <AvatarImage
                                    src={auth.user?.avatar}
                                    alt={auth.user?.name}
                                />
                                <AvatarFallback className="bg-muted text-muted-foreground rounded-full text-xs">
                                    {getInitials(auth.user?.name ?? '')}
                                </AvatarFallback>
                            </Avatar>
                            <span className="sr-only">Account menu</span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="w-56" align="end">
                        {auth.user && <UserMenuContent user={auth.user} />}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
