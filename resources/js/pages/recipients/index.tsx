import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { RecipientData } from '@/components/recipient-row';
import RecipientRow from '@/components/recipient-row';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/recipients';

export default function RecipientsIndex({
    recipients,
}: {
    recipients: RecipientData[];
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        phone: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(store.url(), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    return (
        <>
            <Head title="People" />

            <div className="flex flex-col gap-4">
                <Heading
                    title="People"
                    description="Everyone you've split with, saved for next time"
                />

                {recipients.length > 0 ? (
                    <ul className="bg-card overflow-hidden rounded-xl border">
                        {recipients.map((recipient) => (
                            <RecipientRow
                                key={recipient.id}
                                recipient={recipient}
                            />
                        ))}
                    </ul>
                ) : (
                    <div className="border-input flex flex-col items-center gap-1 rounded-xl border border-dashed px-6 py-8 text-center">
                        <p className="font-bold">
                            Add the people you split with
                        </p>
                        <p className="text-muted-foreground text-sm">
                            Save them once and pick them on every bill. You can
                            also add people from a bill.
                        </p>
                    </div>
                )}

                <span className="text-muted-foreground -mb-2 text-[13px] font-bold">
                    Add someone
                </span>

                <form
                    onSubmit={submit}
                    className="bg-card grid gap-2.5 rounded-xl border p-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-start"
                >
                    <div className="grid gap-1">
                        <Label htmlFor="name" className="sr-only">
                            Name
                        </Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            placeholder="Name"
                            required
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-1">
                        <Label htmlFor="email" className="sr-only">
                            Email
                        </Label>
                        <Input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(event) =>
                                setData('email', event.target.value)
                            }
                            placeholder="Email (optional)"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-1">
                        <Label htmlFor="phone" className="sr-only">
                            Phone
                        </Label>
                        <Input
                            id="phone"
                            type="tel"
                            value={data.phone}
                            onChange={(event) =>
                                setData('phone', event.target.value)
                            }
                            placeholder="Phone (optional)"
                        />
                        <InputError message={errors.phone} />
                    </div>

                    <Button type="submit" disabled={processing}>
                        <Plus />
                        Add
                    </Button>
                </form>
            </div>
        </>
    );
}
