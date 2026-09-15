import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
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
import { preview, store } from '@/routes/payment-methods';

type Props = {
    paymentMethods: PaymentMethodData[];
    providers: ProviderOption[];
};

export default function PaymentMethods({ paymentMethods, providers }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        provider: providers[0]?.value ?? '',
        handle: '',
        label: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(store.url(), {
            preserveScroll: true,
            onSuccess: () => reset('handle', 'label'),
        });
    };

    return (
        <>
            <Head title="Payment methods" />

            <div className="space-y-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title="Payment methods"
                        description="How people splitting a bill with you can pay you back. These are public handles, not credentials — never enter a password or account number here."
                    />
                    <Button asChild size="sm" variant="outline">
                        <Link href={preview()}>
                            <Eye />
                            Preview
                        </Link>
                    </Button>
                </div>

                {paymentMethods.length > 0 ? (
                    <div className="border-border overflow-hidden rounded-lg border">
                        {paymentMethods.map((method) => (
                            <PaymentMethodRow
                                key={method.id}
                                method={method}
                                providers={providers}
                            />
                        ))}
                    </div>
                ) : (
                    <p className="text-muted-foreground text-sm">
                        No payment methods yet. Add one so people can pay you
                        back.
                    </p>
                )}

                <form
                    onSubmit={submit}
                    className="grid gap-3 sm:grid-cols-[9rem_1fr_1fr_auto] sm:items-start"
                >
                    <div className="grid gap-1">
                        <Label htmlFor="provider" className="sr-only">
                            Provider
                        </Label>
                        <Select
                            value={data.provider}
                            onValueChange={(value) =>
                                setData('provider', value)
                            }
                        >
                            <SelectTrigger id="provider">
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
                                setData('handle', event.target.value)
                            }
                            placeholder="@handle or link"
                            required
                        />
                        <InputError message={errors.handle} />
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

                    <Button type="submit" disabled={processing}>
                        <Plus />
                        Add
                    </Button>
                </form>
            </div>
        </>
    );
}
