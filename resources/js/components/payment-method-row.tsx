import { router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { providerMonogram } from '@/components/payable-method-list';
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
            <li className="border-divider border-t first:border-t-0">
                <form onSubmit={save} className="grid gap-2.5 p-4">
                    <div className="grid grid-cols-[8.5rem_1fr] gap-2">
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`provider-${method.id}`}
                                className="sr-only"
                            >
                                Provider
                            </Label>
                            <Select
                                value={data.provider}
                                onValueChange={(value) =>
                                    setData('provider', value)
                                }
                            >
                                <SelectTrigger
                                    id={`provider-${method.id}`}
                                    className="w-full"
                                >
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
                            <Label
                                htmlFor={`handle-${method.id}`}
                                className="sr-only"
                            >
                                Handle
                            </Label>
                            <Input
                                id={`handle-${method.id}`}
                                value={data.handle}
                                onChange={(event) =>
                                    setData('handle', event.target.value)
                                }
                                placeholder="@handle or link"
                                className="font-mono"
                                required
                            />
                            <InputError message={errors.handle} />
                        </div>
                    </div>

                    <div className="grid gap-1">
                        <Label
                            htmlFor={`label-${method.id}`}
                            className="sr-only"
                        >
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
        <li className="border-divider flex items-center gap-3 border-t py-3.5 pr-1.5 pl-4 first:border-t-0">
            <span className="bg-muted flex size-11 shrink-0 items-center justify-center rounded-lg text-base font-extrabold">
                {providerMonogram(method.provider, method.provider_label)}
            </span>
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="text-[15px] font-extrabold">
                    {method.provider_label}
                </span>
                <span className="text-foreground/75 truncate font-mono text-[13px]">
                    {method.handle}
                    {method.label && (
                        <span className="text-muted-foreground font-sans">
                            {' '}
                            · {method.label}
                        </span>
                    )}
                </span>
            </span>

            {method.is_default ? (
                <span className="bg-success-soft text-success-strong rounded-full px-2.5 py-1.5 text-xs font-extrabold">
                    Default
                </span>
            ) : (
                <button
                    type="button"
                    onClick={makeDefault}
                    className="border-input bg-card hover:bg-accent h-9 rounded-full border px-3 text-[13px] font-bold whitespace-nowrap transition-colors"
                >
                    Make default
                </button>
            )}

            <Button
                type="button"
                size="icon"
                variant="ghost"
                className="text-muted-foreground rounded-full"
                onClick={() => setEditing(true)}
            >
                <Pencil />
                <span className="sr-only">Edit {method.provider_label}</span>
            </Button>
        </li>
    );
}
