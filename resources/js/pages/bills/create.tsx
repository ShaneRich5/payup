import { Head, usePage } from '@inertiajs/react';
import { Camera, Check, ScanLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    BillForm,
    blankBillItem,
    todayIso,
    type BillItemInput,
} from '@/components/bill-form';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useReceiptScan } from '@/hooks/use-receipt-scan';
import { dashboard } from '@/routes';
import { store } from '@/routes/bills';

export default function CreateBill() {
    const { url } = usePage();
    const fileInput = useRef<HTMLInputElement>(null);
    const { scanning, error, scan } = useReceiptScan();
    // "Scan receipt" on the bills home lands here with ?scan, so the scan
    // panel is open straight away; "Enter manually" keeps it tucked away.
    const [isScanOpen, setIsScanOpen] = useState(() =>
        new URLSearchParams(url.split('?')[1] ?? '').has('scan'),
    );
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

            <PageHeader
                backHref={dashboard()}
                backLabel="Back to bills"
                title={hasScanned ? 'Check what we read' : 'New bill'}
                description={
                    hasScanned
                        ? 'Fix anything that was misread'
                        : 'Scan a receipt or type the items in'
                }
            />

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

            {isScanOpen ? (
                <section className="mb-4 flex flex-col gap-3.5">
                    <div className="border-input flex min-h-28 items-center justify-between gap-3 rounded-xl border border-dashed bg-[repeating-linear-gradient(135deg,var(--divider)_0_10px,transparent_10px_20px)] p-4">
                        {receiptPreviewUrl ? (
                            <img
                                src={receiptPreviewUrl}
                                alt="Receipt photo"
                                className="h-20 w-16 shrink-0 rounded-md border object-cover"
                            />
                        ) : (
                            <div className="flex flex-col gap-0.5">
                                <span className="text-sm font-bold">
                                    Snap the receipt
                                </span>
                                <span className="text-muted-foreground text-[13px]">
                                    We'll read the items for you to check.
                                </span>
                            </div>
                        )}

                        <div className="flex flex-col items-end gap-2">
                            {receiptFile && (
                                <Button
                                    type="button"
                                    disabled={scanning}
                                    onClick={() => void handleScan()}
                                >
                                    <ScanLine />
                                    {scanning
                                        ? 'Reading…'
                                        : hasScanned
                                          ? 'Rescan'
                                          : 'Scan it'}
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                disabled={scanning}
                                onClick={() => fileInput.current?.click()}
                            >
                                <Camera />
                                {receiptFile ? 'Different photo' : 'Add photo'}
                            </Button>
                        </div>
                    </div>

                    <InputError message={error ?? undefined} />

                    {hasScanned && scannedItems && (
                        <div
                            role="status"
                            className="bg-success-soft flex items-start gap-2.5 rounded-lg px-3.5 py-3"
                        >
                            <Check
                                className="text-success mt-0.5 size-5 shrink-0"
                                strokeWidth={2.4}
                            />
                            <span className="flex flex-col gap-0.5">
                                <span className="text-success-strong text-sm font-bold">
                                    Read {scannedItems.length}{' '}
                                    {scannedItems.length === 1
                                        ? 'line'
                                        : 'lines'}
                                </span>
                                <span className="text-success-strong/80 text-[13px]">
                                    Compare them with the photo — prices are the
                                    easiest thing to misread.
                                </span>
                            </span>
                        </div>
                    )}
                </section>
            ) : (
                <button
                    type="button"
                    onClick={() => setIsScanOpen(true)}
                    className="text-primary mb-4 flex h-10 items-center gap-1.5 text-sm font-bold"
                >
                    <ScanLine className="size-4" />
                    Have the receipt? Scan it instead
                </button>
            )}

            <BillForm
                key={formKey}
                action={store()}
                submitLabel={
                    hasScanned ? 'Looks right — save bill' : 'Save bill'
                }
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
