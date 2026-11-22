import { useHttp } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import type { BillItemInput } from '@/components/bill-form';
import { store } from '@/routes/receipt-scans';

export type ReceiptScanResult = {
    // The business and the purchase date (YYYY-MM-DD); empty when unread.
    title: string;
    occurred_on: string;
    items: BillItemInput[];
    tax: string;
    tip: string;
    // Present for a new upload, so the bill can keep the photo when saved.
    receipt_upload_id?: string;
};

type RescanAction = { url: string; method: 'post' };

export type UseReceiptScanReturn = {
    scanning: boolean;
    error: string | null;
    scan: (receipt: File) => Promise<ReceiptScanResult | null>;
    rescan: (action: RescanAction) => Promise<ReceiptScanResult | null>;
};

const scanFailedMessage =
    "Couldn't read that receipt. Try another photo, or enter items by hand.";

export function useReceiptScan(): UseReceiptScanReturn {
    const upload = useHttp<{ receipt: File | null }>({ receipt: null });
    const reread = useHttp();
    const [scanning, setScanning] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const run = useCallback(
        async (
            request: () => Promise<unknown>,
        ): Promise<ReceiptScanResult | null> => {
            setScanning(true);
            setError(null);

            try {
                return (await request()) as ReceiptScanResult;
            } catch {
                setError(scanFailedMessage);

                return null;
            } finally {
                setScanning(false);
            }
        },
        [],
    );

    const { setData, submit: submitUpload } = upload;
    const { submit: submitRescan } = reread;

    const scan = useCallback(
        (receipt: File) => {
            setData('receipt', receipt);

            return run(() => submitUpload(store()));
        },
        [run, setData, submitUpload],
    );

    // Reads a photo the server already has, so nothing is uploaded again.
    const rescan = useCallback(
        (action: RescanAction) => run(() => submitRescan(action)),
        [run, submitRescan],
    );

    return { scanning, error, scan, rescan };
}
