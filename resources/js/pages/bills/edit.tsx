import { Head } from '@inertiajs/react';
import type { BillFormValues } from '@/components/bill-form';
import { BillForm } from '@/components/bill-form';
import Heading from '@/components/heading';
import { update } from '@/routes/bills';

type EditableBill = BillFormValues & { id: number };

export default function EditBill({ bill }: { bill: EditableBill }) {
    return (
        <>
            <Head title={`Edit ${bill.merchant_name}`} />

            <Heading
                title="Edit bill"
                description="Correct the merchant, the date, or any of the items."
            />

            <BillForm
                action={update(bill.id)}
                submitLabel="Save changes"
                initialValues={{
                    merchant_name: bill.merchant_name,
                    occurred_on: bill.occurred_on,
                    line_items: bill.line_items,
                }}
            />
        </>
    );
}
