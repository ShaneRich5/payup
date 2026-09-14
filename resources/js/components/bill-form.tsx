import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/utils';

export type BillItemInput = {
    description: string;
    quantity: string;
    unit_price: string;
};

export type BillFormValues = {
    title: string;
    occurred_on: string;
    tax: string;
    tip: string;
    items: BillItemInput[];
};

type Props = {
    action: { url: string; method: 'post' | 'patch' };
    initialValues: BillFormValues;
    submitLabel: string;
};

export function blankBillItem(): BillItemInput {
    return { description: '', quantity: '1', unit_price: '' };
}

// The server compares against its own "today", so seed from the local date
// parts rather than toISOString(), which would shift by a day near midnight.
export function todayIso(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

function toCents(amount: string): number {
    const cents = Math.round(Number(amount) * 100);

    return Number.isFinite(cents) ? cents : 0;
}

function toCount(quantity: string): number {
    const count = Number(quantity);

    return Number.isFinite(count) ? count : 0;
}

function subtotalCents(items: BillItemInput[]): number {
    return items.reduce(
        (total, item) =>
            total + toCents(item.unit_price) * toCount(item.quantity),
        0,
    );
}

export function BillForm({ action, initialValues, submitLabel }: Props) {
    const {
        data,
        setData,
        submit: submitForm,
        processing,
        errors,
    } = useForm(initialValues);

    const errorFor = (key: string): string | undefined =>
        (errors as Record<string, string | undefined>)[key];

    const subtotal = subtotalCents(data.items);
    const total = subtotal + toCents(data.tax) + toCents(data.tip);

    const updateItem = (index: number, patch: Partial<BillItemInput>) => {
        setData(
            'items',
            data.items.map((item, current) =>
                current === index ? { ...item, ...patch } : item,
            ),
        );
    };

    const removeItem = (index: number) => {
        setData(
            'items',
            data.items.filter((_, current) => current !== index),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        submitForm(action);
    };

    return (
        <form onSubmit={submit} className="space-y-8">
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="title">Where</Label>
                    <Input
                        id="title"
                        value={data.title}
                        onChange={(event) =>
                            setData('title', event.target.value)
                        }
                        placeholder="Restaurant name"
                        autoFocus
                        required
                    />
                    <InputError message={errors.title} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="occurred_on">When</Label>
                    <Input
                        id="occurred_on"
                        type="date"
                        value={data.occurred_on}
                        onChange={(event) =>
                            setData('occurred_on', event.target.value)
                        }
                        required
                    />
                    <InputError message={errors.occurred_on} />
                </div>
            </div>

            <div className="space-y-4">
                <h2 className="text-base font-medium">Items</h2>

                <InputError message={errors.items} />

                <ul className="space-y-3">
                    {data.items.map((item, index) => (
                        <li
                            key={index}
                            className="grid grid-cols-[1fr_4rem_5.5rem_auto] items-start gap-2"
                        >
                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`items.${index}.description`}
                                    className="sr-only"
                                >
                                    Item name
                                </Label>
                                <Input
                                    id={`items.${index}.description`}
                                    value={item.description}
                                    onChange={(event) =>
                                        updateItem(index, {
                                            description: event.target.value,
                                        })
                                    }
                                    placeholder="Item"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `items.${index}.description`,
                                    )}
                                />
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`items.${index}.quantity`}
                                    className="sr-only"
                                >
                                    Quantity
                                </Label>
                                <Input
                                    id={`items.${index}.quantity`}
                                    type="number"
                                    min={1}
                                    value={item.quantity}
                                    onChange={(event) =>
                                        updateItem(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                    className="text-center tabular-nums"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `items.${index}.quantity`,
                                    )}
                                />
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`items.${index}.unit_price`}
                                    className="sr-only"
                                >
                                    Price
                                </Label>
                                <Input
                                    id={`items.${index}.unit_price`}
                                    inputMode="decimal"
                                    value={item.unit_price}
                                    onChange={(event) =>
                                        updateItem(index, {
                                            unit_price: event.target.value,
                                        })
                                    }
                                    placeholder="0.00"
                                    className="text-right tabular-nums"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `items.${index}.unit_price`,
                                    )}
                                />
                            </div>

                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() => removeItem(index)}
                                disabled={data.items.length === 1}
                            >
                                <Trash2 />
                                <span className="sr-only">
                                    Remove item {index + 1}
                                </span>
                            </Button>
                        </li>
                    ))}
                </ul>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        setData('items', [...data.items, blankBillItem()])
                    }
                >
                    <Plus />
                    Add item
                </Button>
            </div>

            <div className="border-border space-y-3 border-t pt-6">
                <div className="flex items-baseline justify-between gap-4 text-sm">
                    <span className="text-muted-foreground">Subtotal</span>
                    <span className="tabular-nums">
                        {formatMoney(subtotal)}
                    </span>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="tax">Tax</Label>
                        <Input
                            id="tax"
                            inputMode="decimal"
                            value={data.tax}
                            onChange={(event) =>
                                setData('tax', event.target.value)
                            }
                            placeholder="0.00"
                            className="text-right tabular-nums"
                        />
                        <InputError message={errors.tax} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="tip">Tip</Label>
                        <Input
                            id="tip"
                            inputMode="decimal"
                            value={data.tip}
                            onChange={(event) =>
                                setData('tip', event.target.value)
                            }
                            placeholder="0.00"
                            className="text-right tabular-nums"
                        />
                        <InputError message={errors.tip} />
                    </div>
                </div>

                <div className="flex items-baseline justify-between gap-4 font-medium">
                    <span>Total</span>
                    <span className="tabular-nums">{formatMoney(total)}</span>
                </div>
            </div>

            <Button type="submit" disabled={processing}>
                {processing ? 'Saving...' : submitLabel}
            </Button>
        </form>
    );
}
