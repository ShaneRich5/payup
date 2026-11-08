import { Head } from '@inertiajs/react';
import type { PayableMethod } from '@/components/payable-method-list';
import {
    PayAmountHeader,
    PayMethodsSection,
    PayPageShell,
} from '@/components/pay-page';

type Props = {
    billTitle: string;
    ownerName: string;
    amountCents: number;
    currency: string;
    status: string;
    paymentMethods: PayableMethod[];
};

export default function PaymentRequestShow({
    billTitle,
    ownerName,
    amountCents,
    currency,
    status,
    paymentMethods,
}: Props) {
    const isSettled = status === 'paid';
    const isCancelled = status === 'cancelled';

    return (
        <>
            <Head title={`Pay ${ownerName}`}>
                <meta name="robots" content="noindex" />
            </Head>

            <PayPageShell>
                <PayAmountHeader
                    ownerName={ownerName}
                    amountCents={amountCents}
                    currency={currency}
                    description={billTitle}
                    status={
                        isCancelled ? 'cancelled' : isSettled ? 'paid' : 'open'
                    }
                />

                {!isSettled && !isCancelled && (
                    <PayMethodsSection
                        ownerName={ownerName}
                        methods={paymentMethods}
                        amountCents={amountCents}
                        note={billTitle}
                    />
                )}
            </PayPageShell>
        </>
    );
}
