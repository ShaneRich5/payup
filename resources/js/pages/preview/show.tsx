import { Head, Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import type { PayableMethod } from '@/components/payable-method-list';
import { PayableMethodList } from '@/components/payable-method-list';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { formatMoney } from '@/lib/utils';
import { home } from '@/routes';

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
    const getInitials = useInitials();

    return (
        <>
            <Head title={`Pay ${owner_name}`}>
                <meta name="robots" content="noindex" />
            </Head>

            <div className="bg-background text-foreground flex min-h-svh flex-col items-center justify-center gap-6 px-4 py-10">
                <div className="border-border bg-card w-full max-w-sm space-y-6 rounded-xl border p-6 shadow-sm">
                    <div className="flex flex-col items-center gap-2 text-center">
                        <Avatar className="size-12 rounded-full">
                            <AvatarFallback className="bg-muted text-muted-foreground rounded-full">
                                {getInitials(owner_name)}
                            </AvatarFallback>
                        </Avatar>
                        <p className="text-muted-foreground text-sm">
                            You owe {owner_name}
                        </p>
                        <p className="text-4xl font-semibold tabular-nums">
                            {formatMoney(amount_cents)}
                        </p>
                        {description && (
                            <p className="text-muted-foreground text-sm">
                                for {description}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <p className="text-muted-foreground text-center text-sm">
                            Pay however's easiest — they all land in the same
                            place.
                        </p>

                        {paymentMethods.length === 0 ? (
                            <p className="text-muted-foreground border-border rounded-lg border border-dashed p-4 text-center text-sm">
                                {owner_name} hasn't added a payment method yet.
                            </p>
                        ) : (
                            <PayableMethodList
                                methods={paymentMethods}
                                amountCents={amount_cents}
                                note={description ?? undefined}
                            />
                        )}
                    </div>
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
