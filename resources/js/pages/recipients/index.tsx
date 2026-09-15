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

            <div className="space-y-6">
                <Heading
                    title="People"
                    description="Everyone you've split a bill with. Add someone here or from a bill — either way, they're saved for next time."
                />

                {recipients.length > 0 ? (
                    <div className="border-border overflow-hidden rounded-lg border">
                        {recipients.map((recipient) => (
                            <RecipientRow
                                key={recipient.id}
                                recipient={recipient}
                            />
                        ))}
                    </div>
                ) : (
                    <p className="text-muted-foreground text-sm">
                        Nobody yet. Add someone below, or from a bill.
                    </p>
                )}

                <form
                    onSubmit={submit}
                    className="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-start"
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
