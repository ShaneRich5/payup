import { Head, Link, router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import PageHeader from '@/components/page-header';
import PersonAvatar from '@/components/person-avatar';
import StickyFooter from '@/components/sticky-footer';
import { Button } from '@/components/ui/button';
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

    const totalFor = (recipientId: string) =>
        bill.items
            .flatMap((item) => item.splits)
            .filter((split) => split.recipient_id === recipientId)
            .reduce((total, split) => total + split.amount_cents, 0);

    const activeName = activeId ? nameFor(activeId) : '';

    const splitLabel = (item: SplitItem): string => {
        if (item.splits.length === 0) {
            return 'Unclaimed';
        }

        if (item.splits.length === 1) {
            return `${nameFor(item.splits[0].recipient_id)} only`;
        }

        const amounts = item.splits.map((split) => split.amount_cents);
        const isEven = amounts.every((amount) => amount === amounts[0]);

        return `Split ${item.splits.length} ways · ${isEven ? '' : '~'}${formatMoney(Math.min(...amounts), bill.currency)} each`;
    };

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

            <PageHeader
                backHref={showBill(bill.id)}
                backLabel="Back to bill"
                title="Assign items"
                description={`${bill.title} · items only, before tax & tip`}
            />

            {bill.recipients.length === 0 ? (
                <div className="border-input flex flex-col items-center gap-2 rounded-xl border border-dashed px-6 py-10 text-center">
                    <p className="font-bold">Nobody's splitting this yet</p>
                    <p className="text-muted-foreground text-sm">
                        Add the people you ate with, then come back to assign
                        what each of them had.
                    </p>
                    <Button asChild variant="outline" className="mt-2">
                        <Link href={showBill(bill.id)}>Add people</Link>
                    </Button>
                </div>
            ) : (
                <div className="flex flex-col gap-3.5">
                    <div
                        role="group"
                        aria-label="Who are you assigning for?"
                        className="grid grid-cols-4 gap-2"
                    >
                        {bill.recipients.map((recipient) => {
                            const isActive = activeId === recipient.id;

                            return (
                                <button
                                    key={recipient.id}
                                    type="button"
                                    onClick={() => setActiveId(recipient.id)}
                                    aria-pressed={isActive}
                                    className={cn(
                                        'bg-card flex h-24 min-w-0 flex-col items-center justify-center gap-1 rounded-xl px-1 transition-shadow',
                                        isActive
                                            ? 'ring-foreground ring-2 ring-inset'
                                            : 'ring-border ring-1 ring-inset',
                                    )}
                                >
                                    <PersonAvatar
                                        name={recipient.name}
                                        size="md"
                                    />
                                    <span className="w-full truncate text-[13px] font-bold">
                                        {recipient.name}
                                    </span>
                                    <span className="text-muted-foreground font-mono text-xs">
                                        {formatMoney(
                                            totalFor(recipient.id),
                                            bill.currency,
                                        )}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex items-baseline justify-between">
                        <span className="text-[15px] font-extrabold">
                            Tap everything {activeName} had
                        </span>
                        <Link
                            href={showBill(bill.id)}
                            className="text-primary text-sm font-bold"
                        >
                            + Person
                        </Link>
                    </div>

                    <ul className="flex flex-col gap-2">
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
                                            'flex min-h-16 w-full items-center gap-3 rounded-xl px-3.5 py-2.5 text-left transition-colors',
                                            isActiveAssigned
                                                ? 'bg-success-soft/60 ring-primary ring-2 ring-inset'
                                                : 'bg-card ring-border ring-1 ring-inset',
                                        )}
                                    >
                                        {isActiveAssigned ? (
                                            <span className="bg-primary text-primary-foreground flex size-6 shrink-0 items-center justify-center rounded-full">
                                                <Check
                                                    className="size-3.5"
                                                    strokeWidth={3}
                                                />
                                            </span>
                                        ) : (
                                            <span className="ring-input size-6 shrink-0 rounded-full ring-2 ring-inset" />
                                        )}

                                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                                            <span className="truncate text-[15px] font-bold">
                                                {item.description}
                                                {item.quantity > 1 &&
                                                    ` ×${item.quantity}`}
                                            </span>
                                            <span className="flex items-center gap-1.5">
                                                {item.splits.length > 0 && (
                                                    <span className="flex gap-0.5">
                                                        {item.splits.map(
                                                            (split) => (
                                                                <PersonAvatar
                                                                    key={
                                                                        split.recipient_id
                                                                    }
                                                                    name={nameFor(
                                                                        split.recipient_id,
                                                                    )}
                                                                    size="xs"
                                                                />
                                                            ),
                                                        )}
                                                    </span>
                                                )}
                                                <span
                                                    className={cn(
                                                        'truncate text-xs font-semibold',
                                                        item.splits.length === 0
                                                            ? 'text-warning'
                                                            : 'text-muted-foreground',
                                                    )}
                                                >
                                                    {splitLabel(item)}
                                                </span>
                                            </span>
                                        </span>

                                        <span className="shrink-0 font-mono text-[15px] font-semibold">
                                            {formatMoney(
                                                item.total_cents,
                                                bill.currency,
                                            )}
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}

            <StickyFooter>
                {bill.recipients.length > 0 && (
                    <div
                        role="status"
                        className={cn(
                            'flex h-11 items-center justify-between rounded-lg px-3.5 text-sm font-bold',
                            unassignedCents > 0
                                ? 'bg-warning-soft text-warning-strong'
                                : 'bg-success-soft text-success-strong',
                        )}
                    >
                        <span>
                            {unassignedCents > 0
                                ? 'Still unclaimed'
                                : 'Everything’s claimed'}
                        </span>
                        <span className="font-mono font-semibold">
                            {formatMoney(
                                unassignedCents > 0
                                    ? unassignedCents
                                    : bill.subtotal_cents,
                                bill.currency,
                            )}
                        </span>
                    </div>
                )}
                <Button asChild size="lg">
                    <Link href={showBill(bill.id)}>Done</Link>
                </Button>
            </StickyFooter>
        </>
    );
}
