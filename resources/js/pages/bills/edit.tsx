import { Head } from '@inertiajs/react';
import { ScanLine } from 'lucide-react';
import { useState } from 'react';
import type {
    BillFormSuggestion,
    BillFormValues,
} from '@/components/bill-form';
import { BillForm } from '@/components/bill-form';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import ReceiptPhoto from '@/components/receipt-photo';
import { Button } from '@/components/ui/button';
import { useReceiptScan } from '@/hooks/use-receipt-scan';
import { show, update } from '@/routes/bills';
import { rescan as rescanReceipt } from '@/routes/bills/receipt';

type EditableBill = BillFormValues & {
    id: string;
    receipt_url: string | null;
};

export default function EditBill({ bill }: { bill: EditableBill }) {
    const { scanning, error, rescan } = useReceiptScan();
    const [suggestion, setSuggestion] = useState<BillFormSuggestion | null>(
        null,
    );

    // The result is only a suggestion: the saved items stay as they are until
    // the form is saved, whatever the owner chooses here.
    const handleRescan = async () => {
        const result = await rescan(rescanReceipt(bill.id));

        if (result) {
            setSuggestion({
                items: result.items,
                tax: result.tax,
                tip: result.tip,
            });
        }
    };

    return (
        <>
            <Head title={`Edit ${bill.title}`} />

            <PageHeader
                backHref={show(bill.id)}
                backLabel="Back to bill"
                title="Edit bill"
                description={bill.title}
            />

            {bill.receipt_url && (
                <section className="mb-4 flex flex-col gap-2">
                    <div className="bg-card flex items-center justify-between gap-3 rounded-xl border p-4">
                        <div className="flex items-center gap-3">
                            <ReceiptPhoto src={bill.receipt_url} />
                            <span className="flex flex-col gap-0.5">
                                <span className="text-sm font-bold">
                                    Receipt photo
                                </span>
                                <span className="text-muted-foreground text-[13px]">
                                    Tap to compare against your items.
                                </span>
                            </span>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={scanning}
                            onClick={() => void handleRescan()}
                        >
                            <ScanLine />
                            {scanning ? 'Reading…' : 'Rescan'}
                        </Button>
                    </div>
                    <InputError message={error ?? undefined} />
                </section>
            )}

            <BillForm
                action={update(bill.id)}
                submitLabel="Save changes"
                suggestion={suggestion}
                onSuggestionHandled={() => setSuggestion(null)}
                initialValues={{
                    title: bill.title,
                    occurred_on: bill.occurred_on,
                    tax: bill.tax,
                    tip: bill.tip,
                    items: bill.items,
                    modifiers: bill.modifiers,
                }}
            />
        </>
    );
}
