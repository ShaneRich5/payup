import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { cn, formatMoney } from '@/lib/utils';
import { show as showBill } from '@/routes/bills';
import { update as updateSplits } from '@/routes/bills/items/splits';

type SplitData = {
    recipient_id: string;
    amount_cents: number;
};

type SplitItem = {
    id: string;
    description: string;
    quantity: number;
    total_cents: number;
    splits: SplitData[];
};

type SplitRecipient = {
    id: string;
    name: string;
};

type SplitBill = {
    id: string;
    title: string;
    currency: string;
    subtotal_cents: number;
    total_cents: number;
    items: SplitItem[];
    recipients: SplitRecipient[];
};

export default function BillSplits({ bill }: { bill: SplitBill }) {
    const getInitials = useInitials();
    const [activeId, setActiveId] = useState<string | null>(
        bill.recipients[0]?.id ?? null,
    );

    // An assigned item is always covered in full — the split is a division of
    // its whole total — so the remainder is exactly the unassigned items.
    const unassignedCents = bill.items
        .filter((item) => item.splits.length === 0)
        .reduce((total, item) => total + item.total_cents, 0);

    const nameFor = (recipientId: string) =>
        bill.recipients.find((recipient) => recipient.id === recipientId)
            ?.name ?? '';

    const toggle = (item: SplitItem) => {
        if (activeId === null) {
            return;
        }

        const assigned = item.splits.some(
            (split) => split.recipient_id === activeId,
        );

        const recipient_ids = assigned
            ? item.splits
                  .map((split) => split.recipient_id)
                  .filter((id) => id !== activeId)
            : [...item.splits.map((split) => split.recipient_id), activeId];

        router.patch(
            updateSplits.url([bill.id, item.id]),
            { recipient_ids },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <>
            <Head title={`Split ${bill.title}`} />

            <div className="space-y-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Assign items"
                        description="Pick a person, then tap everything that was theirs. Tap again to take it back off."
                    />
                    <Button asChild size="sm" variant="outline">
                        <Link href={showBill(bill.id)}>
                            <ArrowLeft />
                            Back to bill
                        </Link>
                    </Button>
                </div>

                {bill.recipients.length === 0 ? (
                    <p className="text-muted-foreground border-border rounded-lg border border-dashed p-4 text-sm">
                        Nobody is splitting this bill yet.{' '}
                        <Link
                            href={showBill(bill.id)}
                            className="text-foreground underline underline-offset-4"
                        >
                            Add someone
                        </Link>{' '}
                        before assigning items.
                    </p>
                ) : (
                    <>
                        <div className="bg-muted sticky top-0 z-10 -mx-4 flex items-baseline justify-between gap-4 px-4 py-3 sm:mx-0 sm:rounded-lg">
                            {unassignedCents === 0 ? (
                                <p className="flex items-center gap-2 text-sm font-medium">
                                    <Check className="size-4" />
                                    Everything is assigned
                                </p>
                            ) : (
                                <>
                                    <p className="text-muted-foreground text-sm">
                                        Left to assign
                                    </p>
                                    <p className="text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            unassignedCents,
                                            bill.currency,
                                        )}
                                    </p>
                                </>
                            )}
                        </div>

                        <ul className="flex flex-wrap gap-2">
                            {bill.recipients.map((recipient) => (
                                <li key={recipient.id}>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setActiveId(recipient.id)
                                        }
                                        aria-pressed={activeId === recipient.id}
                                        className={cn(
                                            'rounded-full px-4 py-1.5 text-sm transition-colors',
                                            activeId === recipient.id
                                                ? 'bg-primary text-primary-foreground'
                                                : 'bg-muted hover:bg-accent',
                                        )}
                                    >
                                        {recipient.name}
                                    </button>
                                </li>
                            ))}
                        </ul>

                        <ul className="border-border divide-border overflow-hidden rounded-lg border">
                            {bill.items.map((item) => {
                                const isActiveAssigned = item.splits.some(
                                    (split) => split.recipient_id === activeId,
                                );

                                return (
                                    <li key={item.id}>
                                        <button
                                            type="button"
                                            onClick={() => toggle(item)}
                                            aria-pressed={isActiveAssigned}
                                            className={cn(
                                                'flex w-full items-center justify-between gap-4 px-4 py-3 text-left transition-colors',
                                                isActiveAssigned
                                                    ? 'bg-accent'
                                                    : 'hover:bg-accent/50',
                                            )}
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {item.description}
                                                    {item.quantity > 1 &&
                                                        ` ×${item.quantity}`}
                                                </p>
                                                {item.splits.length === 0 ? (
                                                    <p className="text-muted-foreground text-sm">
                                                        Unassigned — you're
                                                        covering this
                                                    </p>
                                                ) : (
                                                    <p className="text-muted-foreground truncate text-sm">
                                                        {item.splits
                                                            .map(
                                                                (split) =>
                                                                    `${nameFor(split.recipient_id)} ${formatMoney(split.amount_cents, bill.currency)}`,
                                                            )
                                                            .join(' · ')}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex shrink-0 items-center gap-3">
                                                <span className="tabular-nums">
                                                    {formatMoney(
                                                        item.total_cents,
                                                        bill.currency,
                                                    )}
                                                </span>
                                                {item.splits.length > 0 && (
                                                    <span className="flex -space-x-1">
                                                        {item.splits.map(
                                                            (split) => (
                                                                <Badge
                                                                    key={
                                                                        split.recipient_id
                                                                    }
                                                                    variant="secondary"
                                                                    className="size-6 justify-center rounded-full p-0 text-xs"
                                                                >
                                                                    {getInitials(
                                                                        nameFor(
                                                                            split.recipient_id,
                                                                        ),
                                                                    )}
                                                                </Badge>
                                                            ),
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </>
                )}
            </div>
        </>
    );
}
