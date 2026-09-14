import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/utils';
import { edit } from '@/routes/bills';

type BillLineItem = {
    id: number;
    name: string;
    quantity: number;
    unit_price_cents: number;
    total_cents: number;
};

type BillDetail = {
    id: number;
    merchant_name: string;
    occurred_on: string;
    currency: string;
    subtotal_cents: number;
    line_items: BillLineItem[];
};

// Built from the parts rather than `new Date(iso)`, which reads a date-only
// string as UTC midnight and can land on the previous day.
function formatDate(iso: string): string {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

export default function ShowBill({ bill }: { bill: BillDetail }) {
    return (
        <>
            <Head title={bill.merchant_name} />

            <div className="flex items-start justify-between gap-4">
                <Heading
                    title={bill.merchant_name}
                    description={formatDate(bill.occurred_on)}
                />
                <Button asChild size="sm" variant="outline">
                    <Link href={edit(bill.id)}>
                        <Pencil />
                        Edit
                    </Link>
                </Button>
            </div>

            <ul className="divide-border divide-y">
                {bill.line_items.map((lineItem) => (
                    <li
                        key={lineItem.id}
                        className="flex items-baseline justify-between gap-4 py-3"
                    >
                        <div className="min-w-0">
                            <p className="truncate">{lineItem.name}</p>
                            {lineItem.quantity > 1 && (
                                <p className="text-muted-foreground text-sm tabular-nums">
                                    {lineItem.quantity} ×{' '}
                                    {formatMoney(
                                        lineItem.unit_price_cents,
                                        bill.currency,
                                    )}
                                </p>
                            )}
                        </div>
                        <span className="shrink-0 tabular-nums">
                            {formatMoney(lineItem.total_cents, bill.currency)}
                        </span>
                    </li>
                ))}
            </ul>

            <div className="mt-4 flex items-baseline justify-between gap-4 font-medium">
                <span>Subtotal</span>
                <span className="tabular-nums">
                    {formatMoney(bill.subtotal_cents, bill.currency)}
                </span>
            </div>

            <p className="text-muted-foreground mt-8 text-sm">
                Splitting this between people comes next.
            </p>
        </>
    );
}
