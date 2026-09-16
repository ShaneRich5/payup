import { Form, Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Send, SplitIcon, X } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type {
    PaymentRequestData,
    ProviderOption,
} from '@/components/payment-request-row';
import PaymentRequestRow from '@/components/payment-request-row';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/utils';
import { edit } from '@/routes/bills';
import { index as billSplits } from '@/routes/bills/splits';
import {
    destroy as removeRecipient,
    store as addRecipient,
} from '@/routes/bills/recipients';
import { store as sendPaymentRequests } from '@/routes/bills/payment-requests';

type BillItemModifier = {
    id: string;
    description: string;
    amount_cents: number;
};

type BillItem = {
    id: string;
    description: string;
    quantity: number;
    unit_price_cents: number;
    total_cents: number;
    modifiers: BillItemModifier[];
};

type BillModifier = {
    id: string;
    name: string;
    calculation_type: 'fixed' | 'percentage';
    operation: 'add' | 'subtract';
    stage_applied_to: 'pre_total' | 'post_total';
    value: string;
    amount_cents: number;
};

type BillRecipient = {
    id: string;
    name: string;
    is_reachable: boolean;
    allocated_cents: number;
};

type BillDetail = {
    id: string;
    title: string;
    occurred_on: string;
    currency: string;
    subtotal_cents: number;
    pre_total_cents: number;
    tax_cents: number;
    tip_cents: number;
    total_cents: number;
    unassigned_cents: number;
    items: BillItem[];
    modifiers: BillModifier[];
    recipients: BillRecipient[];
    payment_requests: PaymentRequestData[];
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

// A percentage modifier shows the rate it was entered as alongside the money
// it came to, so a 20% gratuity doesn't read as an unexplained $18.00.
function modifierLabel(modifier: BillModifier): string {
    return modifier.calculation_type === 'percentage'
        ? `${modifier.name} (${modifier.value}%)`
        : modifier.name;
}

function ModifierLines({
    modifiers,
    currency,
}: {
    modifiers: BillModifier[];
    currency: string;
}) {
    return modifiers.map((modifier) => (
        <div
            key={modifier.id}
            className="flex items-baseline justify-between gap-4"
        >
            <dt className="text-muted-foreground truncate">
                {modifierLabel(modifier)}
            </dt>
            <dd className="shrink-0 tabular-nums">
                {modifier.amount_cents >= 0 && '+'}
                {formatMoney(modifier.amount_cents, currency)}
            </dd>
        </div>
    ));
}

export default function ShowBill({
    bill,
    providers,
}: {
    bill: BillDetail;
    providers: ProviderOption[];
}) {
    const preTotalModifiers = bill.modifiers.filter(
        (modifier) => modifier.stage_applied_to === 'pre_total',
    );
    const postTotalModifiers = bill.modifiers.filter(
        (modifier) => modifier.stage_applied_to === 'post_total',
    );

    const hasUnrequestedRecipients =
        bill.recipients.length > bill.payment_requests.length;

    const sendRequests = () => {
        router.post(
            sendPaymentRequests.url(bill.id),
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title={bill.title} />

            <div className="flex items-start justify-between gap-4">
                <Heading
                    title={bill.title}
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
                {bill.items.map((item) => (
                    <li key={item.id} className="py-3">
                        <div className="flex items-baseline justify-between gap-4">
                            <div className="min-w-0">
                                <p className="truncate">{item.description}</p>
                                {item.quantity > 1 && (
                                    <p className="text-muted-foreground text-sm tabular-nums">
                                        {item.quantity} ×{' '}
                                        {formatMoney(
                                            item.unit_price_cents,
                                            bill.currency,
                                        )}
                                    </p>
                                )}
                            </div>
                            <span className="shrink-0 tabular-nums">
                                {formatMoney(item.total_cents, bill.currency)}
                            </span>
                        </div>

                        {item.modifiers.length > 0 && (
                            <ul className="border-border mt-1 space-y-0.5 border-l-2 pl-3">
                                {item.modifiers.map((modifier) => (
                                    <li
                                        key={modifier.id}
                                        className="text-muted-foreground flex items-baseline justify-between gap-4 text-sm"
                                    >
                                        <span className="truncate">
                                            {modifier.description}
                                        </span>
                                        <span className="shrink-0 tabular-nums">
                                            {modifier.amount_cents >= 0 && '+'}
                                            {formatMoney(
                                                modifier.amount_cents,
                                                bill.currency,
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </li>
                ))}
            </ul>

            <dl className="border-border mt-4 space-y-2 border-t pt-4 text-sm">
                <div className="flex items-baseline justify-between gap-4">
                    <dt className="text-muted-foreground">Subtotal</dt>
                    <dd className="tabular-nums">
                        {formatMoney(bill.subtotal_cents, bill.currency)}
                    </dd>
                </div>
                <ModifierLines
                    modifiers={preTotalModifiers}
                    currency={bill.currency}
                />

                {preTotalModifiers.length > 0 && (
                    <div className="flex items-baseline justify-between gap-4">
                        <dt className="text-muted-foreground">
                            Adjusted subtotal
                        </dt>
                        <dd className="tabular-nums">
                            {formatMoney(bill.pre_total_cents, bill.currency)}
                        </dd>
                    </div>
                )}

                <div className="flex items-baseline justify-between gap-4">
                    <dt className="text-muted-foreground">Tax</dt>
                    <dd className="tabular-nums">
                        {formatMoney(bill.tax_cents, bill.currency)}
                    </dd>
                </div>
                <div className="flex items-baseline justify-between gap-4">
                    <dt className="text-muted-foreground">Tip</dt>
                    <dd className="tabular-nums">
                        {formatMoney(bill.tip_cents, bill.currency)}
                    </dd>
                </div>
                <ModifierLines
                    modifiers={postTotalModifiers}
                    currency={bill.currency}
                />

                <div className="flex items-baseline justify-between gap-4 text-base font-medium">
                    <dt>Total</dt>
                    <dd className="tabular-nums">
                        {formatMoney(bill.total_cents, bill.currency)}
                    </dd>
                </div>
            </dl>

            <section className="mt-10 space-y-4">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h2 className="text-base font-medium">
                            Splitting between
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            People you add here are saved, so you can reuse them
                            on your next bill.
                        </p>
                    </div>
                    {bill.recipients.length > 0 && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={billSplits(bill.id)}>
                                <SplitIcon />
                                Assign items
                            </Link>
                        </Button>
                    )}
                </div>

                {bill.recipients.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        Nobody on this bill yet.
                    </p>
                ) : (
                    <>
                        <ul className="flex flex-wrap gap-2">
                            {bill.recipients.map((recipient) => (
                                <li key={recipient.id}>
                                    <span className="bg-muted flex items-center gap-1 rounded-full py-1 pr-1 pl-3 text-sm">
                                        {recipient.name}
                                        <span className="tabular-nums">
                                            {formatMoney(
                                                recipient.allocated_cents,
                                                bill.currency,
                                            )}
                                        </span>
                                        {!recipient.is_reachable && (
                                            <span
                                                className="text-muted-foreground text-xs"
                                                title="No email or phone saved"
                                            >
                                                (link only)
                                            </span>
                                        )}
                                        <Link
                                            href={removeRecipient([
                                                bill.id,
                                                recipient.id,
                                            ])}
                                            as="button"
                                            preserveScroll
                                            className="hover:bg-background rounded-full p-1"
                                        >
                                            <X className="size-3.5" />
                                            <span className="sr-only">
                                                Remove {recipient.name} from
                                                this bill
                                            </span>
                                        </Link>
                                    </span>
                                </li>
                            ))}
                        </ul>

                        {bill.unassigned_cents > 0 && (
                            <p className="text-muted-foreground text-sm">
                                {formatMoney(
                                    bill.unassigned_cents,
                                    bill.currency,
                                )}{' '}
                                of items isn't assigned to anyone — you're
                                covering that.
                            </p>
                        )}
                    </>
                )}

                <Form
                    {...addRecipient.form(bill.id)}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid max-w-lg gap-2 sm:grid-cols-[1fr_1fr_auto]"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1">
                                <Label htmlFor="name" className="sr-only">
                                    Name
                                </Label>
                                <Input
                                    id="name"
                                    name="name"
                                    placeholder="Add someone"
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="phone" className="sr-only">
                                    Phone
                                </Label>
                                <Input
                                    id="phone"
                                    name="phone"
                                    type="tel"
                                    placeholder="Phone (optional)"
                                />
                                <InputError message={errors.phone} />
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

            <section className="mt-10 space-y-4">
                <div>
                    <h2 className="text-base font-medium">Payment requests</h2>
                    <p className="text-muted-foreground text-sm">
                        Everyone is asked for what they were assigned, plus
                        their share of tax, tip, and any fees. People with
                        nothing assigned yet are skipped.
                    </p>
                </div>

                {bill.payment_requests.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        No requests sent yet.
                    </p>
                ) : (
                    <ul className="space-y-2">
                        {bill.payment_requests.map((request) => (
                            <PaymentRequestRow
                                key={request.id}
                                request={request}
                                currency={bill.currency}
                                providers={providers}
                            />
                        ))}
                    </ul>
                )}

                {bill.recipients.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        Add someone above before sending requests.
                    </p>
                ) : (
                    hasUnrequestedRecipients && (
                        <Button size="sm" onClick={sendRequests}>
                            <Send />
                            {bill.payment_requests.length === 0
                                ? 'Send payment requests'
                                : 'Send remaining requests'}
                        </Button>
                    )
                )}
            </section>
        </>
    );
}
