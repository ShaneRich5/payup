import { router } from '@inertiajs/react';
import { Check, Copy, X } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatMoney } from '@/lib/utils';
import { cancel, markPaid } from '@/routes/payment-requests';

export type PaymentRequestData = {
    id: string;
    recipient_name: string;
    amount_cents: number;
    status: string;
    status_label: string;
    url: string;
};

export type ProviderOption = { value: string; label: string };

const statusVariant: Record<string, 'secondary' | 'outline'> = {
    sent: 'secondary',
    viewed: 'secondary',
    paid: 'secondary',
    cancelled: 'outline',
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

    return (
        <li className="border-border space-y-3 rounded-md border p-3">
            <div className="flex items-baseline justify-between gap-4">
                <p className="min-w-0 truncate font-medium">
                    {request.recipient_name}
                </p>
                <span className="shrink-0 tabular-nums">
                    {formatMoney(request.amount_cents, currency)}
                </span>
            </div>

            <div className="flex items-center justify-between gap-2">
                <Badge variant={statusVariant[request.status] ?? 'outline'}>
                    {request.status_label}
                </Badge>

                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    className="size-7"
                    onClick={() => copy(request.url)}
                >
                    {isCopied ? (
                        <Check className="size-3.5" />
                    ) : (
                        <Copy className="size-3.5" />
                    )}
                    <span className="sr-only">Copy link</span>
                </Button>
            </div>

            {!isSettled && (
                <div className="flex flex-wrap items-center gap-2">
                    <Select value={method} onValueChange={setMethod}>
                        <SelectTrigger className="h-8 w-40 text-xs">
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
                    <Button size="sm" onClick={markAsPaid}>
                        Mark as paid
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={cancelRequest}
                    >
                        <X />
                        Cancel
                    </Button>
                </div>
            )}
        </li>
    );
}
