import { Head, Link, router, usePage } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import type { ShareLinkData } from '@/components/share-link-row';
import ShareLinkRow from '@/components/share-link-row';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { formatMoney } from '@/lib/utils';
import { index as paymentMethodsIndex } from '@/routes/payment-methods';
import { store as storeShareLink } from '@/routes/preview-links';

type PaymentMethodData = {
    id: string;
    provider_label: string;
    handle: string;
    label: string | null;
    is_default: boolean;
};

function toCents(amount: string): number {
    const cents = Math.round(Number(amount) * 100);

    return Number.isFinite(cents) && cents > 0 ? cents : 0;
}

export default function PaymentMethodsPreview({
    paymentMethods,
    shareLinks,
}: {
    paymentMethods: PaymentMethodData[];
    shareLinks: ShareLinkData[];
}) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const [amount, setAmount] = useState('24.50');
    const [description, setDescription] = useState('Dinner last night');
    const [sharing, setSharing] = useState(false);

    const name = auth.user?.name ?? 'You';
    const sortedMethods = [...paymentMethods].sort(
        (a, b) => Number(b.is_default) - Number(a.is_default),
    );

    const share = () => {
        setSharing(true);
        router.post(
            storeShareLink.url(),
            { amount, description },
            {
                preserveScroll: true,
                onFinish: () => setSharing(false),
            },
        );
    };

    return (
        <>
            <Head title="Preview your payment page" />

            <div className="space-y-6">
                <Heading
                    title="Preview your payment page"
                    description="Roughly what someone sees when you send them a payment request. Only you can see this — try different amounts below. Nothing here is sent until you share it."
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="amount">Amount</Label>
                        <Input
                            id="amount"
                            inputMode="decimal"
                            value={amount}
                            onChange={(event) => setAmount(event.target.value)}
                            placeholder="0.00"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="description">For</Label>
                        <Input
                            id="description"
                            value={description}
                            onChange={(event) =>
                                setDescription(event.target.value)
                            }
                            placeholder="What's this for?"
                        />
                    </div>
                </div>

                <div className="border-border bg-card mx-auto max-w-sm space-y-6 rounded-xl border p-6 shadow-sm">
                    <div className="flex flex-col items-center gap-2 text-center">
                        <Avatar className="size-12 rounded-full">
                            <AvatarFallback className="bg-muted text-muted-foreground rounded-full">
                                {getInitials(name)}
                            </AvatarFallback>
                        </Avatar>
                        <p className="text-muted-foreground text-sm">
                            You owe {name}
                        </p>
                        <p className="text-4xl font-semibold tabular-nums">
                            {formatMoney(toCents(amount))}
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

                        {sortedMethods.length === 0 ? (
                            <p className="text-muted-foreground border-border rounded-lg border border-dashed p-4 text-center text-sm">
                                You haven't added any payment methods yet, so
                                this preview is an empty room.{' '}
                                <Link
                                    href={paymentMethodsIndex()}
                                    className="text-foreground underline underline-offset-4"
                                >
                                    Add one
                                </Link>
                                .
                            </p>
                        ) : (
                            <ul className="border-border divide-border overflow-hidden rounded-lg border">
                                {sortedMethods.map((method) => (
                                    <li
                                        key={method.id}
                                        className="flex items-center justify-between gap-4 border-b px-4 py-3 last:border-b-0"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <p className="font-medium">
                                                    {method.provider_label}
                                                </p>
                                                {method.is_default && (
                                                    <Badge variant="secondary">
                                                        Default
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-muted-foreground truncate text-sm">
                                                {method.handle}
                                                {method.label &&
                                                    ` · ${method.label}`}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <Button
                        type="button"
                        className="w-full"
                        disabled={sharing || sortedMethods.length === 0}
                        onClick={share}
                    >
                        <Share2 />
                        {sharing ? 'Creating link...' : 'Share this preview'}
                    </Button>
                </div>

                {shareLinks.length > 0 && (
                    <div className="space-y-3">
                        <h2 className="text-base font-medium">
                            Links you've shared
                        </h2>
                        <ul className="space-y-2">
                            {shareLinks.map((link) => (
                                <ShareLinkRow key={link.id} link={link} />
                            ))}
                        </ul>
                    </div>
                )}

                <p className="text-muted-foreground text-sm">
                    Add or edit what people see at{' '}
                    <Link
                        href={paymentMethodsIndex()}
                        className="text-foreground underline underline-offset-4"
                    >
                        Payment methods
                    </Link>
                    .
                </p>
            </div>
        </>
    );
}
