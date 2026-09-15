import { router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, update } from '@/routes/recipients';

export type RecipientData = {
    id: string;
    name: string;
    email: string | null;
    phone: string | null;
    bill_count: number;
};

export default function RecipientRow({
    recipient,
}: {
    recipient: RecipientData;
}) {
    const [editing, setEditing] = useState(false);

    const { data, setData, patch, processing, errors, reset } = useForm({
        name: recipient.name,
        email: recipient.email ?? '',
        phone: recipient.phone ?? '',
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        patch(update.url(recipient.id), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    const cancel = () => {
        reset();
        setEditing(false);
    };

    const remove = () => {
        router.delete(destroy.url(recipient.id), { preserveScroll: true });
    };

    if (editing) {
        return (
            <form
                onSubmit={save}
                className="grid gap-3 border-b p-4 last:border-b-0 sm:grid-cols-[1fr_1fr_1fr_auto]"
            >
                <div className="grid gap-1">
                    <Label htmlFor={`name-${recipient.id}`} className="sr-only">
                        Name
                    </Label>
                    <Input
                        id={`name-${recipient.id}`}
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
                    <Label
                        htmlFor={`email-${recipient.id}`}
                        className="sr-only"
                    >
                        Email
                    </Label>
                    <Input
                        id={`email-${recipient.id}`}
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
                    <Label
                        htmlFor={`phone-${recipient.id}`}
                        className="sr-only"
                    >
                        Phone
                    </Label>
                    <Input
                        id={`phone-${recipient.id}`}
                        type="tel"
                        value={data.phone}
                        onChange={(event) =>
                            setData('phone', event.target.value)
                        }
                        placeholder="Phone (optional)"
                    />
                    <InputError message={errors.phone} />
                </div>

                <div className="flex items-start gap-2">
                    <Button type="submit" size="sm" disabled={processing}>
                        Save
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={cancel}
                    >
                        Cancel
                    </Button>
                </div>
            </form>
        );
    }

    return (
        <div className="flex items-center justify-between gap-4 border-b p-4 last:border-b-0">
            <div className="min-w-0">
                <p className="font-medium">{recipient.name}</p>
                <p className="text-muted-foreground truncate text-sm">
                    {[recipient.email, recipient.phone]
                        .filter(Boolean)
                        .join(' · ') || 'No contact info saved'}
                    {' · '}
                    {recipient.bill_count}{' '}
                    {recipient.bill_count === 1 ? 'bill' : 'bills'}
                </p>
            </div>

            <div className="flex shrink-0 items-center gap-1">
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    onClick={() => setEditing(true)}
                >
                    <Pencil />
                    <span className="sr-only">Edit</span>
                </Button>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    onClick={remove}
                >
                    <Trash2 />
                    <span className="sr-only">Remove</span>
                </Button>
            </div>
        </div>
    );
}
