import { Form, Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ChevronRight,
    Lock,
    Pencil,
    Plus,
    Send,
    UserRound,
    Wallet,
    X,
} from 'lucide-react';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import type {
    PaymentRequestData,
    ProviderOption,
} from '@/components/payment-request-row';
import PaymentRequestRow from '@/components/payment-request-row';
import PersonAvatar from '@/components/person-avatar';
import ReceiptPhoto from '@/components/receipt-photo';
import { statusDotClass } from '@/components/status-pill';
import StickyFooter from '@/components/sticky-footer';
import TourButton from '@/components/tour-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBillTour } from '@/hooks/use-bill-tour';
import { cn, formatMoney } from '@/lib/utils';
import { dashboard } from '@/routes';
import { edit } from '@/routes/bills';
import { index as paymentMethodsIndex } from '@/routes/payment-methods';
import { store as sendPaymentRequests } from '@/routes/bills/payment-requests';
import {
    destroy as removeRecipient,
    store as addRecipient,
    storeSelf as addMe,
} from '@/routes/bills/recipients';
import { index as billSplits } from '@/routes/bills/splits';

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
    is_self: boolean;
    is_reachable: boolean;
    allocated_cents: number;
    share_cents: number;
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
    is_locked: boolean;
    receipt_url: string | null;
    can_send_requests: boolean;
    owner_has_payment_methods: boolean;
    unassigned_cents: number;
    items: BillItem[];
    modifiers: BillModifier[];
    recipients: BillRecipient[];
    payment_requests: PaymentRequestData[];
};

const statusOrder = [
    'paid',
    'partially_paid',
    'reported_paid',
    'viewed',
    'sent',
] as const;

const statusCountLabel: Record<(typeof statusOrder)[number], string> = {
    paid: 'paid',
    partially_paid: 'part paid',
    reported_paid: 'say they paid',
    viewed: 'viewed',
    sent: 'sent',
};

// Built from the parts rather than `new Date(iso)`, which reads a date-only
// string as UTC midnight and can land on the previous day.
function formatDate(iso: string): string {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function signedMoney(cents: number, currency: string): string {
    return `${cents >= 0 ? '+' : '−'}${formatMoney(Math.abs(cents), currency)}`;
}

// A percentage modifier shows the rate it was entered as alongside the money
// it came to, so a 20% gratuity doesn't read as an unexplained $18.00.
function modifierDetail(modifier: BillModifier): string {
    const sign = modifier.operation === 'subtract' ? '−' : '+';
    const stage =
        modifier.stage_applied_to === 'pre_total'
            ? 'before tax'
            : 'after the total';

    return modifier.calculation_type === 'percentage'
        ? `${sign}${modifier.value}% · ${stage}`
        : stage;
}

function TotalsRow({
    label,
    detail,
    amount,
    isDiscount = false,
}: {
    label: string;
    detail?: string;
    amount: string;
    isDiscount?: boolean;
}) {
    return (
        <div className="flex items-center justify-between gap-4 py-2 text-sm">
            <dt className="flex min-w-0 flex-col gap-0.5">
                <span className="text-foreground/80 truncate">{label}</span>
                {detail && (
                    <span className="text-muted-foreground text-xs">
                        {detail}
                    </span>
                )}
            </dt>
            <dd
                className={cn(
                    'shrink-0 font-mono font-medium',
                    isDiscount && 'text-success',
                )}
            >
                {amount}
            </dd>
        </div>
    );
}

export default function ShowBill({
    bill,
    providers,
    is_first_bill: isFirstBill,
}: {
    bill: BillDetail;
    providers: ProviderOption[];
    is_first_bill: boolean;
}) {
    const preTotalModifiers = bill.modifiers.filter(
        (modifier) => modifier.stage_applied_to === 'pre_total',
    );
    const postTotalModifiers = bill.modifiers.filter(
        (modifier) => modifier.stage_applied_to === 'post_total',
    );

    const ownerIsOnBill = bill.recipients.some(
        (recipient) => recipient.is_self,
    );

    const activeRequests = bill.payment_requests.filter(
        (request) => request.status !== 'cancelled',
    );
    const requestedCents = activeRequests.reduce(
        (total, request) => total + request.amount_cents,
        0,
    );
    const collectedCents = activeRequests.reduce(
        (total, request) => total + request.paid_cents,
        0,
    );
    const collectedPercent =
        requestedCents > 0
            ? Math.round((collectedCents / requestedCents) * 100)
            : 0;

    const statusCounts = statusOrder
        .map((status) => ({
            status,
            count: activeRequests.filter((request) => request.status === status)
                .length,
        }))
        .filter(({ count }) => count > 0);

    // Without a payment method the page already says what to do first, so the
    // sending tip waits until the button it points at is there.
    const nextTour = !bill.can_send_requests
        ? 'bill'
        : bill.owner_has_payment_methods
          ? 'send'
          : null;
    const startTour = useBillTour(
        isFirstBill && !bill.is_locked ? nextTour : null,
    );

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

            <PageHeader
                backHref={dashboard()}
                backLabel="Back to bills"
                action={
                    bill.is_locked ? undefined : (
                        <div className="flex items-center gap-1">
                            <TourButton onClick={() => startTour('bill')} />
                            <Button
                                asChild
                                variant="outline"
                                className="rounded-full px-4"
                            >
                                <Link href={edit(bill.id)}>Edit bill</Link>
                            </Button>
                        </div>
                    )
                }
            />

            <div className="flex flex-col gap-4">
                <section className="flex items-start justify-between gap-3 px-0.5">
                    <div className="flex min-w-0 flex-col gap-1">
                        <span className="text-muted-foreground text-[13px] font-semibold">
                            {formatDate(bill.occurred_on)}
                        </span>
                        <h1 className="text-[26px] leading-tight font-extrabold tracking-tight">
                            {bill.title}
                        </h1>
                        <span className="font-mono text-[34px] leading-tight font-semibold tracking-tight">
                            {formatMoney(bill.total_cents, bill.currency)}
                        </span>
                    </div>
                    {bill.receipt_url && (
                        <ReceiptPhoto src={bill.receipt_url} />
                    )}
                </section>

                {bill.can_send_requests &&
                    !bill.owner_has_payment_methods && (
                        <div
                            role="status"
                            className="bg-warning-soft flex items-start gap-2.5 rounded-lg px-3.5 py-3"
                        >
                            <Wallet className="mt-0.5 size-5 shrink-0" />
                            <span className="flex flex-col gap-0.5">
                                <span className="text-sm font-bold">
                                    Add how people pay you first
                                </span>
                                <span className="text-muted-foreground text-[13px]">
                                    Each request links to your payment methods.
                                    Without one, there&apos;s nothing to tap.{' '}
                                    <Link
                                        href={paymentMethodsIndex()}
                                        className="text-foreground font-semibold underline underline-offset-2"
                                    >
                                        Add a payment method
                                    </Link>
                                </span>
                            </span>
                        </div>
                    )}

                {bill.is_locked && (
                    <div
                        role="status"
                        className="bg-muted flex items-start gap-2.5 rounded-lg px-3.5 py-3"
                    >
                        <Lock className="text-muted-foreground mt-0.5 size-5 shrink-0" />
                        <span className="flex flex-col gap-0.5">
                            <span className="text-sm font-bold">
                                Locked while requests are out
                            </span>
                            <span className="text-muted-foreground text-[13px]">
                                People are paying against these amounts. Cancel
                                the requests to make changes.
                            </span>
                        </span>
                    </div>
                )}

                {activeRequests.length > 0 && (
                    <a
                        href="#requests"
                        className="bg-card hover:bg-accent/60 flex items-center gap-3 rounded-xl border px-3.5 py-3 transition-colors"
                    >
                        <span className="flex flex-1 flex-col gap-1.5">
                            <span className="text-sm font-bold">
                                {activeRequests.length}{' '}
                                {activeRequests.length === 1
                                    ? 'request'
                                    : 'requests'}{' '}
                                sent
                            </span>
                            <span className="text-foreground/80 flex flex-wrap gap-3 text-[13px]">
                                {statusCounts.map(({ status, count }) => (
                                    <span
                                        key={status}
                                        className="flex items-center gap-1.5"
                                    >
                                        <span
                                            className={cn(
                                                'size-2 rounded-full',
                                                statusDotClass[status],
                                            )}
                                        />
                                        {count} {statusCountLabel[status]}
                                    </span>
                                ))}
                            </span>
                        </span>
                        <ChevronRight className="text-muted-foreground size-5" />
                    </a>
                )}

                <section className="bg-card flex flex-col rounded-xl border">
                    <div className="flex items-center justify-between px-4 pt-3.5 pb-1.5">
                        <h2 className="text-[15px] font-extrabold">Items</h2>
                        <span className="text-muted-foreground text-[13px]">
                            {bill.items.length}{' '}
                            {bill.items.length === 1 ? 'item' : 'items'}
                            {bill.recipients.length > 0 &&
                                (bill.unassigned_cents === 0
                                    ? ' · all claimed'
                                    : ' · some unclaimed')}
                        </span>
                    </div>

                    <ul>
                        {bill.items.map((item) => (
                            <li
                                key={item.id}
                                className="border-divider flex items-start gap-2.5 border-t px-4 py-3"
                            >
                                <div className="flex min-w-0 flex-1 flex-col gap-1">
                                    <span className="truncate text-[15px] font-semibold">
                                        {item.description}
                                        {item.quantity > 1 &&
                                            ` ×${item.quantity}`}
                                    </span>
                                    {item.quantity > 1 && (
                                        <span className="text-muted-foreground font-mono text-xs">
                                            {item.quantity} ×{' '}
                                            {formatMoney(
                                                item.unit_price_cents,
                                                bill.currency,
                                            )}
                                        </span>
                                    )}
                                    {item.modifiers.map((modifier) => (
                                        <span
                                            key={modifier.id}
                                            className="text-muted-foreground flex items-baseline gap-2 text-[13px]"
                                        >
                                            <span className="truncate">
                                                {modifier.amount_cents >= 0
                                                    ? '+'
                                                    : '−'}{' '}
                                                {modifier.description}
                                            </span>
                                            <span className="shrink-0 font-mono">
                                                {signedMoney(
                                                    modifier.amount_cents,
                                                    bill.currency,
                                                )}
                                            </span>
                                        </span>
                                    ))}
                                </div>
                                <span className="shrink-0 font-mono text-[15px] font-semibold">
                                    {formatMoney(
                                        item.total_cents,
                                        bill.currency,
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>

                    {!bill.is_locked && (
                        <Link
                            href={edit(bill.id)}
                            className="border-divider text-primary hover:bg-accent/60 flex h-12 items-center justify-center gap-1.5 rounded-b-xl border-t text-sm font-bold transition-colors"
                        >
                            <Pencil className="size-4" />
                            Edit items
                        </Link>
                    )}
                </section>

                <section className="bg-card flex flex-col rounded-xl border px-4 pt-1.5 pb-3.5">
                    <dl>
                        <TotalsRow
                            label="Items"
                            amount={formatMoney(
                                bill.subtotal_cents,
                                bill.currency,
                            )}
                        />
                        {preTotalModifiers.map((modifier) => (
                            <TotalsRow
                                key={modifier.id}
                                label={modifier.name}
                                detail={modifierDetail(modifier)}
                                amount={signedMoney(
                                    modifier.amount_cents,
                                    bill.currency,
                                )}
                                isDiscount={modifier.amount_cents < 0}
                            />
                        ))}
                        <TotalsRow
                            label="Tax"
                            amount={formatMoney(bill.tax_cents, bill.currency)}
                        />
                        <TotalsRow
                            label="Tip"
                            amount={formatMoney(bill.tip_cents, bill.currency)}
                        />
                        {postTotalModifiers.map((modifier) => (
                            <TotalsRow
                                key={modifier.id}
                                label={modifier.name}
                                detail={modifierDetail(modifier)}
                                amount={signedMoney(
                                    modifier.amount_cents,
                                    bill.currency,
                                )}
                                isDiscount={modifier.amount_cents < 0}
                            />
                        ))}
                    </dl>
                    {!bill.is_locked && (
                        <Link
                            href={edit(bill.id)}
                            className="text-primary flex h-10 items-center self-start text-sm font-bold"
                        >
                            + Add fee or discount
                        </Link>
                    )}
                    <div className="flex justify-between border-t border-dashed pt-3 text-base font-extrabold">
                        <span>Total</span>
                        <span className="font-mono">
                            {formatMoney(bill.total_cents, bill.currency)}
                        </span>
                    </div>
                </section>

                <section className="mt-4 flex flex-col gap-2.5">
                    <div className="flex flex-col gap-0.5 px-0.5">
                        <h2 className="text-[17px] font-extrabold">
                            Splitting between
                        </h2>
                        <p className="text-muted-foreground text-[13px]">
                            People you add are saved for your next bill.
                        </p>
                    </div>

                    {bill.recipients.length > 0 &&
                        bill.unassigned_cents > 0 && (
                            <div
                                role="status"
                                className="bg-warning-soft flex items-start gap-2.5 rounded-lg px-3.5 py-3"
                            >
                                <AlertTriangle className="text-warning mt-0.5 size-5 shrink-0" />
                                <span className="flex flex-col gap-0.5">
                                    <span className="text-warning-strong text-sm font-bold">
                                        {formatMoney(
                                            bill.unassigned_cents,
                                            bill.currency,
                                        )}{' '}
                                        still unclaimed
                                    </span>
                                    <span className="text-warning-strong/80 text-[13px]">
                                        Items nobody's assigned to — you're
                                        covering those.
                                    </span>
                                </span>
                            </div>
                        )}

                    <div
                        data-tour="people"
                        className="bg-card overflow-hidden rounded-xl border"
                    >
                        {bill.recipients.length === 0 ? (
                            <p className="text-muted-foreground px-4 py-4 text-sm">
                                Nobody on this bill yet. Add who you're
                                splitting with.
                            </p>
                        ) : (
                            <ul>
                                {bill.recipients.map((recipient, index) => (
                                    <li
                                        key={recipient.id}
                                        className={cn(
                                            'flex items-center gap-3 py-2.5 pr-2 pl-4',
                                            index > 0 &&
                                                'border-divider border-t',
                                        )}
                                    >
                                        <PersonAvatar name={recipient.name} />
                                        <span className="flex min-w-0 flex-1 flex-col">
                                            <span className="truncate text-[15px] font-bold">
                                                {recipient.is_self
                                                    ? 'You'
                                                    : recipient.name}
                                            </span>
                                            <span className="text-muted-foreground text-[13px]">
                                                {recipient.is_self
                                                    ? recipient.allocated_cents >
                                                      0
                                                        ? 'Your share, incl. tax & tip · not requested'
                                                        : 'Nothing assigned to you yet'
                                                    : [
                                                          recipient.allocated_cents >
                                                          0
                                                              ? 'Has items'
                                                              : 'Nothing assigned yet',
                                                          !recipient.is_reachable &&
                                                              'link only',
                                                      ]
                                                          .filter(Boolean)
                                                          .join(' · ')}
                                            </span>
                                        </span>
                                        <span className="font-mono text-[15px] font-semibold">
                                            {formatMoney(
                                                recipient.is_self
                                                    ? recipient.share_cents
                                                    : recipient.allocated_cents,
                                                bill.currency,
                                            )}
                                        </span>
                                        {!bill.is_locked && (
                                            <Link
                                                href={removeRecipient([
                                                    bill.id,
                                                    recipient.id,
                                                ])}
                                                as="button"
                                                preserveScroll
                                                className="text-muted-foreground hover:bg-accent flex size-11 items-center justify-center rounded-full transition-colors"
                                            >
                                                <X className="size-4" />
                                                <span className="sr-only">
                                                    {recipient.is_self
                                                        ? 'Take yourself off this bill'
                                                        : `Remove ${recipient.name} from this bill`}
                                                </span>
                                            </Link>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}

                        {!bill.is_locked && !ownerIsOnBill && (
                            <Link
                                href={addMe(bill.id)}
                                as="button"
                                preserveScroll
                                className="border-divider text-primary hover:bg-accent/60 flex h-12 w-full items-center justify-center gap-1.5 border-t text-sm font-bold transition-colors"
                            >
                                <UserRound className="size-4" />
                                Add me — I'm splitting this too
                            </Link>
                        )}

                        {!bill.is_locked && (
                            <Form
                                {...addRecipient.form(bill.id)}
                                options={{ preserveScroll: true }}
                                resetOnSuccess
                                className="border-divider bg-background/50 grid gap-2 border-t p-3 sm:grid-cols-[1fr_1fr_auto]"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-1">
                                            <Label
                                                htmlFor="name"
                                                className="sr-only"
                                            >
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
                                            <Label
                                                htmlFor="phone"
                                                className="sr-only"
                                            >
                                                Phone
                                            </Label>
                                            <Input
                                                id="phone"
                                                name="phone"
                                                type="tel"
                                                placeholder="Phone (optional)"
                                            />
                                            <InputError
                                                message={errors.phone}
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            <Plus />
                                            Add person
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                    </div>
                </section>

                <section
                    id="requests"
                    className="mt-4 flex scroll-mt-6 flex-col gap-2.5"
                >
                    <div className="flex flex-col gap-0.5 px-0.5">
                        <h2 className="text-[17px] font-extrabold">Requests</h2>
                        <p className="text-muted-foreground text-[13px]">
                            Everyone's asked for their items plus their share of
                            tax, tip and fees.
                        </p>
                    </div>

                    {activeRequests.length > 0 && (
                        <div className="bg-ink text-ink-foreground flex flex-col gap-3 rounded-2xl p-4.5">
                            <div className="flex items-baseline justify-between">
                                <span className="text-ink-muted text-[13px] font-semibold">
                                    Collected
                                </span>
                                <span className="text-ink-muted text-[13px]">
                                    of{' '}
                                    <span className="font-mono">
                                        {formatMoney(
                                            requestedCents,
                                            bill.currency,
                                        )}
                                    </span>{' '}
                                    requested
                                </span>
                            </div>
                            <span className="font-mono text-[32px] leading-tight font-semibold tracking-tight">
                                {formatMoney(collectedCents, bill.currency)}
                            </span>
                            <div
                                role="img"
                                aria-label={`${collectedPercent} percent collected`}
                                className="bg-ink-raised flex h-2 overflow-hidden rounded-full"
                            >
                                <span
                                    className="bg-success-bright"
                                    style={{ width: `${collectedPercent}%` }}
                                />
                            </div>
                        </div>
                    )}

                    {bill.payment_requests.length === 0 ? (
                        <p className="text-muted-foreground border-input rounded-xl border border-dashed px-4 py-4 text-sm">
                            {bill.recipients.length === 0
                                ? 'Add someone above before sending requests.'
                                : 'No requests sent yet. Assign items first, then send.'}
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-2.5">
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
                </section>
            </div>

            <StickyFooter className="grid grid-cols-2 gap-2.5">
                {bill.recipients.length > 0 ? (
                    <Button
                        asChild
                        variant="outline"
                        size="lg"
                        data-tour="assign"
                    >
                        <Link href={billSplits(bill.id)}>Assign items</Link>
                    </Button>
                ) : (
                    <Button
                        variant="outline"
                        size="lg"
                        data-tour="assign"
                        disabled
                    >
                        Assign items
                    </Button>
                )}
                {bill.can_send_requests &&
                !bill.owner_has_payment_methods ? (
                    <Button asChild size="lg">
                        <Link href={paymentMethodsIndex()}>
                            <Wallet />
                            Add payment method
                        </Link>
                    </Button>
                ) : bill.can_send_requests ? (
                    <Button size="lg" data-tour="send" onClick={sendRequests}>
                        <Send />
                        {activeRequests.length === 0
                            ? 'Send requests'
                            : 'Send the rest'}
                    </Button>
                ) : (
                    <Button
                        asChild
                        size="lg"
                        disabled={bill.payment_requests.length === 0}
                    >
                        <a href="#requests">Requests</a>
                    </Button>
                )}
            </StickyFooter>
        </>
    );
}
