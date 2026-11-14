import { Head, Link, router, usePage } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { useState } from 'react';
import PageHeader from '@/components/page-header';
import type { PayableMethod } from '@/components/payable-method-list';
import {
    PayAmountHeader,
    PayCard,
    PayMethodsSection,
} from '@/components/pay-page';
import type { ShareLinkData } from '@/components/share-link-row';
import ShareLinkRow from '@/components/share-link-row';
import StickyFooter from '@/components/sticky-footer';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as paymentMethodsIndex } from '@/routes/payment-methods';
import { store as storeShareLink } from '@/routes/preview-links';

function toCents(amount: string): number {
    const cents = Math.round(Number(amount) * 100);

    return Number.isFinite(cents) && cents > 0 ? cents : 0;
}

export default function PaymentMethodsPreview({
    paymentMethods,
    shareLinks,
}: {
    paymentMethods: PayableMethod[];
    shareLinks: ShareLinkData[];
}) {
    const { auth } = usePage().props;
    const [amount, setAmount] = useState('24.50');
    const [description, setDescription] = useState('Dinner last night');
    const [sharing, setSharing] = useState(false);

    const name = auth.user?.name ?? 'You';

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

            <PageHeader
                backHref={paymentMethodsIndex()}
                backLabel="Back to get paid"
                title="See what payers see"
                description="Only you can see this until you share it"
            />

            <div className="flex flex-col gap-5">
                <div className="grid grid-cols-[7rem_1fr] gap-2.5">
                    <div className="grid gap-1.5">
                        <Label htmlFor="amount" className="text-xs font-bold">
                            Amount
                        </Label>
                        <Input
                            id="amount"
                            inputMode="decimal"
                            value={amount}
                            onChange={(event) => setAmount(event.target.value)}
                            placeholder="0.00"
                            className="text-right font-mono"
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label
                            htmlFor="description"
                            className="text-xs font-bold"
                        >
                            For
                        </Label>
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

                <PayCard
                    heading={description ? `${name} / ${description}` : null}
                    className="mx-auto w-full max-w-md"
                >
                    <PayAmountHeader
                        ownerName={name}
                        amountCents={toCents(amount)}
                        description={description}
                    />
                    <PayMethodsSection
                        ownerName={name}
                        methods={paymentMethods}
                        amountCents={toCents(amount)}
                        note={description || undefined}
                        emptyMessage={
                            <>
                                You haven't added any payment methods yet.{' '}
                                <Link
                                    href={paymentMethodsIndex()}
                                    className="text-primary font-semibold"
                                >
                                    Add one
                                </Link>
                                .
                            </>
                        }
                    />
                </PayCard>

                {shareLinks.length > 0 && (
                    <section className="flex flex-col gap-2.5">
                        <h2 className="text-[15px] font-extrabold">
                            Links you've shared
                        </h2>
                        <ul className="flex flex-col gap-2">
                            {shareLinks.map((link) => (
                                <ShareLinkRow key={link.id} link={link} />
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <StickyFooter>
                <Button
                    type="button"
                    size="lg"
                    disabled={sharing || paymentMethods.length === 0}
                    onClick={share}
                >
                    <Share2 />
                    {sharing ? 'Creating link...' : 'Share this preview'}
                </Button>
                <span className="text-muted-foreground text-center text-xs">
                    Open it on your own phone before sending a real request.
                </span>
            </StickyFooter>
        </>
    );
}
