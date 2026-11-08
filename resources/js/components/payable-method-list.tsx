import { ArrowUpRight } from 'lucide-react';
import { buildPaymentLink } from '@/lib/payment-links';
import { cn } from '@/lib/utils';

export type PayableMethod = {
    id: string;
    provider: string;
    provider_label: string;
    handle: string;
    label: string | null;
    is_default: boolean;
};

const providerMonograms: Record<string, string> = {
    venmo: 'V',
    cash_app: '$',
    paypal_me: 'P',
    zelle: 'Z',
};

/** The one-character tile a provider gets wherever it's listed. */
export function providerMonogram(provider: string, label: string): string {
    return providerMonograms[provider] ?? Array.from(label)[0] ?? '?';
}

/**
 * The payment-method list shown to a payer, on both the payment-methods
 * preview and the (private or public) request pages. Where a provider has a
 * working deep link (see lib/payment-links.ts), the row opens it directly —
 * amount and note pre-filled — instead of just displaying the handle.
 */
export function PayableMethodList({
    methods,
    amountCents,
    note,
}: {
    methods: PayableMethod[];
    amountCents: number;
    note?: string;
}) {
    const sorted = [...methods].sort(
        (a, b) => Number(b.is_default) - Number(a.is_default),
    );

    return (
        <ul className="flex flex-col gap-2.5">
            {sorted.map((method) => {
                const url = buildPaymentLink(
                    method.provider,
                    method.handle,
                    amountCents,
                    note,
                );

                const content = (
                    <>
                        <span className="bg-muted flex size-11 shrink-0 items-center justify-center rounded-lg text-base font-extrabold">
                            {providerMonogram(
                                method.provider,
                                method.provider_label,
                            )}
                        </span>
                        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span className="flex items-center gap-2">
                                <span className="text-base font-extrabold">
                                    {method.provider_label}
                                </span>
                                {method.is_default && (
                                    <span className="bg-success-soft text-success-strong rounded-full px-2 py-0.5 text-[11px] font-extrabold tracking-wide uppercase">
                                        Preferred
                                    </span>
                                )}
                            </span>
                            <span className="text-muted-foreground truncate text-[13px]">
                                {method.handle}
                                {method.label && ` · ${method.label}`}
                                {url && ' · amount filled in'}
                            </span>
                        </span>
                        {url && <ArrowUpRight className="size-5 shrink-0" />}
                    </>
                );

                const rowClassName = cn(
                    'bg-card flex min-h-18 items-center gap-3.5 rounded-xl px-3.5 py-3',
                    method.is_default
                        ? 'ring-primary ring-2 ring-inset'
                        : 'ring-input ring-1 ring-inset',
                );

                return (
                    <li key={method.id}>
                        {url ? (
                            <a
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={cn(
                                    rowClassName,
                                    'hover:bg-accent/50 transition-colors',
                                )}
                            >
                                {content}
                            </a>
                        ) : (
                            <div className={rowClassName}>{content}</div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
