import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import type {
    PaymentRequestData,
    ProviderOption,
} from '@/components/payment-request-row';
import PaymentRequestRow from '@/components/payment-request-row';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn, formatMoney } from '@/lib/utils';
import { show as billShow } from '@/routes/bills';
import { index } from '@/routes/payment-requests';

type Filter = 'outstanding' | 'settled' | 'all';

type RequestRow = PaymentRequestData & {
    currency: string;
    bill: { id: string; title: string; occurred_on: string };
};

type Totals = {
    outstanding_count: number;
    outstanding_cents: number;
    received_cents: number;
    by_status: Record<string, number>;
};

type Props = {
    filter: Filter;
    recipientId: string | null;
    requests: {
        data: RequestRow[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    people: { id: string; name: string }[];
    totals: Totals | null;
    providers: ProviderOption[];
};

const filters: { value: Filter; label: string }[] = [
    { value: 'outstanding', label: 'Outstanding' },
    { value: 'settled', label: 'Settled' },
    { value: 'all', label: 'All' },
];

const ALL_PEOPLE = 'everyone';

const dateFormat = new Intl.DateTimeFormat(undefined, {
    month: 'short',
    day: 'numeric',
});

export default function PaymentRequestsIndex({
    filter,
    recipientId,
    requests,
    people,
    totals,
    providers,
}: Props) {
    const query = (next: { filter?: Filter; recipient?: string | null }) => {
        const recipient =
            next.recipient === undefined ? recipientId : next.recipient;

        return {
            filter: next.filter ?? filter,
            ...(recipient ? { recipient } : {}),
        };
    };

    return (
        <>
            <Head title="Requests" />

            <div className="flex flex-col gap-4">
                <Heading
                    title="Requests"
                    description="Everything you've asked for, across every bill"
                />

                {totals && (
                    <dl className="bg-card grid grid-cols-2 gap-3 rounded-xl border px-4 py-3.5">
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-muted-foreground text-[13px] font-semibold">
                                Still out ({totals.outstanding_count})
                            </dt>
                            <dd className="font-mono text-lg font-semibold">
                                {formatMoney(totals.outstanding_cents)}
                            </dd>
                        </div>
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-muted-foreground text-[13px] font-semibold">
                                Received
                            </dt>
                            <dd className="font-mono text-lg font-semibold">
                                {formatMoney(totals.received_cents)}
                            </dd>
                        </div>
                    </dl>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    <nav
                        aria-label="Filter requests"
                        className="bg-muted flex rounded-full p-1"
                    >
                        {filters.map((option) => (
                            <Link
                                key={option.value}
                                href={index({
                                    query: query({ filter: option.value }),
                                })}
                                preserveState
                                aria-current={
                                    option.value === filter ? 'page' : undefined
                                }
                                className={cn(
                                    'min-h-9 rounded-full px-3.5 py-1.5 text-[13px] font-bold transition-colors',
                                    option.value === filter
                                        ? 'bg-background text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {option.label}
                            </Link>
                        ))}
                    </nav>

                    {people.length > 0 && (
                        <Select
                            value={recipientId ?? ALL_PEOPLE}
                            onValueChange={(value) =>
                                router.get(
                                    index.url({
                                        query: query({
                                            recipient:
                                                value === ALL_PEOPLE
                                                    ? null
                                                    : value,
                                        }),
                                    }),
                                    {},
                                    { preserveState: true },
                                )
                            }
                        >
                            <SelectTrigger
                                className="w-auto min-w-36"
                                aria-label="Filter by person"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL_PEOPLE}>
                                    Everyone
                                </SelectItem>
                                {people.map((person) => (
                                    <SelectItem key={person.id} value={person.id}>
                                        {person.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>

                {requests.data.length === 0 ? (
                    <p className="text-muted-foreground border-input rounded-xl border border-dashed px-4 py-6 text-center text-sm">
                        {filter === 'outstanding'
                            ? 'Nothing outstanding. Everyone is square.'
                            : 'No requests here yet. Send some from a bill.'}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2.5">
                        {requests.data.map((request) => (
                            <PaymentRequestRow
                                key={request.id}
                                request={request}
                                currency={request.currency}
                                providers={providers}
                                context={`${request.bill.title} · ${dateFormat.format(new Date(`${request.bill.occurred_on}T00:00:00`))}`}
                                billHref={billShow.url(request.bill.id)}
                            />
                        ))}
                    </ul>
                )}

                {requests.last_page > 1 && (
                    <nav
                        aria-label="Pages"
                        className="flex items-center justify-between gap-2"
                    >
                        <Button
                            asChild={requests.prev_page_url !== null}
                            variant="outline"
                            disabled={requests.prev_page_url === null}
                        >
                            {requests.prev_page_url ? (
                                <Link href={requests.prev_page_url} preserveScroll>
                                    Newer
                                </Link>
                            ) : (
                                <span>Newer</span>
                            )}
                        </Button>
                        <span className="text-muted-foreground text-[13px]">
                            Page {requests.current_page} of {requests.last_page}
                        </span>
                        <Button
                            asChild={requests.next_page_url !== null}
                            variant="outline"
                            disabled={requests.next_page_url === null}
                        >
                            {requests.next_page_url ? (
                                <Link href={requests.next_page_url} preserveScroll>
                                    Older
                                </Link>
                            ) : (
                                <span>Older</span>
                            )}
                        </Button>
                    </nav>
                )}
            </div>
        </>
    );
}
