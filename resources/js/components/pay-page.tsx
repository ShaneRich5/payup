import { Link } from '@inertiajs/react';
import { Check, ChevronDown, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { useId } from 'react';
import AppLogo from '@/components/app-logo';
import type { PayableMethod } from '@/components/payable-method-list';
import { PayableMethodList } from '@/components/payable-method-list';
import { useInitials } from '@/hooks/use-initials';
import { cn, formatMoney } from '@/lib/utils';
import { home } from '@/routes';

/** What one payer's amount is made of — their items plus a slice of extras. */
export type PayBreakdown = {
    items: { description: string; amount_cents: number; is_shared: boolean }[];
    extras: { amount_cents: number; label: string } | null;
};

/** The faint wave pattern behind the payer's page. Decorative only. */
function PayWaves() {
    const patternId = useId();

    return (
        <svg
            aria-hidden="true"
            className="text-pay-wave pointer-events-none absolute inset-0 size-full"
        >
            <defs>
                <pattern
                    id={patternId}
                    width="130"
                    height="36"
                    patternUnits="userSpaceOnUse"
                >
                    <path
                        d="M0 26 C 21 6, 44 6, 65 26 S 109 46, 130 26"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.5"
                    />
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill={`url(#${patternId})`} />
        </svg>
    );
}

/**
 * The frame around everything a payer sees: no account, no app chrome, just
 * the Payup mark on top, a tinted ground, and a short reassurance at the
 * bottom.
 */
export function PayPageShell({ children }: { children: ReactNode }) {
    return (
        <div className="bg-pay-ground text-foreground relative flex min-h-svh flex-col overflow-hidden">
            <PayWaves />
            <header className="relative flex items-center justify-center gap-1.5 px-5 pt-5 pb-1">
                <AppLogo size="small" />
            </header>
            <main className="relative mx-auto flex w-full max-w-md flex-1 flex-col px-4 pt-4 pb-2">
                {children}
            </main>
            <footer className="text-muted-foreground relative px-5 pt-4 pb-6 text-center text-xs">
                No account needed ·{' '}
                <Link href={home()} className="text-primary font-semibold">
                    What is Payup?
                </Link>
            </footer>
        </div>
    );
}

/**
 * The payer's card: a bordered panel with a soft offset shadow and an
 * optional strip naming who is asking and what for.
 */
export function PayCard({
    heading,
    className,
    children,
}: {
    heading?: string | null;
    className?: string;
    children: ReactNode;
}) {
    return (
        <article
            className={cn(
                'bg-card border-primary overflow-hidden rounded-2xl border-2 shadow-[4px_4px_0_var(--pay-shadow)]',
                className,
            )}
        >
            {heading && (
                <div className="border-primary/20 text-primary dark:text-success-bright truncate border-b-2 px-4 py-3 text-center text-sm font-bold">
                    {heading}
                </div>
            )}
            <div className="flex flex-col gap-5 px-4 pt-5 pb-4">{children}</div>
        </article>
    );
}

function OwnerAvatar({ name }: { name: string }) {
    const getInitials = useInitials();

    return (
        <span
            aria-hidden="true"
            className="bg-success-soft text-success-strong ring-primary flex size-16 shrink-0 items-center justify-center rounded-full text-[22px] font-extrabold ring-2"
        >
            {getInitials(name)}
        </span>
    );
}

/** "Carbonara + a share of Tiramisu, plus tax & tip" */
function summarize(breakdown: PayBreakdown): string | null {
    if (breakdown.items.length === 0) {
        return null;
    }

    const names = breakdown.items.map((item) =>
        item.is_shared ? `a share of ${item.description}` : item.description,
    );

    const listed =
        names.length > 2
            ? `${names.slice(0, 2).join(' + ')} + ${names.length - 2} more`
            : names.join(' + ');

    const { extras } = breakdown;

    if (!extras) {
        return listed;
    }

    const label = extras.label.toLowerCase();

    return extras.amount_cents > 0
        ? `${listed}, plus ${label}`
        : `${listed}, less ${label}`;
}

function PayBreakdownDetails({
    breakdown,
    amountCents,
    currency,
}: {
    breakdown: PayBreakdown;
    amountCents: number;
    currency: string;
}) {
    const summary = summarize(breakdown);

    if (!summary) {
        return null;
    }

    return (
        <div className="flex w-full flex-col items-center gap-1">
            <p className="text-muted-foreground text-sm">{summary}</p>
            <details className="group w-full">
                <summary className="text-primary dark:text-success-bright mx-auto flex min-h-11 w-fit cursor-pointer list-none items-center gap-1 rounded-lg px-2 text-sm font-bold [&::-webkit-details-marker]:hidden">
                    See what's included
                    <ChevronDown
                        aria-hidden="true"
                        className="size-4 transition-transform group-open:rotate-180"
                    />
                </summary>
                <dl className="bg-muted/60 mt-1 flex flex-col gap-2 rounded-xl p-3.5 text-left text-sm">
                    {breakdown.items.map((item, index) => (
                        <div
                            key={`${item.description}-${index}`}
                            className="flex items-baseline justify-between gap-4"
                        >
                            <dt className="min-w-0">
                                {item.description}
                                {item.is_shared && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · your share
                                    </span>
                                )}
                            </dt>
                            <dd className="font-mono">
                                {formatMoney(item.amount_cents, currency)}
                            </dd>
                        </div>
                    ))}
                    {breakdown.extras && (
                        <div className="flex items-baseline justify-between gap-4">
                            <dt className="text-muted-foreground">
                                {breakdown.extras.label}
                            </dt>
                            <dd className="font-mono">
                                {formatMoney(
                                    breakdown.extras.amount_cents,
                                    currency,
                                )}
                            </dd>
                        </div>
                    )}
                    <div className="border-border flex items-baseline justify-between gap-4 border-t pt-2 font-bold">
                        <dt>Your total</dt>
                        <dd className="font-mono">
                            {formatMoney(amountCents, currency)}
                        </dd>
                    </div>
                </dl>
            </details>
        </div>
    );
}

export function PayAmountHeader({
    ownerName,
    amountCents,
    currency = 'USD',
    description,
    status = 'open',
    breakdown,
}: {
    ownerName: string;
    amountCents: number;
    currency?: string;
    description?: string | null;
    status?: 'open' | 'paid' | 'cancelled';
    breakdown?: PayBreakdown | null;
}) {
    if (status === 'cancelled') {
        return (
            <section className="flex flex-col items-center gap-2 py-2 text-center">
                <span className="bg-muted text-muted-foreground flex size-14 items-center justify-center rounded-full">
                    <X className="size-6" aria-hidden="true" />
                </span>
                <p className="text-lg font-extrabold">
                    This request was cancelled
                </p>
                <p className="text-muted-foreground text-[15px]">
                    Check with {ownerName} if you're not sure what's owed.
                </p>
            </section>
        );
    }

    return (
        <section className="flex flex-col items-center gap-2 text-center">
            {status === 'paid' ? (
                <span className="bg-primary text-primary-foreground flex size-16 items-center justify-center rounded-full">
                    <Check
                        className="size-8"
                        strokeWidth={2.6}
                        aria-hidden="true"
                    />
                </span>
            ) : (
                <OwnerAvatar name={ownerName} />
            )}
            <span className="text-foreground/80 text-[15px]">
                {status === 'paid'
                    ? `You paid ${ownerName}`
                    : `${ownerName} is asking you for`}
            </span>
            <span className="text-primary dark:text-success-bright font-mono text-5xl leading-none font-semibold tracking-tighter">
                {formatMoney(amountCents, currency)}
            </span>
            {breakdown ? (
                <PayBreakdownDetails
                    breakdown={breakdown}
                    amountCents={amountCents}
                    currency={currency}
                />
            ) : (
                description && (
                    <span className="text-muted-foreground text-sm">
                        {description}
                    </span>
                )
            )}
            {status === 'paid' && (
                <span className="bg-success-soft text-success-strong mt-1 inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-bold">
                    <Check className="size-3.5" aria-hidden="true" />
                    Marked as paid
                </span>
            )}
        </section>
    );
}

export function PayMethodsSection({
    ownerName,
    methods,
    amountCents,
    note,
    emptyMessage,
}: {
    ownerName: string;
    methods: PayableMethod[];
    amountCents: number;
    note?: string;
    emptyMessage?: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-2.5">
            <h2 className="text-[15px] font-extrabold">Pay {ownerName} with</h2>
            {methods.length === 0 ? (
                <p className="text-muted-foreground border-input rounded-xl border border-dashed p-4 text-center text-sm">
                    {emptyMessage ??
                        `${ownerName} hasn't added a payment method yet.`}
                </p>
            ) : (
                <PayableMethodList
                    methods={methods}
                    amountCents={amountCents}
                    note={note}
                />
            )}
            <p className="text-muted-foreground mt-1 text-center text-xs">
                Payup never touches your money. You pay in the app you already
                use.
            </p>
        </section>
    );
}
