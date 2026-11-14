import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import PaymentRequestActivity from '@/components/payment-request-activity';
import type { PaymentRequestEventData } from '@/components/payment-request-activity';
import PersonAvatar from '@/components/person-avatar';
import StatusPill from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn, formatMoney } from '@/lib/utils';
import { cancel, dismissReport, markPaid } from '@/routes/payment-requests';

export type PaymentRequestData = {
    id: string;
    recipient_name: string;
    amount_cents: number;
    status: string;
    status_label: string;
    url: string;
    reported_payment_method: string | null;
    events: PaymentRequestEventData[];
};

export type ProviderOption = { value: string; label: string };

const statusLine: Record<string, string> = {
    sent: 'Sent · not opened yet',
    viewed: 'Opened their link',
    reported_paid: 'Says they paid · check it came through',
    paid: 'Marked paid',
    cancelled: 'Request cancelled',
};

export default function PaymentRequestRow({
    request,
    currency,
    providers,
}: {
    request: PaymentRequestData;
    currency: string;
    providers: ProviderOption[];
}) {
    const [copiedText, copy] = useClipboard();
    const [isOpen, setIsOpen] = useState(false);
    const [method, setMethod] = useState('');
    const isCopied = copiedText === request.url;
    const isSettled =
        request.status === 'paid' || request.status === 'cancelled';

    const markAsPaid = () => {
        router.post(
            markPaid.url(request.id),
            method ? { payment_method: method } : {},
            { preserveScroll: true },
        );
    };

    const cancelRequest = () => {
        router.post(cancel.url(request.id), {}, { preserveScroll: true });
    };

    const isReported = request.status === 'reported_paid';
    const reportedLabel = providers.find(
        (provider) => provider.value === request.reported_payment_method,
    )?.label;

    const confirmReport = () => {
        router.post(
            markPaid.url(request.id),
            request.reported_payment_method
                ? { payment_method: request.reported_payment_method }
                : {},
            { preserveScroll: true },
        );
    };

    const dismissPaymentReport = () => {
        router.post(dismissReport.url(request.id), {}, { preserveScroll: true });
    };

    return (
        <li
            className={cn(
                'bg-card overflow-hidden rounded-xl border',
                request.status === 'cancelled' && 'opacity-70',
            )}
        >
            <button
                type="button"
                onClick={() => setIsOpen((open) => !open)}
                aria-expanded={isOpen}
                className="flex w-full items-center gap-3 px-4 py-3.5 text-left"
            >
                <PersonAvatar name={request.recipient_name} />
                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="truncate text-[15px] font-bold">
                        {request.recipient_name}
                    </span>
                    <span className="text-muted-foreground truncate text-[13px]">
                        {statusLine[request.status] ?? request.status_label}
                    </span>
                </span>
                <span className="flex flex-col items-end gap-1.5">
                    <span className="font-mono text-[15px] font-semibold">
                        {formatMoney(request.amount_cents, currency)}
                    </span>
                    <StatusPill
                        status={request.status}
                        label={request.status_label}
                    />
                </span>
            </button>

            {isOpen && (
                <div className="flex flex-col gap-3 px-4 pb-4">
                    {isReported && (
                        <div className="bg-info-soft text-info-strong flex flex-col gap-2.5 rounded-lg px-3 py-3 text-[13px] font-semibold">
                            <p>
                                {request.recipient_name} says they paid
                                {reportedLabel ? ` with ${reportedLabel}` : ''}.
                                Did it come through?
                            </p>
                            <div className="grid grid-cols-2 gap-2">
                                <Button
                                    type="button"
                                    className="text-[13px]"
                                    onClick={confirmReport}
                                >
                                    <Check />
                                    Yes, it's paid
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="text-[13px]"
                                    onClick={dismissPaymentReport}
                                >
                                    Not yet
                                </Button>
                            </div>
                        </div>
                    )}

                    {!isSettled && !isReported && (
                        <Select value={method} onValueChange={setMethod}>
                            <SelectTrigger
                                className="w-full"
                                aria-label="How they paid"
                            >
                                <SelectValue placeholder="Paid how? (optional)" />
                            </SelectTrigger>
                            <SelectContent>
                                {providers.map((provider) => (
                                    <SelectItem
                                        key={provider.value}
                                        value={provider.value}
                                    >
                                        {provider.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}

                    <div
                        className={cn(
                            'grid gap-2',
                            isSettled ? 'grid-cols-2' : 'grid-cols-3',
                        )}
                    >
                        <Button
                            type="button"
                            variant={isSettled ? 'outline' : 'default'}
                            className="px-2 text-[13px]"
                            onClick={() => copy(request.url)}
                        >
                            {isCopied ? <Check /> : <Copy />}
                            {isCopied ? 'Copied' : 'Copy link'}
                        </Button>
                        <Button
                            asChild
                            variant="outline"
                            className="px-2 text-[13px]"
                        >
                            <a
                                href={request.url}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <ExternalLink />
                                Their page
                            </a>
                        </Button>
                        {!isSettled && (
                            <Button
                                type="button"
                                variant="outline"
                                className="px-2 text-[13px]"
                                onClick={markAsPaid}
                            >
                                Mark paid
                            </Button>
                        )}
                    </div>

                    <PaymentRequestActivity
                        events={request.events}
                        providerLabels={Object.fromEntries(
                            providers.map((provider) => [
                                provider.value,
                                provider.label,
                            ]),
                        )}
                    />

                    {!isSettled && (
                        <button
                            type="button"
                            onClick={cancelRequest}
                            className="text-muted-foreground hover:text-destructive self-center text-[13px] font-semibold transition-colors"
                        >
                            Cancel this request
                        </button>
                    )}
                </div>
            )}
        </li>
    );
}
