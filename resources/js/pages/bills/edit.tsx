import { Head } from '@inertiajs/react';
import type { BillFormValues } from '@/components/bill-form';
import { BillForm } from '@/components/bill-form';
import PageHeader from '@/components/page-header';
import { show, update } from '@/routes/bills';

type EditableBill = BillFormValues & { id: string };

export default function EditBill({ bill }: { bill: EditableBill }) {
    return (
        <>
            <Head title={`Edit ${bill.title}`} />

            <PageHeader
                backHref={show(bill.id)}
                backLabel="Back to bill"
                title="Edit bill"
                description={bill.title}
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
