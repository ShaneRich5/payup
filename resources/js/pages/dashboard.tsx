import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';

export default function Dashboard() {
    return (
        <>
            <Head title="Dashboard" />
            <Heading
                title="Your bills"
                description="Split a restaurant bill and see how everyone can pay you back."
            />
            <div className="border-border text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                No bills yet.
            </div>
        </>
    );
}
