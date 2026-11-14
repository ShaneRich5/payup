import { formatMoney } from '@/lib/utils';

export type PaymentRequestEventData = {
    id: string;
    type: string;
    label: string;
    actor: string;
    payment_method: string | null;
    amount_cents: number | null;
    occurred_at: string | null;
};

const timeFormat = new Intl.DateTimeFormat(undefined, {
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
});

function describe(
    event: PaymentRequestEventData,
    currency: string,
    providerLabels: Record<string, string>,
): string {
    return [
        event.label,
        event.amount_cents === null
            ? null
            : formatMoney(event.amount_cents, currency),
        event.payment_method === null
            ? null
            : (providerLabels[event.payment_method] ?? event.payment_method),
    ]
        .filter(Boolean)
        .join(' · ');
}

/**
 * The owner-only history of one request: sent, opened, reminded, paid. The
 * payer never sees this.
 */
export default function PaymentRequestActivity({
    events,
    currency,
    providerLabels,
}: {
    events: PaymentRequestEventData[];
    currency: string;
    providerLabels: Record<string, string>;
}) {
    if (events.length === 0) {
        return null;
    }

    return (
        <section aria-label="Activity" className="flex flex-col gap-2">
            <h3 className="text-muted-foreground text-xs font-bold tracking-wide uppercase">
                Activity
            </h3>
            <ol className="border-border flex flex-col gap-2 border-l pl-3">
                {events.map((event) => (
                    <li key={event.id} className="flex flex-col text-[13px]">
                        <span className="font-semibold">
                            {describe(event, currency, providerLabels)}
                        </span>
                        {event.occurred_at && (
                            <time
                                dateTime={event.occurred_at}
                                className="text-muted-foreground text-xs"
                            >
                                {timeFormat.format(new Date(event.occurred_at))}
                            </time>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}
