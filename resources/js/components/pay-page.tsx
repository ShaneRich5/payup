import { Link } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import type { ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import type { PayableMethod } from '@/components/payable-method-list';
import { PayableMethodList } from '@/components/payable-method-list';
import PersonAvatar from '@/components/person-avatar';
import { formatMoney } from '@/lib/utils';
import { home } from '@/routes';

/**
 * The frame around everything a payer sees: no account, no app chrome, just
 * the Payup mark on top and a short reassurance at the bottom.
 */
export function PayPageShell({ children }: { children: ReactNode }) {
    return (
        <div className="bg-card text-foreground flex min-h-svh flex-col">
            <header className="flex items-center justify-center gap-1.5 px-5 pt-5 pb-1">
                <AppLogo size="small" />
            </header>
            <main className="mx-auto flex w-full max-w-md flex-1 flex-col gap-5 px-5 pt-4">
                {children}
            </main>
            <footer className="text-muted-foreground px-5 pt-3.5 pb-6 text-center text-xs">
                No account needed ·{' '}
                <Link href={home()} className="text-primary font-semibold">
                    What is Payup?
                </Link>
            </footer>
        </div>
    );
}

export function PayAmountHeader({
    ownerName,
    amountCents,
    currency = 'USD',
    description,
    status = 'open',
}: {
    ownerName: string;
    amountCents: number;
    currency?: string;
    description?: string | null;
    status?: 'open' | 'paid' | 'cancelled';
}) {
    if (status === 'cancelled') {
        return (
            <section className="flex flex-col items-center gap-2 py-2 text-center">
                <span className="bg-muted text-muted-foreground flex size-14 items-center justify-center rounded-full">
                    <X className="size-6" />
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
        <section className="flex flex-col items-center gap-2 py-2 text-center">
            {status === 'paid' ? (
                <span className="bg-primary text-primary-foreground flex size-14 items-center justify-center rounded-full">
                    <Check className="size-7" strokeWidth={2.6} />
                </span>
            ) : (
                <PersonAvatar name={ownerName} size="xl" isOwner />
            )}
            <span className="text-foreground/80 text-[15px]">
                {status === 'paid'
                    ? `You paid ${ownerName}`
                    : `${ownerName} is asking you for`}
            </span>
            <span className="font-mono text-5xl leading-none font-semibold tracking-tighter">
                {formatMoney(amountCents, currency)}
            </span>
            {description && (
                <span className="text-[15px] font-bold">{description}</span>
            )}
            {status === 'paid' && (
                <span className="bg-success-soft text-success-strong mt-1 rounded-full px-3 py-1 text-xs font-bold">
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
