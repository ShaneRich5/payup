import { Head } from '@inertiajs/react';
import { BillForm, blankBillItem, todayIso } from '@/components/bill-form';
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
                    title: '',
                    occurred_on: todayIso(),
                    tax: '',
                    tip: '',
                    items: [blankBillItem()],
                    modifiers: [],
                }}
            />
        </>
    );
}
