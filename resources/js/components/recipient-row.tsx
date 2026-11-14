import { router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PersonAvatar from '@/components/person-avatar';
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
            <li className="border-divider border-t first:border-t-0">
                <form onSubmit={save} className="grid gap-2.5 p-4">
                    <div className="grid gap-1">
                        <Label
                            htmlFor={`name-${recipient.id}`}
                            className="sr-only"
                        >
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

                    <div className="flex items-center gap-2">
                        <Button type="submit" disabled={processing}>
                            Save
                        </Button>
                        <Button type="button" variant="ghost" onClick={cancel}>
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive hover:text-destructive ml-auto"
                            onClick={remove}
                        >
                            <Trash2 />
                            Remove
                        </Button>
                    </div>
                </form>
            </li>
        );
    }

    return (
        <li className="border-divider flex items-center gap-3 border-t py-3 pr-1.5 pl-4 first:border-t-0">
            <PersonAvatar name={recipient.name} />
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="truncate text-[15px] font-bold">
                    {recipient.name}
                </span>
                <span className="text-muted-foreground truncate text-[13px]">
                    {[recipient.email, recipient.phone]
                        .filter(Boolean)
                        .join(' · ') || 'Link only — no contact saved'}
                </span>
            </span>
            <span className="text-muted-foreground shrink-0 text-[13px] font-semibold">
                {recipient.bill_count}{' '}
                {recipient.bill_count === 1 ? 'bill' : 'bills'}
            </span>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                className="text-muted-foreground rounded-full"
                onClick={() => setEditing(true)}
            >
                <Pencil />
                <span className="sr-only">Edit {recipient.name}</span>
            </Button>
        </li>
    );
}
