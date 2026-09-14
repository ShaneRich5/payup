import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/utils';
import { create, show } from '@/routes/bills';

type BillSummary = {
    id: string;
    merchant_name: string;
    occurred_on: string;
    currency: string;
    item_count: number;
    participant_count: number;
    subtotal_cents: number;
};

// Built from the parts rather than `new Date(iso)`, which reads a date-only
// string as UTC midnight and can land on the previous day.
function formatDate(iso: string): string {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

export default function BillsIndex({ bills }: { bills: BillSummary[] }) {
    return (
        <>
            <Head title="Your bills" />

            <div className="flex items-start justify-between gap-4">
                <Heading
                    title="Your bills"
                    description="Split a restaurant bill and see how everyone can pay you back."
                />
                <Button asChild size="sm">
                    <Link href={create()}>
                        <Plus />
                        New bill
                    </Link>
                </Button>
            </div>

            {bills.length === 0 ? (
                <div className="border-border rounded-lg border border-dashed p-8 text-center">
                    <p className="text-muted-foreground text-sm">
                        No bills yet.
                    </p>
                    <Button asChild variant="link" size="sm">
                        <Link href={create()}>Enter your first bill</Link>
                    </Button>
                </div>
            ) : (
                <ul className="divide-border divide-y">
                    {bills.map((bill) => (
                        <li key={bill.id}>
                            <Link
                                href={show(bill.id)}
                                className="hover:bg-accent -mx-2 flex items-baseline justify-between gap-4 rounded-md px-2 py-3 transition-colors"
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {bill.merchant_name}
                                    </span>
                                    <span className="text-muted-foreground block text-sm">
                                        {formatDate(bill.occurred_on)} ·{' '}
                                        {bill.item_count}{' '}
                                        {bill.item_count === 1
                                            ? 'item'
                                            : 'items'}{' '}
                                        · {bill.participant_count}{' '}
                                        {bill.participant_count === 1
                                            ? 'person'
                                            : 'people'}
                                    </span>
                                </span>
                                <span className="shrink-0 font-medium tabular-nums">
                                    {formatMoney(
                                        bill.subtotal_cents,
                                        bill.currency,
                                    )}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
