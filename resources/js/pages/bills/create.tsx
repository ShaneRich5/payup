import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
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
    const [scannedTax, setScannedTax] = useState('');
    const [scannedTip, setScannedTip] = useState('');
    const [receiptFile, setReceiptFile] = useState<File | null>(null);
    const [receiptPreviewUrl, setReceiptPreviewUrl] = useState<string | null>(
        null,
    );
    // False right after a photo is chosen (or replaced) — the user gets a
    // look at it and a chance to swap it before the scan actually fires.
    const [hasScanned, setHasScanned] = useState(false);
    // Forces BillForm to remount with new initialValues once a scan lands —
    // its own useForm() only reads initialValues on first render.
    const [formKey, setFormKey] = useState(0);

    // Object URLs aren't garbage collected automatically — revoke the
    // previous one whenever it's replaced or this page unmounts.
    useEffect(() => {
        return () => {
            if (receiptPreviewUrl) {
                URL.revokeObjectURL(receiptPreviewUrl);
            }
        };
    }, [receiptPreviewUrl]);

    const handleChooseFile = (file: File) => {
        setReceiptFile(file);
        setReceiptPreviewUrl(URL.createObjectURL(file));
        setHasScanned(false);
    };

    const handleScan = async () => {
        if (!receiptFile) {
            return;
        }

        if (
            hasScanned &&
            !confirm(
                "Rescanning replaces the current item list, including anything you've edited by hand. Continue?",
            )
        ) {
            return;
        }

        const result = await scan(receiptFile);

        if (result && result.items.length > 0) {
            setScannedItems(result.items);
            setScannedTax(result.tax);
            setScannedTip(result.tip);
            setFormKey((key) => key + 1);
            setHasScanned(true);
        }
    };

    return (
        <>
            <Head title="New bill" />

            <Heading
                title="New bill"
                description="Scan a receipt to pre-fill items, or enter them by hand."
            />

            <div className="mb-6 space-y-3">
                <input
                    ref={fileInput}
                    type="file"
                    accept="image/*"
                    className="hidden"
                    onChange={(event) => {
                        const file = event.target.files?.[0];
                        event.target.value = '';

                        if (file) {
                            handleChooseFile(file);
                        }
                    }}
                />

                <div className="flex items-center gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={scanning}
                        onClick={() => fileInput.current?.click()}
                    >
                        {receiptFile
                            ? 'Choose a different photo'
                            : 'Choose a receipt photo'}
                    </Button>

                    {receiptFile && (
                        <Button
                            type="button"
                            disabled={scanning}
                            onClick={() => void handleScan()}
                        >
                            {scanning
                                ? 'Scanning receipt…'
                                : hasScanned
                                  ? 'Rescan this photo'
                                  : 'Scan this receipt'}
                        </Button>
                    )}
                </div>

                <InputError message={error ?? undefined} />

                {receiptPreviewUrl && (
                    <img
                        src={receiptPreviewUrl}
                        alt="Receipt photo"
                        className="max-h-96 rounded-md border object-contain"
                    />
                )}
            </div>

            <BillForm
                key={formKey}
                action={store()}
                submitLabel="Save bill"
                initialValues={{
                    title: '',
                    occurred_on: todayIso(),
                    tax: scannedTax,
                    tip: scannedTip,
                    items: scannedItems ?? [blankBillItem()],
                    modifiers: [],
                }}
            />
        </>
    );
}
