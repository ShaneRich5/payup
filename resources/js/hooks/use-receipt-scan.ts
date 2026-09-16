import { useHttp } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import type { BillItemInput } from '@/components/bill-form';
import { store } from '@/routes/receipt-scans';

type ReceiptScanResponse = {
    items: BillItemInput[];
};

export type UseReceiptScanReturn = {
    scanning: boolean;
    error: string | null;
    scan: (receipt: File) => Promise<BillItemInput[] | null>;
};

export function useReceiptScan(): UseReceiptScanReturn {
    const { setData, submit } = useHttp<{ receipt: File | null }>({
        receipt: null,
    });
    const [scanning, setScanning] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const scan = useCallback(
        async (receipt: File): Promise<BillItemInput[] | null> => {
            setScanning(true);
            setError(null);
            setData('receipt', receipt);

            try {
                const { items } = (await submit(store())) as ReceiptScanResponse;

                return items;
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
