import { cn } from '@/lib/utils';

const tones: Record<string, string> = {
    paid: 'bg-success-soft text-success-strong',
    viewed: 'bg-info-soft text-info-strong',
    sent: 'bg-muted text-muted-foreground',
    cancelled: 'bg-muted text-muted-foreground line-through',
};

/** The dot colour each status gets in summaries and progress bars. */
export const statusDotClass: Record<string, string> = {
    paid: 'bg-success',
    viewed: 'bg-info',
    sent: 'bg-[#9AA19B] dark:bg-[#6B736D]',
    cancelled: 'bg-border',
};

export default function StatusPill({
    status,
    label,
    className,
}: {
    status: string;
    label: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'rounded-full px-2.5 py-0.5 text-xs font-bold whitespace-nowrap',
                tones[status] ?? tones.sent,
                className,
            )}
        >
            {label}
        </span>
    );
}
