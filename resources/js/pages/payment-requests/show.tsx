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

type Props = {
    token: string;
    billTitle: string;
    ownerName: string;
    amountCents: number;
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
    currency,
    status,
    reportedPaymentMethod,
    paymentMethods,
    breakdown,
}: Props) {
    const isSettled = status === 'paid';
    const isCancelled = status === 'cancelled';
    const isReported = status === 'reported_paid';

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

                    {!isSettled && !isCancelled && !isReported && (
                        <PayMethodsSection
                            ownerName={ownerName}
                            methods={paymentMethods}
                            amountCents={amountCents}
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
