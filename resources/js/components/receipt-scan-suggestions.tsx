import { ScanLine } from 'lucide-react';
import type { BillFormSuggestion } from '@/components/bill-form';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/utils';

type Props = {
    suggestion: BillFormSuggestion;
    onReplace: () => void;
    onAppend: () => void;
    onDismiss: () => void;
};

function toCents(amount: string): number {
    const cents = Math.round(Number(amount) * 100);

    return Number.isFinite(cents) ? cents : 0;
}

/**
 * What a rescan read, laid out for comparison before anything in the form
 * changes. Nothing is applied until the owner picks what to do with it, and
 * nothing is saved until they save the form.
 */
export default function ReceiptScanSuggestions({
    suggestion,
    onReplace,
    onAppend,
    onDismiss,
}: Props) {
    const lineCount = suggestion.items.length;

    return (
        <section
            aria-labelledby="receipt-suggestions-heading"
            className="bg-card flex flex-col gap-3 rounded-xl border p-4"
        >
            <div className="flex items-start gap-2.5">
                <ScanLine
                    className="text-primary mt-0.5 size-5 shrink-0"
                    aria-hidden="true"
                />
                <div className="flex flex-col gap-0.5">
                    <h2
                        id="receipt-suggestions-heading"
                        className="text-sm font-bold"
                    >
                        The rescan read {lineCount}{' '}
                        {lineCount === 1 ? 'line' : 'lines'}
                    </h2>
                    <p className="text-muted-foreground text-[13px]">
                        Your items below haven't changed. Choose what to do with
                        these.
                    </p>
                </div>
            </div>

            {lineCount > 0 && (
                <ul className="divide-divider flex flex-col divide-y rounded-lg border text-sm">
                    {suggestion.items.map((item, index) => (
                        <li
                            key={index}
                            className="flex justify-between gap-3 px-3 py-2"
                        >
                            <span className="min-w-0 truncate">
                                {item.description || 'Unnamed item'}
                            </span>
                            <span className="text-muted-foreground shrink-0 font-mono tabular-nums">
                                {item.quantity} ×{' '}
                                {formatMoney(toCents(item.unit_price))}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {(suggestion.tax || suggestion.tip) && (
                <p className="text-muted-foreground text-[13px]">
                    {suggestion.tax &&
                        `Tax ${formatMoney(toCents(suggestion.tax))}`}
                    {suggestion.tax && suggestion.tip && ' · '}
                    {suggestion.tip &&
                        `Tip ${formatMoney(toCents(suggestion.tip))}`}
                </p>
            )}

            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    onClick={onReplace}
                    disabled={lineCount === 0}
                >
                    Replace my items
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={onAppend}
                    disabled={lineCount === 0}
                >
                    Add as new lines
                </Button>
                <Button type="button" variant="ghost" onClick={onDismiss}>
                    Keep mine
                </Button>
            </div>
        </section>
    );
}
