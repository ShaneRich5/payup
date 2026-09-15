import { ExternalLink } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { buildPaymentLink } from '@/lib/payment-links';

export type PayableMethod = {
    id: string;
    provider: string;
    provider_label: string;
    handle: string;
    label: string | null;
    is_default: boolean;
};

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
        <ul className="border-border divide-border overflow-hidden rounded-lg border">
            {sorted.map((method) => {
                const url = buildPaymentLink(
                    method.provider,
                    method.handle,
                    amountCents,
                    note,
                );

                const content = (
                    <>
                        <div className="min-w-0">
                            <div className="flex items-center gap-2">
                                <p className="font-medium">
                                    {method.provider_label}
                                </p>
                                {method.is_default && (
                                    <Badge variant="secondary">Default</Badge>
                                )}
                            </div>
                            <p className="text-muted-foreground truncate text-sm">
                                {method.handle}
                                {method.label && ` · ${method.label}`}
                            </p>
                        </div>
                        {url && (
                            <ExternalLink className="text-muted-foreground size-4 shrink-0" />
                        )}
                    </>
                );

                const rowClassName =
                    'flex items-center justify-between gap-4 border-b px-4 py-3 last:border-b-0';

                return (
                    <li key={method.id}>
                        {url ? (
                            <a
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={`${rowClassName} hover:bg-accent transition-colors`}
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
