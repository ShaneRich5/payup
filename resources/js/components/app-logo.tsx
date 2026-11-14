import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

export default function AppLogo({
    size = 'default',
}: {
    size?: 'default' | 'small';
}) {
    const { name } = usePage().props;

    return (
        <>
            <div
                className={cn(
                    'bg-primary text-primary-foreground flex aspect-square shrink-0 items-center justify-center',
                    size === 'small'
                        ? 'size-5.5 rounded-[7px]'
                        : 'size-7.5 rounded-[9px]',
                )}
            >
                <AppLogoIcon
                    className={size === 'small' ? 'size-3' : 'size-4'}
                />
            </div>
            <span
                className={cn(
                    'truncate leading-tight font-extrabold tracking-tight',
                    size === 'small'
                        ? 'text-muted-foreground text-sm'
                        : 'text-xl',
                )}
            >
                {name}
            </span>
        </>
    );
}
