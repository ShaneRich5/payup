import { Head, usePage } from '@inertiajs/react';
import { Camera, Check, ScanLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    BillForm,
    blankBillItem,
    todayIso,
    type BillFormSuggestion,
    type BillItemInput,
} from '@/components/bill-form';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import ReceiptPhoto from '@/components/receipt-photo';
import TourButton from '@/components/tour-button';
import { Button } from '@/components/ui/button';
import { useBillTour } from '@/hooks/use-bill-tour';
import { useReceiptScan } from '@/hooks/use-receipt-scan';
import { dashboard } from '@/routes';
import { store } from '@/routes/bills';
import { rescan as rescanUpload } from '@/routes/receipt-scans';

export default function CreateBill({
    is_first_bill: isFirstBill,
}: {
    is_first_bill: boolean;
}) {
    const { url } = usePage();
    const fileInput = useRef<HTMLInputElement>(null);
    const { scanning, error, scan, rescan } = useReceiptScan();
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
    // Only the first scan names and dates the bill; a rescan never touches
    // them, since by then they may be the owner's own.
    const [scannedTitle, setScannedTitle] = useState('');
    const [scannedOccurredOn, setScannedOccurredOn] = useState('');
    const [receiptFile, setReceiptFile] = useState<File | null>(null);
    const [receiptPreviewUrl, setReceiptPreviewUrl] = useState<string | null>(
        null,
    );
    // The server's copy of the current photo, once it has been scanned: kept
    // with the bill on save, and re-read by "Rescan" without re-uploading.
    const [receiptUploadId, setReceiptUploadId] = useState<string | null>(null);
    const [suggestion, setSuggestion] = useState<BillFormSuggestion | null>(
        null,
    );
    // True once any scan has filled the form. After that, a scan never
    // overwrites the form; it is offered as a suggestion instead.
    const [hasScanned, setHasScanned] = useState(false);
    // Forces BillForm to remount with new initialValues for the first scan —
    // its own useForm() only reads initialValues on first render.
    const [formKey, setFormKey] = useState(0);

    const tour = hasScanned ? 'review' : isScanOpen ? 'scan' : 'manual';
    const startTour = useBillTour(isFirstBill ? tour : null);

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
        setReceiptUploadId(null);
    };

    const handleScan = async () => {
        if (!receiptFile) {
            return;
        }

        const result = receiptUploadId
            ? await rescan(rescanUpload(receiptUploadId))
            : await scan(receiptFile);

        if (!result) {
            return;
        }

        if (result.receipt_upload_id) {
            setReceiptUploadId(result.receipt_upload_id);
        }

        if (hasScanned) {
            setSuggestion({
                items: result.items,
                tax: result.tax,
                tip: result.tip,
            });

            return;
        }

        if (result.items.length > 0) {
            setScannedItems(result.items);
            setScannedTax(result.tax);
            setScannedTip(result.tip);
            setScannedTitle(result.title);
            setScannedOccurredOn(result.occurred_on);
            setFormKey((key) => key + 1);
            setHasScanned(true);
        }
    };

    const scanLabel = scanning
        ? 'Reading…'
        : receiptUploadId
          ? 'Rescan'
          : 'Scan it';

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
                action={<TourButton onClick={() => startTour(tour)} />}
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
                    <div
                        data-tour="scan"
                        className="border-input flex min-h-28 items-center justify-between gap-3 rounded-xl border border-dashed bg-[repeating-linear-gradient(135deg,var(--divider)_0_10px,transparent_10px_20px)] p-4"
                    >
                        {receiptPreviewUrl ? (
                            <ReceiptPhoto src={receiptPreviewUrl} />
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
                                    {scanLabel}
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

                    {hasScanned && scannedItems && !suggestion && (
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
                                    Tap the photo to compare — prices are the
                                    easiest thing to misread.
                                </span>
                            </span>
                        </div>
                    )}
                </section>
            ) : (
                <button
                    type="button"
                    data-tour="scan"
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
                receiptUploadId={receiptUploadId}
                suggestion={suggestion}
                onSuggestionHandled={() => setSuggestion(null)}
                initialValues={{
                    title: scannedTitle,
                    occurred_on: scannedOccurredOn || todayIso(),
                    tax: scannedTax,
                    tip: scannedTip,
                    items: scannedItems ?? [blankBillItem()],
                    modifiers: [],
                }}
            />
        </>
    );
}
