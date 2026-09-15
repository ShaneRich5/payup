import { Head, Link } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import type { PayableMethod } from '@/components/payable-method-list';
import { PayableMethodList } from '@/components/payable-method-list';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { useInitials } from '@/hooks/use-initials';
import { formatMoney } from '@/lib/utils';
import { home } from '@/routes';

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
    const getInitials = useInitials();

    const isSettled = status === 'paid';
    const isCancelled = status === 'cancelled';

    return (
        <>
            <Head title={`Pay ${ownerName}`}>
                <meta name="robots" content="noindex" />
            </Head>

            <div className="bg-background text-foreground flex min-h-svh flex-col items-center justify-center gap-6 px-4 py-10">
                <div className="border-border bg-card w-full max-w-sm space-y-6 rounded-xl border p-6 shadow-sm">
                    <div className="flex flex-col items-center gap-2 text-center">
                        {isSettled ? (
                            <div className="bg-primary text-primary-foreground flex size-12 items-center justify-center rounded-full">
                                <Check className="size-6" />
                            </div>
                        ) : isCancelled ? (
                            <div className="bg-muted text-muted-foreground flex size-12 items-center justify-center rounded-full">
                                <X className="size-6" />
                            </div>
                        ) : (
                            <Avatar className="size-12 rounded-full">
                                <AvatarFallback className="bg-muted text-muted-foreground rounded-full">
                                    {getInitials(ownerName)}
                                </AvatarFallback>
                            </Avatar>
                        )}

                        {isCancelled ? (
                            <>
                                <p className="text-lg font-medium">
                                    This request was cancelled
                                </p>
                                <p className="text-muted-foreground text-sm">
                                    Check with {ownerName} if you're not sure
                                    what's owed.
                                </p>
                            </>
                        ) : (
                            <>
                                <p className="text-muted-foreground text-sm">
                                    {isSettled
                                        ? `Paid to ${ownerName}`
                                        : `You owe ${ownerName}`}
                                </p>
                                <p className="text-4xl font-semibold tabular-nums">
                                    {formatMoney(amountCents, currency)}
                                </p>
                                <p className="text-muted-foreground text-sm">
                                    for {billTitle}
                                </p>
                                {isSettled && (
                                    <Badge variant="secondary">
                                        Marked as paid
                                    </Badge>
                                )}
                            </>
                        )}
                    </div>

                    {!isSettled && !isCancelled && (
                        <div className="space-y-2">
                            <p className="text-muted-foreground text-center text-sm">
                                Pay however's easiest — they all land in the
                                same place.
                            </p>

                            {paymentMethods.length === 0 ? (
                                <p className="text-muted-foreground border-border rounded-lg border border-dashed p-4 text-center text-sm">
                                    {ownerName} hasn't added a payment method
                                    yet.
                                </p>
                            ) : (
                                <PayableMethodList
                                    methods={paymentMethods}
                                    amountCents={amountCents}
                                    note={billTitle}
                                />
                            )}
                        </div>
                    )}
                </div>

                <Link
                    href={home()}
                    className="text-muted-foreground flex items-center gap-2 text-sm"
                >
                    <AppLogo />
                </Link>
            </div>
        </>
    );
}
