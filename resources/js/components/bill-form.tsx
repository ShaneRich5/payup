import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/utils';

export type LineItemInput = {
    name: string;
    quantity: string;
    unit_price: string;
};

export type BillFormValues = {
    merchant_name: string;
    occurred_on: string;
    line_items: LineItemInput[];
};

type Props = {
    action: { url: string; method: 'post' | 'patch' };
    initialValues: BillFormValues;
    submitLabel: string;
};

export function blankLineItem(): LineItemInput {
    return { name: '', quantity: '1', unit_price: '' };
}

// The server compares against its own "today", so seed from the local date
// parts rather than toISOString(), which would shift by a day near midnight.
export function todayIso(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

function subtotalCents(lineItems: LineItemInput[]): number {
    return lineItems.reduce((total, lineItem) => {
        const price = Math.round(Number(lineItem.unit_price) * 100);
        const quantity = Number(lineItem.quantity);

        if (!Number.isFinite(price) || !Number.isFinite(quantity)) {
            return total;
        }

        return total + price * quantity;
    }, 0);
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

    const updateLineItem = (index: number, patch: Partial<LineItemInput>) => {
        setData(
            'line_items',
            data.line_items.map((lineItem, current) =>
                current === index ? { ...lineItem, ...patch } : lineItem,
            ),
        );
    };

    const removeLineItem = (index: number) => {
        setData(
            'line_items',
            data.line_items.filter((_, current) => current !== index),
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
                    <Label htmlFor="merchant_name">Where</Label>
                    <Input
                        id="merchant_name"
                        value={data.merchant_name}
                        onChange={(event) =>
                            setData('merchant_name', event.target.value)
                        }
                        placeholder="Restaurant name"
                        autoFocus
                        required
                    />
                    <InputError message={errors.merchant_name} />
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
                <div className="flex items-center justify-between">
                    <h2 className="text-base font-medium">Items</h2>
                    <span className="text-muted-foreground text-sm tabular-nums">
                        Subtotal {formatMoney(subtotalCents(data.line_items))}
                    </span>
                </div>

                <InputError message={errors.line_items} />

                <ul className="space-y-3">
                    {data.line_items.map((lineItem, index) => (
                        <li
                            key={index}
                            className="grid grid-cols-[1fr_4rem_5.5rem_auto] items-start gap-2"
                        >
                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`line_items.${index}.name`}
                                    className="sr-only"
                                >
                                    Item name
                                </Label>
                                <Input
                                    id={`line_items.${index}.name`}
                                    value={lineItem.name}
                                    onChange={(event) =>
                                        updateLineItem(index, {
                                            name: event.target.value,
                                        })
                                    }
                                    placeholder="Item"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `line_items.${index}.name`,
                                    )}
                                />
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`line_items.${index}.quantity`}
                                    className="sr-only"
                                >
                                    Quantity
                                </Label>
                                <Input
                                    id={`line_items.${index}.quantity`}
                                    type="number"
                                    min={1}
                                    value={lineItem.quantity}
                                    onChange={(event) =>
                                        updateLineItem(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                    className="text-center tabular-nums"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `line_items.${index}.quantity`,
                                    )}
                                />
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`line_items.${index}.unit_price`}
                                    className="sr-only"
                                >
                                    Price
                                </Label>
                                <Input
                                    id={`line_items.${index}.unit_price`}
                                    inputMode="decimal"
                                    value={lineItem.unit_price}
                                    onChange={(event) =>
                                        updateLineItem(index, {
                                            unit_price: event.target.value,
                                        })
                                    }
                                    placeholder="0.00"
                                    className="text-right tabular-nums"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `line_items.${index}.unit_price`,
                                    )}
                                />
                            </div>

                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() => removeLineItem(index)}
                                disabled={data.line_items.length === 1}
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
                        setData('line_items', [
                            ...data.line_items,
                            blankLineItem(),
                        ])
                    }
                >
                    <Plus />
                    Add item
                </Button>
            </div>

            <Button type="submit" disabled={processing}>
                {processing ? 'Saving...' : submitLabel}
            </Button>
        </form>
    );
}
