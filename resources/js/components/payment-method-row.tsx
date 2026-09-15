import { router, useForm } from '@inertiajs/react';
import { Pencil, Star, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { destroy, update } from '@/routes/payment-methods';

export type ProviderOption = { value: string; label: string };

export type PaymentMethodData = {
    id: string;
    provider: string;
    provider_label: string;
    handle: string;
    label: string | null;
    is_default: boolean;
};

type Props = {
    method: PaymentMethodData;
    providers: ProviderOption[];
};

export default function PaymentMethodRow({ method, providers }: Props) {
    const [editing, setEditing] = useState(false);

    const { data, setData, patch, processing, errors, reset } = useForm({
        provider: method.provider,
        handle: method.handle,
        label: method.label ?? '',
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        patch(update.url(method.id), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    const cancel = () => {
        reset();
        setEditing(false);
    };

    const makeDefault = () => {
        router.patch(
            update.url(method.id),
            {
                provider: method.provider,
                handle: method.handle,
                label: method.label ?? '',
                is_default: true,
            },
            { preserveScroll: true },
        );
    };

    const remove = () => {
        router.delete(destroy.url(method.id), { preserveScroll: true });
    };

    if (editing) {
        return (
            <form
                onSubmit={save}
                className="grid gap-3 border-b p-4 last:border-b-0 sm:grid-cols-[9rem_1fr_1fr_auto]"
            >
                <div className="grid gap-1">
                    <Label
                        htmlFor={`provider-${method.id}`}
                        className="sr-only"
                    >
                        Provider
                    </Label>
                    <Select
                        value={data.provider}
                        onValueChange={(value) => setData('provider', value)}
                    >
                        <SelectTrigger id={`provider-${method.id}`}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {providers.map((provider) => (
                                <SelectItem
                                    key={provider.value}
                                    value={provider.value}
                                >
                                    {provider.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.provider} />
                </div>

                <div className="grid gap-1">
                    <Label htmlFor={`handle-${method.id}`} className="sr-only">
                        Handle
                    </Label>
                    <Input
                        id={`handle-${method.id}`}
                        value={data.handle}
                        onChange={(event) =>
                            setData('handle', event.target.value)
                        }
                        placeholder="@handle or link"
                        required
                    />
                    <InputError message={errors.handle} />
                </div>

                <div className="grid gap-1">
                    <Label htmlFor={`label-${method.id}`} className="sr-only">
                        Label
                    </Label>
                    <Input
                        id={`label-${method.id}`}
                        value={data.label}
                        onChange={(event) =>
                            setData('label', event.target.value)
                        }
                        placeholder="Label (optional)"
                    />
                    <InputError message={errors.label} />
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
                <div className="flex items-center gap-2">
                    <p className="font-medium">{method.provider_label}</p>
                    {method.is_default && (
                        <Badge variant="secondary">Default</Badge>
                    )}
                </div>
                <p className="text-muted-foreground truncate text-sm">
                    {method.handle}
                    {method.label && ` · ${method.label}`}
                </p>
            </div>

            <div className="flex shrink-0 items-center gap-1">
                {!method.is_default && (
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        onClick={makeDefault}
                        title="Make default"
                    >
                        <Star />
                        <span className="sr-only">Make default</span>
                    </Button>
                )}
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
