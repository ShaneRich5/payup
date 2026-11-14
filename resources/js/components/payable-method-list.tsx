import { ArrowUpRight, Check, Copy } from 'lucide-react';
import { useClipboard } from '@/hooks/use-clipboard';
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

/**
 * Each provider's badge colour, so a payer spots the app they use before
 * reading the name. Colour stays on the small badge only; the rows themselves
 * are neutral, with the preferred method outlined in the brand colour.
 */
const providerBadgeClasses: Record<string, string> = {
    venmo: 'bg-[#0A72C9] text-white',
    cash_app: 'bg-[#06803F] text-white',
    paypal_me: 'bg-[#172C70] text-white dark:bg-[#3657B8]',
    zelle: 'bg-[#6D1ED4] text-white',
};

/** The one-character tile a provider gets wherever it's listed. */
export function providerMonogram(provider: string, label: string): string {
    return providerMonograms[provider] ?? Array.from(label)[0] ?? '?';
}

/**
 * The payment-method list shown to a payer, on both the payment-methods
 * preview and the (private or public) request pages. Where a provider has a
 * working deep link (see lib/payment-links.ts), the row opens it directly —
 * amount and note pre-filled. Where it has none (Zelle, Other, or a handle
 * that can't be linked safely), the row copies the handle instead.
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
    const [copiedText, copy] = useClipboard();

    const sorted = [...methods].sort(
        (a, b) => Number(b.is_default) - Number(a.is_default),
    );

    return (
        <>
            <ul className="flex flex-col gap-2.5">
                {sorted.map((method) => {
                    const url = buildPaymentLink(
                        method.provider,
                        method.handle,
                        amountCents,
                        note,
                    );
                    const isCopied = !url && copiedText === method.handle;

                    const hint = url
                        ? 'amount filled in'
                        : isCopied
                          ? 'copied'
                          : 'tap to copy';

                    const content = (
                        <>
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'flex size-9 shrink-0 items-center justify-center rounded-full text-[15px] font-extrabold',
                                    providerBadgeClasses[method.provider] ??
                                        'bg-ink text-ink-foreground',
                                )}
                            >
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
                                        <span className="border-primary text-primary dark:text-success-bright rounded-full border-[1.5px] px-2 py-px text-[10px] font-extrabold tracking-wide uppercase">
                                            Preferred
                                        </span>
                                    )}
                                </span>
                                <span className="text-muted-foreground truncate text-[13px]">
                                    {method.handle}
                                    {method.label && ` · ${method.label}`}
                                    {` · ${hint}`}
                                </span>
                            </span>
                            {url ? (
                                <ArrowUpRight
                                    aria-hidden="true"
                                    className="size-5 shrink-0"
                                />
                            ) : isCopied ? (
                                <Check
                                    aria-hidden="true"
                                    className="text-primary dark:text-success-bright size-5 shrink-0"
                                />
                            ) : (
                                <Copy
                                    aria-hidden="true"
                                    className="size-5 shrink-0"
                                />
                            )}
                        </>
                    );

                    const rowClassName = cn(
                        'bg-card hover:bg-accent/50 flex min-h-15 w-full items-center gap-3 rounded-xl border-2 px-3.5 py-2.5 text-left transition-colors',
                        method.is_default ? 'border-primary' : 'border-input',
                    );

                    return (
                        <li key={method.id}>
                            {url ? (
                                <a
                                    href={url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={rowClassName}
                                >
                                    {content}
                                </a>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => copy(method.handle)}
                                    className={rowClassName}
                                >
                                    {content}
                                </button>
                            )}
                        </li>
                    );
                })}
            </ul>
            <p aria-live="polite" className="sr-only">
                {copiedText ? `Copied ${copiedText}` : ''}
            </p>
        </>
    );
}
