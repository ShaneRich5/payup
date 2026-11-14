import { Head } from '@inertiajs/react';
import type { PayableMethod } from '@/components/payable-method-list';
import type { PayBreakdown } from '@/components/pay-page';
import {
    PayAmountHeader,
    PayCard,
    PayMethodsSection,
    PayPageShell,
} from '@/components/pay-page';
import PayReport from '@/components/pay-report';
import { formatMoney } from '@/lib/utils';

type Props = {
    token: string;
    billTitle: string;
    ownerName: string;
    amountCents: number;
    paidCents: number;
    currency: string;
    status: string;
    reportedPaymentMethod: string | null;
    paymentMethods: PayableMethod[];
    breakdown: PayBreakdown | null;
};

export default function PaymentRequestShow({
    token,
    billTitle,
    ownerName,
    amountCents,
    paidCents,
    currency,
    status,
    reportedPaymentMethod,
    paymentMethods,
    breakdown,
}: Props) {
    const isSettled = status === 'paid';
    const isCancelled = status === 'cancelled';
    const isReported = status === 'reported_paid';
    const outstandingCents = Math.max(0, amountCents - paidCents);

    return (
        <>
            <Head title={`Pay ${ownerName}`}>
                <meta name="robots" content="noindex" />
            </Head>

            <PayPageShell>
                <PayCard heading={`${ownerName} / ${billTitle}`}>
                    <PayAmountHeader
                        ownerName={ownerName}
                        amountCents={amountCents}
                        currency={currency}
                        description={billTitle}
                        breakdown={breakdown}
                        status={
                            isCancelled
                                ? 'cancelled'
                                : isSettled
                                  ? 'paid'
                                  : 'open'
                        }
                    />

                    {paidCents > 0 && !isSettled && !isCancelled && (
                        <p
                            role="status"
                            className="bg-success-soft text-success-strong rounded-xl px-4 py-3 text-center text-sm font-semibold"
                        >
                            <span className="font-mono">
                                {formatMoney(paidCents, currency)}
                            </span>{' '}
                            of{' '}
                            <span className="font-mono">
                                {formatMoney(amountCents, currency)}
                            </span>{' '}
                            received · {formatMoney(outstandingCents, currency)}{' '}
                            to go
                        </p>
                    )}

                    {!isSettled && !isCancelled && !isReported && (
                        <PayMethodsSection
                            ownerName={ownerName}
                            methods={paymentMethods}
                            amountCents={outstandingCents}
                            note={billTitle}
                        />
                    )}

                    {!isSettled && !isCancelled && (
                        <PayReport
                            token={token}
                            ownerName={ownerName}
                            methods={paymentMethods}
                            status={status}
                            reportedPaymentMethod={reportedPaymentMethod}
                        />
                    )}
                </PayCard>
            </PayPageShell>
        </>
    );
}
