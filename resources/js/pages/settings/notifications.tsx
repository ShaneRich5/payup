import { Head, router } from '@inertiajs/react';
import { useId } from 'react';
import Heading from '@/components/heading';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/notifications';

export default function Notifications({
    wantsRequestDigest,
}: {
    wantsRequestDigest: boolean;
}) {
    const digestId = useId();

    return (
        <>
            <Head title="Notification settings" />

            <h1 className="sr-only">Notification settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Notification settings"
                    description="Choose which emails Payup sends you"
                />

                <div className="flex items-start gap-3">
                    <Checkbox
                        id={digestId}
                        checked={wantsRequestDigest}
                        onCheckedChange={(checked) =>
                            router.patch(
                                update.url(),
                                { wants_request_digest: checked === true },
                                { preserveScroll: true },
                            )
                        }
                        className="mt-0.5 size-5"
                    />
                    <div className="flex flex-col gap-1">
                        <Label htmlFor={digestId} className="text-sm font-bold">
                            Weekly unpaid-requests email
                        </Label>
                        <p className="text-muted-foreground text-sm">
                            Every Monday, a list of requests that have been
                            waiting more than a few days, with a link back to
                            each bill.
                        </p>
                    </div>
                </div>
            </div>
        </>
    );
}
