import { Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    BillForm,
    blankBillItem,
    todayIso,
    type BillItemInput,
} from '@/components/bill-form';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useReceiptScan } from '@/hooks/use-receipt-scan';
import { store } from '@/routes/bills';

export default function CreateBill() {
    const fileInput = useRef<HTMLInputElement>(null);
    const { scanning, error, scan } = useReceiptScan();
    const [scannedItems, setScannedItems] = useState<BillItemInput[] | null>(
        null,
    );
    // Forces BillForm to remount with new initialValues once a scan lands —
    // its own useForm() only reads initialValues on first render.
    const [formKey, setFormKey] = useState(0);

    const handleFile = async (file: File) => {
        const items = await scan(file);

        if (items && items.length > 0) {
            setScannedItems(items);
            setFormKey((key) => key + 1);
        }
    };

    return (
        <>
            <Head title="New bill" />

            <Heading
                title="New bill"
                description="Scan a receipt to pre-fill items, or enter them by hand."
            />

            <div className="mb-6 space-y-2">
                <input
                    ref={fileInput}
                    type="file"
                    accept="image/*"
                    className="hidden"
                    onChange={(event) => {
                        const file = event.target.files?.[0];
                        event.target.value = '';

                        if (file) {
                            void handleFile(file);
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={scanning}
                    onClick={() => fileInput.current?.click()}
                >
                    {scanning ? 'Scanning receipt…' : 'Scan a receipt'}
                </Button>
                <InputError message={error ?? undefined} />
            </div>

            <BillForm
                key={formKey}
                action={store()}
                submitLabel="Save bill"
                initialValues={{
                    title: '',
                    occurred_on: todayIso(),
                    tax: '',
                    tip: '',
                    items: scannedItems ?? [blankBillItem()],
                    modifiers: [],
                }}
            />
        </>
    );
}
