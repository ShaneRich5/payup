import { router } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { useState } from 'react';
import type { PayableMethod } from '@/components/payable-method-list';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { reportPaid } from '@/routes/payment-requests';

/**
 * "Am I done?" — the payer's half of closing out a request. Saying you've
 * paid is a claim the organizer still confirms, so the page only ever says
 * "waiting to confirm" until they do.
 */
export default function PayReport({
    token,
    ownerName,
    methods,
    status,
    reportedPaymentMethod,
}: {
    token: string;
    ownerName: string;
    methods: PayableMethod[];
    status: string;
    reportedPaymentMethod: string | null;
}) {
    const [method, setMethod] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    if (status === 'reported_paid') {
        return (
            <p
                role="status"
                className="bg-info-soft text-info-strong flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-semibold"
            >
                <Clock className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <span>
                    You said you paid
                    {reportedPaymentMethod ? ` with ${reportedPaymentMethod}` : ''}
                    . Waiting for {ownerName} to confirm.
                </span>
            </p>
        );
    }

    const providers = Array.from(
        new Map(
            methods.map((paymentMethod) => [
                paymentMethod.provider,
                paymentMethod.provider_label,
            ]),
        ),
    );

    const submit = () => {
        router.post(
            reportPaid.url(token),
            method ? { payment_method: method } : {},
            {
                preserveScroll: true,
                onStart: () => setIsSubmitting(true),
                onFinish: () => setIsSubmitting(false),
            },
        );
    };

    return (
        <section
            aria-labelledby="pay-report-heading"
            className="border-border flex flex-col gap-2.5 border-t pt-4"
        >
            <h2 id="pay-report-heading" className="text-[15px] font-extrabold">
                Already paid?
            </h2>
            <p className="text-muted-foreground text-sm">
                Let {ownerName} know, so they can check it came through.
            </p>
            {providers.length > 1 && (
                <Select value={method} onValueChange={setMethod}>
                    <SelectTrigger className="w-full" aria-label="How you paid">
                        <SelectValue placeholder="Paid how? (optional)" />
                    </SelectTrigger>
                    <SelectContent>
                        {providers.map(([value, label]) => (
                            <SelectItem key={value} value={value}>
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
            <Button
                type="button"
                variant="outline"
                size="lg"
                onClick={submit}
                disabled={isSubmitting}
            >
                I've paid
            </Button>
        </section>
    );
}
