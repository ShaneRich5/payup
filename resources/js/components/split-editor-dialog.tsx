import { router } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PersonAvatar from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn, formatMoney } from '@/lib/utils';
import { update as updateSplits } from '@/routes/bills/items/splits';

export type SplitMode = 'even' | 'shares' | 'amounts';

export type EditableSplit = {
    recipient_id: string;
    amount_cents: number;
    shares: number | null;
};

export type EditableItem = {
    id: string;
    description: string;
    total_cents: number;
    splits: EditableSplit[];
};

export type SplitPerson = {
    id: string;
    name: string;
    is_self: boolean;
};

/** The mode an item's stored splits were made with. */
export function splitModeOf(item: EditableItem): SplitMode {
    if (item.splits.length === 0) {
        return 'even';
    }

    if (item.splits.some((split) => split.shares === null)) {
        return 'amounts';
    }

    return item.splits.every((split) => split.shares === 1) ? 'even' : 'shares';
}

/**
 * The same largest-remainder division the server stores (AllocateBillTotal),
 * so the preview shows exactly the cents a save will produce.
 */
function allocateByWeight(
    totalCents: number,
    weights: Record<string, number>,
): Record<string, number> {
    const ids = Object.keys(weights).filter((id) => weights[id] > 0);
    const totalWeight = ids.reduce((sum, id) => sum + weights[id], 0);

    if (totalWeight === 0) {
        return {};
    }

    const shares: Record<string, number> = {};
    const remainders: Record<string, number> = {};

    for (const id of ids) {
        const scaled = totalCents * weights[id];
        shares[id] = Math.floor(scaled / totalWeight);
        remainders[id] = scaled - shares[id] * totalWeight;
    }

    const leftover = totalCents - ids.reduce((sum, id) => sum + shares[id], 0);

    [...ids]
        .sort(
            (a, b) =>
                remainders[b] - remainders[a] || (a < b ? -1 : a > b ? 1 : 0),
        )
        .slice(0, leftover)
        .forEach((id) => {
            shares[id] += 1;
        });

    return shares;
}

function toCents(amount: string): number {
    const parsed = Number.parseFloat(amount);

    return Number.isFinite(parsed) ? Math.round(parsed * 100) : 0;
}

export default function SplitEditorDialog({
    billId,
    currency,
    item,
    people,
    open,
    onOpenChange,
}: {
    billId: string;
    currency: string;
    item: EditableItem;
    people: SplitPerson[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const stored = (id: string) =>
        item.splits.find((split) => split.recipient_id === id);

    const [mode, setMode] = useState<SplitMode>(splitModeOf(item));
    const [shares, setShares] = useState<Record<string, number>>(() =>
        Object.fromEntries(
            people.map((person) => [
                person.id,
                stored(person.id)?.shares ?? (stored(person.id) ? 1 : 0),
            ]),
        ),
    );
    const [amounts, setAmounts] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            people.map((person) => {
                const split = stored(person.id);

                return [
                    person.id,
                    split ? (split.amount_cents / 100).toFixed(2) : '',
                ];
            }),
        ),
    );
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    const weights =
        mode === 'even'
            ? Object.fromEntries(
                  people.map((person) => [
                      person.id,
                      shares[person.id] > 0 ? 1 : 0,
                  ]),
              )
            : shares;

    const preview =
        mode === 'amounts'
            ? Object.fromEntries(
                  people.map((person) => [
                      person.id,
                      toCents(amounts[person.id] ?? ''),
                  ]),
              )
            : allocateByWeight(item.total_cents, weights);

    const assignedCents = Object.values(preview).reduce(
        (sum, cents) => sum + cents,
        0,
    );
    const leftoverCents = item.total_cents - assignedCents;

    const setShare = (id: string, value: number) =>
        setShares((current) => ({
            ...current,
            [id]: Math.max(0, Math.min(99, value)),
        }));

    const save = () => {
        const payload =
            mode === 'even'
                ? {
                      mode,
                      recipient_ids: people
                          .filter((person) => shares[person.id] > 0)
                          .map((person) => person.id),
                  }
                : {
                      mode,
                      splits: people
                          .filter((person) =>
                              mode === 'shares'
                                  ? shares[person.id] > 0
                                  : toCents(amounts[person.id] ?? '') > 0,
                          )
                          .map((person) =>
                              mode === 'shares'
                                  ? {
                                        recipient_id: person.id,
                                        shares: shares[person.id],
                                    }
                                  : {
                                        recipient_id: person.id,
                                        amount: amounts[person.id],
                                    },
                          ),
                  };

        router.patch(updateSplits.url([billId, item.id]), payload, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setError(undefined);
                onOpenChange(false);
            },
            onError: (errors) => setError(Object.values(errors)[0]),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Split {item.description}</DialogTitle>
                    <DialogDescription>
                        {formatMoney(item.total_cents, currency)} — divide it
                        evenly, by shares, or type exact amounts.
                    </DialogDescription>
                </DialogHeader>

                <ToggleGroup
                    type="single"
                    variant="outline"
                    value={mode}
                    onValueChange={(value) => {
                        if (value) {
                            setMode(value as SplitMode);
                        }
                    }}
                    aria-label="How to split this item"
                    className="w-full"
                >
                    <ToggleGroupItem value="even" className="h-11 flex-1">
                        Evenly
                    </ToggleGroupItem>
                    <ToggleGroupItem value="shares" className="h-11 flex-1">
                        By shares
                    </ToggleGroupItem>
                    <ToggleGroupItem value="amounts" className="h-11 flex-1">
                        Amounts
                    </ToggleGroupItem>
                </ToggleGroup>

                <ul className="flex flex-col gap-2">
                    {people.map((person) => {
                        const name = person.is_self ? 'You' : person.name;
                        const isIn =
                            mode === 'amounts'
                                ? (preview[person.id] ?? 0) > 0
                                : weights[person.id] > 0;

                        return (
                            <li
                                key={person.id}
                                className="flex min-h-14 items-center gap-3 rounded-xl border px-3 py-2"
                            >
                                <PersonAvatar name={person.name} size="md" />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="truncate text-[15px] font-bold">
                                        {name}
                                    </span>
                                    {mode !== 'amounts' && (
                                        <span
                                            className={cn(
                                                'font-mono text-xs',
                                                isIn
                                                    ? 'text-foreground/80'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {isIn
                                                ? formatMoney(
                                                      preview[person.id] ?? 0,
                                                      currency,
                                                  )
                                                : 'Not on this item'}
                                        </span>
                                    )}
                                </span>

                                {mode === 'even' && (
                                    <Button
                                        type="button"
                                        variant={isIn ? 'default' : 'outline'}
                                        aria-pressed={isIn}
                                        className="h-11 min-w-20"
                                        onClick={() =>
                                            setShare(person.id, isIn ? 0 : 1)
                                        }
                                    >
                                        {isIn ? 'In' : 'Add'}
                                    </Button>
                                )}

                                {mode === 'shares' && (
                                    <span className="flex items-center gap-1">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            className="size-11"
                                            disabled={shares[person.id] === 0}
                                            onClick={() =>
                                                setShare(
                                                    person.id,
                                                    shares[person.id] - 1,
                                                )
                                            }
                                        >
                                            <Minus />
                                            <span className="sr-only">
                                                One fewer share for {name}
                                            </span>
                                        </Button>
                                        <span
                                            aria-live="polite"
                                            className="w-8 text-center font-mono text-[15px] font-semibold"
                                        >
                                            {shares[person.id]}
                                        </span>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            className="size-11"
                                            onClick={() =>
                                                setShare(
                                                    person.id,
                                                    shares[person.id] + 1,
                                                )
                                            }
                                        >
                                            <Plus />
                                            <span className="sr-only">
                                                One more share for {name}
                                            </span>
                                        </Button>
                                    </span>
                                )}

                                {mode === 'amounts' && (
                                    <span className="w-28">
                                        <Label
                                            htmlFor={`amount-${person.id}`}
                                            className="sr-only"
                                        >
                                            Amount for {name}
                                        </Label>
                                        <Input
                                            id={`amount-${person.id}`}
                                            inputMode="decimal"
                                            placeholder="0.00"
                                            className="h-11 text-right font-mono"
                                            value={amounts[person.id] ?? ''}
                                            onChange={(event) =>
                                                setAmounts((current) => ({
                                                    ...current,
                                                    [person.id]:
                                                        event.target.value,
                                                }))
                                            }
                                        />
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ul>

                <div
                    role="status"
                    className={cn(
                        'flex h-11 items-center justify-between rounded-lg px-3.5 text-sm font-bold',
                        leftoverCents < 0
                            ? 'bg-destructive/10 text-destructive'
                            : leftoverCents > 0
                              ? 'bg-warning-soft text-warning-strong'
                              : 'bg-success-soft text-success-strong',
                    )}
                >
                    <span>
                        {leftoverCents < 0
                            ? 'Over the item by'
                            : leftoverCents > 0
                              ? 'Left for you to cover'
                              : 'Every cent is covered'}
                    </span>
                    <span className="font-mono font-semibold">
                        {formatMoney(
                            leftoverCents === 0
                                ? item.total_cents
                                : Math.abs(leftoverCents),
                            currency,
                        )}
                    </span>
                </div>

                <InputError message={error} />

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        onClick={save}
                        disabled={processing || leftoverCents < 0}
                    >
                        Save split
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
