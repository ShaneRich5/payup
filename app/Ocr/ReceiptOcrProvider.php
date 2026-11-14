<?php

namespace App\Ocr;

/**
 * A single adapter boundary between bill creation and whichever OCR provider
 * reads a receipt image. Swappable without touching the bill-creation flow;
 * see docs/architecture.md#ocr-sits-behind-an-adapter.
 */
interface ReceiptOcrProvider
{
    /**
     * Read a receipt photo already stored on the receipts disk.
     *
     * @param  string  $receiptPath  A path on `config('filesystems.receipts_disk')`.
     */
    public function scan(string $receiptPath): ReceiptScanResult;
}
