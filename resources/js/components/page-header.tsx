import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ReactNode } from 'react';

/**
 * The top of a drill-in screen: a 44px back target, an optional title, and
 * an optional action on the right (e.g. "Edit bill").
 */
export default function PageHeader({
    backHref,
    backLabel,
    title,
    description,
    action,
}: {
    backHref: NonNullable<InertiaLinkProps['href']>;
    backLabel: string;
    title?: string;
    description?: string;
    action?: ReactNode;
}) {
    return (
        <header className="-mx-3 mb-3 flex items-center gap-2">
            <Link
                href={backHref}
                prefetch
                className="hover:bg-accent flex size-11 shrink-0 items-center justify-center rounded-full transition-colors"
            >
                <ChevronLeft className="size-5.5" strokeWidth={2.2} />
                <span className="sr-only">{backLabel}</span>
            </Link>

            <div className="flex min-w-0 flex-1 flex-col">
                {title && (
                    <h1 className="truncate text-lg font-extrabold">{title}</h1>
                )}
                {description && (
                    <p className="text-muted-foreground truncate text-[13px]">
                        {description}
                    </p>
                )}
            </div>

            {action && <div className="mr-3 shrink-0">{action}</div>}
        </header>
    );
}
