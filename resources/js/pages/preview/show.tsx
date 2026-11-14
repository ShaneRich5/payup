import { Head } from '@inertiajs/react';
import type { PayableMethod } from '@/components/payable-method-list';
import {
    PayAmountHeader,
    PayCard,
    PayMethodsSection,
    PayPageShell,
} from '@/components/pay-page';

type Props = {
    amount_cents: number;
    description: string | null;
    owner_name: string;
    paymentMethods: PayableMethod[];
};

export default function PreviewShow({
    amount_cents,
    description,
    owner_name,
    paymentMethods,
}: Props) {
    return (
        <>
            <Head title={`Pay ${owner_name}`}>
                <meta name="robots" content="noindex" />
            </Head>

            <PayPageShell>
                <PayCard
                    heading={
                        description ? `${owner_name} / ${description}` : null
                    }
                >
                    <PayAmountHeader
                        ownerName={owner_name}
                        amountCents={amount_cents}
                        description={description}
                    />

                    <PayMethodsSection
                        ownerName={owner_name}
                        methods={paymentMethods}
                        amountCents={amount_cents}
                        note={description ?? undefined}
                    />
                </PayCard>
            </PayPageShell>
        </>
    );
}
