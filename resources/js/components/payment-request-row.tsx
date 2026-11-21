import { Link, router, usePage } from '@inertiajs/react';
import { BellRing, Check, Copy, ExternalLink, Mail } from 'lucide-react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import PaymentRequestActivity from '@/components/payment-request-activity';
import type { PaymentRequestEventData } from '@/components/payment-request-activity';
import PersonAvatar from '@/components/person-avatar';
import StatusPill from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn, formatMoney } from '@/lib/utils';
import {
    cancel,
    dismissReport,
    markPaid,
    remind,
} from '@/routes/payment-requests';

export type PaymentRequestData = {
    id: string;
    recipient_name: string;
    amount_cents: number;
    paid_cents: number;
    outstanding_cents: number;
    status: string;
    status_label: string;
    url: string;
    reported_payment_method: string | null;
    reminder: {
        can_email: boolean;
        email_available_at: string | null;
        message: string;
    } | null;
    events: PaymentRequestEventData[];
};

export type ProviderOption = { value: string; label: string };

const statusLine: Record<string, string> = {
    sent: 'Sent · not opened yet',
    viewed: 'Opened their link',
    reported_paid: 'Says they paid · check it came through',
    partially_paid: 'Part paid',
    paid: 'Marked paid',
    cancelled: 'Request cancelled',
};

export default function PaymentRequestRow({
    request,
    currency,
    providers,
    context,
    billHref,
}: {
    request: PaymentRequestData;
    currency: string;
    providers: ProviderOption[];
    /** A second line under the name, e.g. the bill on the cross-bill list. */
    context?: string;
    /** Where "Open bill" goes, when the row is shown away from its bill. */
    billHref?: string;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const amountId = useId();
    const [copiedText, copy] = useClipboard();
    const [isOpen, setIsOpen] = useState(false);
    const [method, setMethod] = useState('');
    const [amount, setAmount] = useState('');
    const isCopied = copiedText === request.url;
    const isSettled =
        request.status === 'paid' || request.status === 'cancelled';
    const isReported = request.status === 'reported_paid';
    const hasPayments = request.paid_cents > 0;
    const reportedLabel = providers.find(
        (provider) => provider.value === request.reported_payment_method,
    )?.label;

    const recordPayment = (paymentMethod: string) => {
        router.post(
            markPaid.url(request.id),
            {
                ...(paymentMethod ? { payment_method: paymentMethod } : {}),
                ...(amount ? { amount } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => setAmount(''),
            },
        );
    };

    const cancelRequest = () => {
        router.post(cancel.url(request.id), {}, { preserveScroll: true });
    };

    const dismissPaymentReport = () => {
        router.post(dismissReport.url(request.id), {}, { preserveScroll: true });
    };

    const reminder = request.reminder;
    const isReminderCopied = reminder !== null && copiedText === reminder.message;
    const emailBlocked = reminder?.email_available_at
        ? new Date(reminder.email_available_at) > new Date()
        : false;

    const emailReminder = () => {
        router.post(
            remind.url(request.id),
            { channel: 'email' },
            { preserveScroll: true },
        );
    };

    const copyReminder = async () => {
        if (reminder === null) {
            return;
        }

        if (!(await copy(reminder.message))) {
            return;
        }

        router.post(
            remind.url(request.id),
            { channel: 'manual' },
            { preserveScroll: true },
        );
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
                    {context && (
                        <span className="text-foreground/80 truncate text-[13px]">
                            {context}
                        </span>
                    )}
                    <span className="text-muted-foreground truncate text-[13px]">
                        {request.status === 'partially_paid'
                            ? `${formatMoney(request.paid_cents, currency)} received · ${formatMoney(request.outstanding_cents, currency)} to go`
                            : (statusLine[request.status] ??
                              request.status_label)}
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
                                    onClick={() =>
                                        recordPayment(
                                            request.reported_payment_method ??
                                                '',
                                        )
                                    }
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
                        <div className="grid grid-cols-[1fr_8rem] gap-2">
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
                            <div className="flex flex-col">
                                <Label htmlFor={amountId} className="sr-only">
                                    Amount received (leave blank for all of
                                    it)
                                </Label>
                                <Input
                                    id={amountId}
                                    inputMode="decimal"
                                    value={amount}
                                    onChange={(event) =>
                                        setAmount(event.target.value)
                                    }
                                    placeholder={(
                                        request.outstanding_cents / 100
                                    ).toFixed(2)}
                                    className="font-mono"
                                />
                            </div>
                            <InputError
                                message={errors.amount}
                                className="col-span-2"
                            />
                        </div>
                    )}

                    <div
                        className={cn(
                            'grid gap-2',
                            isSettled || isReported
                                ? 'grid-cols-2'
                                : 'grid-cols-3',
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
                        {!isSettled && !isReported && (
                            <Button
                                type="button"
                                variant="outline"
                                className="px-2 text-[13px]"
                                onClick={() => recordPayment(method)}
                            >
                                {amount ? 'Record' : 'Mark paid'}
                            </Button>
                        )}
                    </div>

                    {reminder && (
                        <div className="flex flex-col gap-1.5">
                            <div
                                className={cn(
                                    'grid gap-2',
                                    reminder.can_email
                                        ? 'grid-cols-2'
                                        : 'grid-cols-1',
                                )}
                            >
                                {reminder.can_email && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="px-2 text-[13px]"
                                        onClick={emailReminder}
                                        disabled={emailBlocked}
                                    >
                                        <Mail />
                                        Email reminder
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="px-2 text-[13px]"
                                    onClick={copyReminder}
                                >
                                    {isReminderCopied ? <Check /> : <BellRing />}
                                    {isReminderCopied
                                        ? 'Reminder copied'
                                        : 'Copy a reminder'}
                                </Button>
                            </div>
                            {emailBlocked && reminder.email_available_at && (
                                <p className="text-muted-foreground text-xs">
                                    Emailed today. Next email after{' '}
                                    {new Date(
                                        reminder.email_available_at,
                                    ).toLocaleTimeString(undefined, {
                                        hour: 'numeric',
                                        minute: '2-digit',
                                    })}
                                    .
                                </p>
                            )}
                        </div>
                    )}

                    {billHref && (
                        <Button asChild variant="ghost" className="text-[13px]">
                            <Link href={billHref}>Open bill</Link>
                        </Button>
                    )}

                    <PaymentRequestActivity
                        events={request.events}
                        currency={currency}
                        providerLabels={Object.fromEntries(
                            providers.map((provider) => [
                                provider.value,
                                provider.label,
                            ]),
                        )}
                    />

                    {!isSettled && !hasPayments && (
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
