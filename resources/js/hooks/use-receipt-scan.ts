import { useHttp } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import type { BillItemInput } from '@/components/bill-form';
import { store } from '@/routes/receipt-scans';

export type ReceiptScanResult = {
    items: BillItemInput[];
    tax: string;
    tip: string;
};

export type UseReceiptScanReturn = {
    scanning: boolean;
    error: string | null;
    scan: (receipt: File) => Promise<ReceiptScanResult | null>;
};

export function useReceiptScan(): UseReceiptScanReturn {
    const { setData, submit } = useHttp<{ receipt: File | null }>({
        receipt: null,
    });
    const [scanning, setScanning] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const scan = useCallback(
        async (receipt: File): Promise<ReceiptScanResult | null> => {
            setScanning(true);
            setError(null);
            setData('receipt', receipt);

            try {
                return (await submit(store())) as ReceiptScanResult;
            } catch {
                setError(
                    "Couldn't read that receipt. Try another photo, or enter items by hand.",
                );

                return null;
            } finally {
                setScanning(false);
            }
        },
        [setData, submit],
    );

    return { scanning, error, scan };
}
