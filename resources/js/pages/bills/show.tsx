import { Form, Head, Link } from '@inertiajs/react';
import { Pencil, Plus, X } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/utils';
import { edit } from '@/routes/bills';
import {
    destroy as removeParticipant,
    store as addParticipant,
} from '@/routes/bills/participants';

type BillLineItem = {
    id: number;
    name: string;
    quantity: number;
    unit_price_cents: number;
    total_cents: number;
};

type BillParticipant = {
    id: number;
    display_name: string;
    is_guest: boolean;
};

type BillDetail = {
    id: number;
    merchant_name: string;
    occurred_on: string;
    currency: string;
    subtotal_cents: number;
    line_items: BillLineItem[];
    participants: BillParticipant[];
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

            <section className="mt-10 space-y-4">
                <div>
                    <h2 className="text-base font-medium">Splitting between</h2>
                    <p className="text-muted-foreground text-sm">
                        Add everyone who was at the table. Guests do not need an
                        account.
                    </p>
                </div>

                {bill.participants.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        Nobody on this bill yet.
                    </p>
                ) : (
                    <ul className="flex flex-wrap gap-2">
                        {bill.participants.map((participant) => (
                            <li key={participant.id}>
                                <span className="bg-muted flex items-center gap-1 rounded-full py-1 pr-1 pl-3 text-sm">
                                    {participant.display_name}
                                    {!participant.is_guest && (
                                        <span className="text-muted-foreground text-xs">
                                            (you)
                                        </span>
                                    )}
                                    <Link
                                        href={removeParticipant([
                                            bill.id,
                                            participant.id,
                                        ])}
                                        as="button"
                                        preserveScroll
                                        className="hover:bg-background rounded-full p-1"
                                    >
                                        <X className="size-3.5" />
                                        <span className="sr-only">
                                            Remove {participant.display_name}
                                        </span>
                                    </Link>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}

                <Form
                    {...addParticipant.form(bill.id)}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="flex max-w-sm items-start gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid flex-1 gap-1">
                                <Label
                                    htmlFor="display_name"
                                    className="sr-only"
                                >
                                    Name
                                </Label>
                                <Input
                                    id="display_name"
                                    name="display_name"
                                    placeholder="Add someone"
                                    required
                                />
                                <InputError message={errors.display_name} />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                            >
                                <Plus />
                                Add
                            </Button>
                        </>
                    )}
                </Form>
            </section>

            <p className="text-muted-foreground mt-10 text-sm">
                Assigning items to people comes next.
            </p>
        </>
    );
}
