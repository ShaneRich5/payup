import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

/**
 * Soft background / strong foreground pairs. A person keeps the same pair on
 * every screen because it's picked from their name, not their position.
 */
const palette = [
    'bg-[#DCE6FD] text-[#1D3A8A] dark:bg-[#1B2547] dark:text-[#A9C0FA]',
    'bg-[#FCE7D6] text-[#8A3505] dark:bg-[#3A2414] dark:text-[#F5B184]',
    'bg-[#EDE3FB] text-[#5B21B6] dark:bg-[#2A1E45] dark:text-[#C9B2F7]',
    'bg-success-soft text-success-strong',
    'bg-[#FBE4EC] text-[#9D174D] dark:bg-[#3A1826] dark:text-[#F4A8C4]',
    'bg-[#D7F0EE] text-[#115E59] dark:bg-[#12302E] dark:text-[#8FD9D1]',
];

const sizes = {
    xs: 'size-5 text-[10px]',
    sm: 'size-5.5 text-[11px]',
    md: 'size-8.5 text-sm',
    lg: 'size-10 text-[15px]',
    xl: 'size-14 text-[22px]',
};

export function personColor(name: string): string {
    let hash = 0;

    for (const character of name.trim().toLowerCase()) {
        hash = (hash * 31 + (character.codePointAt(0) ?? 0)) >>> 0;
    }

    return palette[hash % palette.length];
}

export default function PersonAvatar({
    name,
    size = 'lg',
    isOwner = false,
    className,
}: {
    name: string;
    size?: keyof typeof sizes;
    isOwner?: boolean;
    className?: string;
}) {
    const getInitials = useInitials();
    const initials = getInitials(name);

    return (
        <span
            aria-hidden="true"
            className={cn(
                'flex shrink-0 items-center justify-center rounded-full font-extrabold',
                sizes[size],
                isOwner ? 'bg-ink text-ink-foreground' : personColor(name),
                className,
            )}
        >
            {size === 'xs' || size === 'sm' ? initials.slice(0, 1) : initials}
        </span>
    );
}
