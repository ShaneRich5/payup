import { Head } from '@inertiajs/react';
import { BillForm, blankLineItem, todayIso } from '@/components/bill-form';
import Heading from '@/components/heading';
import { store } from '@/routes/bills';

export default function CreateBill() {
    return (
        <>
            <Head title="New bill" />

            <Heading
                title="New bill"
                description="Enter the receipt by hand. Scanning a photo comes later."
            />

            <BillForm
                action={store()}
                submitLabel="Save bill"
                initialValues={{
                    merchant_name: '',
                    occurred_on: todayIso(),
                    line_items: [blankLineItem()],
                }}
            />
        </>
    );
}
