import { Head, Link } from '@inertiajs/react';
import { Plus, ScanLine } from 'lucide-react';
import type { OnboardingState } from '@/components/getting-started-checklist';
import GettingStartedChecklist from '@/components/getting-started-checklist';
import { formatMoney } from '@/lib/utils';
import { create, show } from '@/routes/bills';

type BillSummary = {
    id: string;
    title: string;
    occurred_on: string;
    currency: string;
    item_count: number;
    recipient_count: number;
    total_cents: number;
};

// Built from the parts rather than `new Date(iso)`, which reads a date-only
// string as UTC midnight and can land on the previous day.
function parseDate(iso: string): Date {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function formatDate(iso: string): string {
    return parseDate(iso).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
}

function isThisMonth(iso: string): boolean {
    const date = parseDate(iso);
    const now = new Date();

    return (
        date.getFullYear() === now.getFullYear() &&
        date.getMonth() === now.getMonth()
    );
}

/** Up to two letters from the bill's name, for its tile — "Osteria Nina" → "ON". */
function billMonogram(title: string): string {
    const words = title
        .trim()
        .split(/\s+/u)
        .filter((word) => /^[\p{L}\p{N}]/u.test(word));

    return words
        .slice(0, 2)
        .map((word) => Array.from(word)[0] ?? '')
        .join('')
        .toUpperCase();
}

function plural(count: number, singular: string, pluralForm: string): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

export default function BillsIndex({
    bills,
    onboarding,
}: {
    bills: BillSummary[];
    onboarding: OnboardingState;
}) {
    const thisMonth = bills.filter((bill) => isThisMonth(bill.occurred_on));
    // A quiet month would read as a bare $0.00, so fall back to everything.
    const heroBills = thisMonth.length > 0 ? thisMonth : bills;
    const heroTotal = heroBills.reduce(
        (total, bill) => total + bill.total_cents,
        0,
    );
    const heroPeople = heroBills.reduce(
        (total, bill) => total + bill.recipient_count,
        0,
    );
    const currency = bills[0]?.currency ?? 'USD';

    return (
        <>
            <Head title="Your bills" />

            <div className="flex flex-col gap-5">
                <section className="bg-ink text-ink-foreground flex flex-col gap-4.5 rounded-2xl p-5.5">
                    <div className="flex flex-col gap-1">
                        <span className="text-ink-muted text-[13px] font-semibold">
                            {thisMonth.length > 0
                                ? 'Split this month'
                                : 'Split so far'}
                        </span>
                        <span className="font-mono text-[40px] leading-tight font-semibold tracking-tight">
                            {formatMoney(heroTotal, currency)}
                        </span>
                        <span className="text-ink-muted text-[13px]">
                            {plural(heroBills.length, 'bill', 'bills')} ·{' '}
                            {plural(heroPeople, 'person', 'people')} splitting
                        </span>
                    </div>

                    <div className="grid grid-cols-2 gap-2.5">
                        <Link
                            href={create({ query: { scan: 1 } })}
                            className="bg-primary text-primary-foreground hover:bg-primary/90 flex h-12 items-center justify-center gap-2 rounded-lg text-[15px] font-bold transition-colors"
                        >
                            <ScanLine className="size-4.5" />
                            Scan receipt
                        </Link>
                        <Link
                            href={create()}
                            className="bg-ink-raised text-ink-foreground flex h-12 items-center justify-center gap-2 rounded-lg text-[15px] font-bold transition-opacity hover:opacity-90"
                        >
                            <Plus className="size-4.5" />
                            Enter manually
                        </Link>
                    </div>
                </section>

                <GettingStartedChecklist onboarding={onboarding} />

                <section className="flex flex-col gap-2.5">
                    <div className="flex items-baseline justify-between">
                        <h2 className="text-[17px] font-extrabold">Bills</h2>
                        {thisMonth.length > 0 && (
                            <span className="text-muted-foreground text-[13px]">
                                {thisMonth.length} this month
                            </span>
                        )}
                    </div>

                    {bills.length === 0 ? (
                        <div className="border-input flex flex-col items-center gap-1 rounded-xl border border-dashed px-6 py-10 text-center">
                            <p className="font-bold">Start a bill</p>
                            <p className="text-muted-foreground text-sm">
                                Scan a receipt or type one in, then pick who
                                had what.
                            </p>
                        </div>
                    ) : (
                        <ul className="bg-card divide-divider overflow-hidden rounded-xl border">
                            {bills.map((bill) => (
                                <li key={bill.id}>
                                    <Link
                                        href={show(bill.id)}
                                        prefetch
                                        className="hover:bg-accent/60 flex items-center gap-3 px-4 py-3.5 transition-colors"
                                    >
                                        <span className="bg-muted text-muted-foreground flex size-10 shrink-0 items-center justify-center rounded-lg text-[15px] font-extrabold">
                                            {billMonogram(bill.title)}
                                        </span>
                                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                                            <span className="flex items-baseline justify-between gap-2">
                                                <span className="truncate text-[15px] font-bold">
                                                    {bill.title}
                                                </span>
                                                <span className="shrink-0 font-mono text-[15px] font-semibold">
                                                    {formatMoney(
                                                        bill.total_cents,
                                                        bill.currency,
                                                    )}
                                                </span>
                                            </span>
                                            <span className="text-muted-foreground truncate text-[13px]">
                                                {formatDate(bill.occurred_on)} ·{' '}
                                                {plural(
                                                    bill.item_count,
                                                    'item',
                                                    'items',
                                                )}{' '}
                                                ·{' '}
                                                {plural(
                                                    bill.recipient_count,
                                                    'person',
                                                    'people',
                                                )}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
