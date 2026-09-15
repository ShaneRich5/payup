import { Head } from '@inertiajs/react';
import type { BillFormValues } from '@/components/bill-form';
import { BillForm } from '@/components/bill-form';
import Heading from '@/components/heading';
import { update } from '@/routes/bills';

type EditableBill = BillFormValues & { id: string };

export default function EditBill({ bill }: { bill: EditableBill }) {
    return (
        <>
            <Head title={`Edit ${bill.title}`} />

            <Heading
                title="Edit bill"
                description="Correct the name, the date, the items, or the tax and tip."
            />

            <BillForm
                action={update(bill.id)}
                submitLabel="Save changes"
                initialValues={{
                    title: bill.title,
                    occurred_on: bill.occurred_on,
                    tax: bill.tax,
                    tip: bill.tip,
                    items: bill.items,
                    modifiers: bill.modifiers,
                }}
            />
        </>
    );
}
