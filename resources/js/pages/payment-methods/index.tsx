import { Head, Link, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type {
    PaymentMethodData,
    ProviderOption,
} from '@/components/payment-method-row';
import PaymentMethodRow from '@/components/payment-method-row';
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
import { formatMoney } from '@/lib/utils';
import { preview, store } from '@/routes/payment-methods';

type Props = {
    paymentMethods: PaymentMethodData[];
    providers: ProviderOption[];
};

export default function PaymentMethods({ paymentMethods, providers }: Props) {
    const [isAdding, setIsAdding] = useState(paymentMethods.length === 0);

    const { data, setData, post, processing, errors, reset } = useForm({
        provider: providers[0]?.value ?? '',
        handle: '',
        label: '',
    });

    const defaultMethod =
        paymentMethods.find((method) => method.is_default) ?? paymentMethods[0];

    const startAdding = (provider: string) => {
        setData('provider', provider);
        setIsAdding(true);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                reset('handle', 'label');
                setIsAdding(false);
            },
        });
    };

    return (
        <>
            <Head title="Get paid" />

            <Heading
                title="Get paid"
                description="How people can pay you back"
            />

            <div className="flex flex-col gap-4">
                {paymentMethods.length === 0 && (
                    <div className="border-input flex flex-col items-center gap-1 rounded-xl border border-dashed px-6 py-8 text-center">
                        <p className="font-bold">Add how people pay you</p>
                        <p className="text-muted-foreground text-sm">
                            Everyone you send a request to sees these, with your
                            amount filled in. You need at least one before
                            sending requests.
                        </p>
                    </div>
                )}

                {paymentMethods.length > 0 && (
                    <ul className="bg-card overflow-hidden rounded-xl border">
                        {paymentMethods.map((method) => (
                            <PaymentMethodRow
                                key={method.id}
                                method={method}
                                providers={providers}
                            />
                        ))}
                    </ul>
                )}

                <section className="flex flex-col gap-2">
                    <span className="text-muted-foreground text-[13px] font-bold">
                        {paymentMethods.length === 0
                            ? 'Add your first way to get paid'
                            : 'Add another'}
                    </span>

                    {isAdding ? (
                        <form
                            onSubmit={submit}
                            className="bg-card grid gap-2.5 rounded-xl border p-4"
                        >
                            <div className="grid grid-cols-[8.5rem_1fr] gap-2">
                                <div className="grid gap-1">
                                    <Label
                                        htmlFor="provider"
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
                                            id="provider"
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
                                    <Label htmlFor="handle" className="sr-only">
                                        Handle
                                    </Label>
                                    <Input
                                        id="handle"
                                        value={data.handle}
                                        onChange={(event) =>
                                            setData(
                                                'handle',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="@handle or link"
                                        className="font-mono"
                                        autoFocus={paymentMethods.length > 0}
                                        required
                                    />
                                    <InputError message={errors.handle} />
                                </div>
                            </div>

                            <div className="grid gap-1">
                                <Label htmlFor="label" className="sr-only">
                                    Label
                                </Label>
                                <Input
                                    id="label"
                                    value={data.label}
                                    onChange={(event) =>
                                        setData('label', event.target.value)
                                    }
                                    placeholder="Label (optional)"
                                />
                                <InputError message={errors.label} />
                            </div>

                            <p className="text-muted-foreground text-xs">
                                Public handles only — never a password or
                                account number.
                            </p>

                            <div className="flex gap-2">
                                <Button type="submit" disabled={processing}>
                                    Add
                                </Button>
                                {paymentMethods.length > 0 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => setIsAdding(false)}
                                    >
                                        Cancel
                                    </Button>
                                )}
                            </div>
                        </form>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            {providers.map((provider) => (
                                <button
                                    key={provider.value}
                                    type="button"
                                    onClick={() => startAdding(provider.value)}
                                    className="border-input hover:bg-card h-11 rounded-full border border-dashed px-4 text-sm font-bold transition-colors"
                                >
                                    + {provider.label}
                                </button>
                            ))}
                        </div>
                    )}
                </section>

                <section className="bg-ink text-ink-foreground flex flex-col gap-3.5 rounded-2xl p-4.5">
                    <div className="flex flex-col gap-1">
                        <span className="text-base font-extrabold">
                            See what payers see
                        </span>
                        <span className="text-ink-muted text-[13px]">
                            Your default shows first. Try a preview link on your
                            own phone before sending a real request.
                        </span>
                    </div>

                    <div
                        aria-hidden="true"
                        className="flex flex-col gap-2 rounded-lg bg-white p-3.5 text-[#111512]"
                    >
                        <span className="text-center text-xs text-[#5B635D]">
                            You're being asked for
                        </span>
                        <span className="text-center font-mono text-[26px] font-semibold">
                            {formatMoney(2000)}
                        </span>
                        {defaultMethod ? (
                            <span className="flex h-9 items-center gap-1.5 rounded-[10px] px-2.5 text-[13px] font-bold shadow-[inset_0_0_0_2px_#0B6E4F]">
                                {defaultMethod.provider_label}
                                <span className="truncate font-medium text-[#5B635D]">
                                    {defaultMethod.handle}
                                </span>
                            </span>
                        ) : (
                            <span className="flex h-9 items-center justify-center rounded-[10px] text-[13px] text-[#5B635D] shadow-[inset_0_0_0_1px_#DADDD7]">
                                No methods yet
                            </span>
                        )}
                        <span className="h-7.5 rounded-[10px] shadow-[inset_0_0_0_1px_#DADDD7]" />
                    </div>

                    <Button asChild className="h-12">
                        <Link href={preview()}>Open preview</Link>
                    </Button>
                </section>

                <p className="text-muted-foreground flex items-start gap-2 px-0.5 text-[13px]">
                    <Lock className="mt-0.5 size-4 shrink-0" />
                    Only people you send a request to can see these handles.
                </p>
            </div>
        </>
    );
}
