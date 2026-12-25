import { useForm } from '@inertiajs/react';
import { CornerDownRight, Plus, Trash2, X } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import ReceiptScanSuggestions from '@/components/receipt-scan-suggestions';
import StickyFooter from '@/components/sticky-footer';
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
import { cn, formatMoney } from '@/lib/utils';

export type BillItemModifierInput = {
    description: string;
    amount: string;
};

export type BillItemInput = {
    /** Set on items already saved, so an edit keeps their splits. */
    id?: string;
    description: string;
    quantity: string;
    unit_price: string;
    modifiers: BillItemModifierInput[];
};

export type BillModifierCalculationType = 'fixed' | 'percentage';
export type BillModifierOperation = 'add' | 'subtract';
export type BillModifierStage = 'pre_total' | 'post_total';

export type BillModifierInput = {
    name: string;
    calculation_type: BillModifierCalculationType;
    operation: BillModifierOperation;
    stage_applied_to: BillModifierStage;
    value: string;
};

export type BillFormValues = {
    title: string;
    occurred_on: string;
    tax: string;
    tip: string;
    items: BillItemInput[];
    modifiers: BillModifierInput[];
};

// What a receipt scan read, offered to a form that may already hold edits.
export type BillFormSuggestion = {
    items: BillItemInput[];
    tax: string;
    tip: string;
};

type Props = {
    action: { url: string; method: 'post' | 'patch' };
    initialValues: BillFormValues;
    submitLabel: string;
    // A scanned photo to keep with a new bill.
    receiptUploadId?: string | null;
    // A rescan's result: shown above the form, applied only if the owner asks.
    suggestion?: BillFormSuggestion | null;
    onSuggestionHandled?: () => void;
};

export function blankBillItem(): BillItemInput {
    return { description: '', quantity: '1', unit_price: '', modifiers: [] };
}

export function blankBillModifier(): BillModifierInput {
    return {
        name: '',
        calculation_type: 'fixed',
        operation: 'add',
        stage_applied_to: 'post_total',
        value: '',
    };
}

function blankModifier(): BillItemModifierInput {
    return { description: '', amount: '' };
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

function itemTotalCents(item: BillItemInput): number {
    const modifiersTotal = item.modifiers.reduce(
        (total, modifier) => total + toCents(modifier.amount),
        0,
    );

    return toCents(item.unit_price) * toCount(item.quantity) + modifiersTotal;
}

function subtotalCents(items: BillItemInput[]): number {
    return items.reduce((total, item) => total + itemTotalCents(item), 0);
}

// Mirrors Bill::recalculateTotals() on the server: a percentage is measured
// against the base for its stage, never against a running total, so the order
// of two percentages never changes the answer.
function modifierAmountCents(
    modifier: BillModifierInput,
    baseCents: number,
): number {
    const rate = Number(modifier.value);
    const magnitude =
        modifier.calculation_type === 'percentage'
            ? Math.round((baseCents * (Number.isFinite(rate) ? rate : 0)) / 100)
            : toCents(modifier.value);

    return modifier.operation === 'subtract' ? -magnitude : magnitude;
}

function stageAmountCents(
    modifiers: BillModifierInput[],
    stage: BillModifierStage,
    baseCents: number,
): number {
    return modifiers
        .filter((modifier) => modifier.stage_applied_to === stage)
        .reduce(
            (total, modifier) =>
                total + modifierAmountCents(modifier, baseCents),
            0,
        );
}

const stageLabels: Record<BillModifierStage, string> = {
    pre_total: 'Off the subtotal',
    post_total: 'After the total',
};

function isBlankItem(item: BillItemInput): boolean {
    return item.description.trim() === '' && item.unit_price.trim() === '';
}

export function BillForm({
    action,
    initialValues,
    submitLabel,
    receiptUploadId = null,
    suggestion = null,
    onSuggestionHandled,
}: Props) {
    const {
        data,
        setData,
        submit: submitForm,
        transform,
        processing,
        errors,
    } = useForm(initialValues);

    // Replacing swaps in what the scan read; anything typed by hand is lost,
    // which the button says. Adding keeps every edit and appends the lines.
    const applySuggestion = (mode: 'replace' | 'append') => {
        if (!suggestion) {
            return;
        }

        const kept = data.items.filter((item) => !isBlankItem(item));
        const items =
            mode === 'replace'
                ? suggestion.items
                : [...kept, ...suggestion.items];

        setData((current) => ({
            ...current,
            items: items.length > 0 ? items : [blankBillItem()],
            tax:
                mode === 'replace' && suggestion.tax
                    ? suggestion.tax
                    : current.tax,
            tip:
                mode === 'replace' && suggestion.tip
                    ? suggestion.tip
                    : current.tip,
        }));
        onSuggestionHandled?.();
    };

    const errorFor = (key: string): string | undefined =>
        (errors as Record<string, string | undefined>)[key];

    const subtotal = subtotalCents(data.items);
    const preTotalAdjustments = stageAmountCents(
        data.modifiers,
        'pre_total',
        subtotal,
    );
    const preTotal = subtotal + preTotalAdjustments;
    const postTotalAdjustments = stageAmountCents(
        data.modifiers,
        'post_total',
        preTotal,
    );
    const total =
        preTotal + toCents(data.tax) + toCents(data.tip) + postTotalAdjustments;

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

    const addModifier = (itemIndex: number) => {
        updateItem(itemIndex, {
            modifiers: [...data.items[itemIndex].modifiers, blankModifier()],
        });
    };

    const updateModifier = (
        itemIndex: number,
        modifierIndex: number,
        patch: Partial<BillItemModifierInput>,
    ) => {
        updateItem(itemIndex, {
            modifiers: data.items[itemIndex].modifiers.map(
                (modifier, current) =>
                    current === modifierIndex
                        ? { ...modifier, ...patch }
                        : modifier,
            ),
        });
    };

    const removeModifier = (itemIndex: number, modifierIndex: number) => {
        updateItem(itemIndex, {
            modifiers: data.items[itemIndex].modifiers.filter(
                (_, current) => current !== modifierIndex,
            ),
        });
    };

    const updateBillModifier = (
        index: number,
        patch: Partial<BillModifierInput>,
    ) => {
        setData(
            'modifiers',
            data.modifiers.map((modifier, current) =>
                current === index ? { ...modifier, ...patch } : modifier,
            ),
        );
    };

    const removeBillModifier = (index: number) => {
        setData(
            'modifiers',
            data.modifiers.filter((_, current) => current !== index),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        transform((current) =>
            receiptUploadId
                ? { ...current, receipt_upload_id: receiptUploadId }
                : current,
        );
        submitForm(action);
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            {suggestion && (
                <ReceiptScanSuggestions
                    suggestion={suggestion}
                    onReplace={() => applySuggestion('replace')}
                    onAppend={() => applySuggestion('append')}
                    onDismiss={() => onSuggestionHandled?.()}
                />
            )}

            <section className="bg-card grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="title" className="text-xs font-bold">
                        Where
                    </Label>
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

                <div className="grid gap-1.5">
                    <Label htmlFor="occurred_on" className="text-xs font-bold">
                        When
                    </Label>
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
            </section>

            <section className="bg-card flex flex-col overflow-hidden rounded-xl border">
                <div className="text-muted-foreground flex justify-between px-4 pt-3 pb-2 text-xs font-bold tracking-wider uppercase">
                    <span>Item</span>
                    <span className="mr-12">Qty · Price</span>
                </div>

                {errors.items && (
                    <div className="px-4 pb-2">
                        <InputError message={errors.items} />
                    </div>
                )}

                <ul>
                    {data.items.map((item, index) => (
                        <li
                            key={index}
                            data-tour={index === 0 ? 'items' : undefined}
                            className="border-divider flex flex-col gap-1 border-t py-1.5 pr-1.5 pl-3"
                        >
                            <div className="grid grid-cols-[1fr_3rem_6rem_auto] items-start gap-1.5">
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
                                        className="h-10 border-transparent bg-transparent px-1 text-[15px] font-semibold"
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
                                        className="bg-background h-10 rounded-[10px] border-transparent px-1 text-center font-mono"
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
                                    <div className="bg-background focus-within:ring-ring/50 flex h-10 items-center rounded-[10px] pl-2 focus-within:ring-[3px]">
                                        <span className="text-muted-foreground font-mono text-sm">
                                            $
                                        </span>
                                        <Input
                                            id={`items.${index}.unit_price`}
                                            inputMode="decimal"
                                            value={item.unit_price}
                                            onChange={(event) =>
                                                updateItem(index, {
                                                    unit_price:
                                                        event.target.value,
                                                })
                                            }
                                            placeholder="0.00"
                                            className="h-10 border-transparent bg-transparent pr-2 pl-1 text-right font-mono font-semibold focus-visible:ring-0"
                                            required
                                        />
                                    </div>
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
                                    className="text-muted-foreground size-10 rounded-full"
                                    onClick={() => removeItem(index)}
                                    disabled={data.items.length === 1}
                                >
                                    <Trash2 />
                                    <span className="sr-only">
                                        Remove item {index + 1}
                                    </span>
                                </Button>
                            </div>

                            {item.modifiers.map((modifier, modifierIndex) => (
                                <div
                                    key={modifierIndex}
                                    className="grid grid-cols-[auto_1fr_6rem_auto] items-start gap-1.5 pl-1"
                                >
                                    <CornerDownRight className="text-muted-foreground mt-3 size-4" />
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor={`items.${index}.modifiers.${modifierIndex}.description`}
                                            className="sr-only"
                                        >
                                            Modifier
                                        </Label>
                                        <Input
                                            id={`items.${index}.modifiers.${modifierIndex}.description`}
                                            value={modifier.description}
                                            onChange={(event) =>
                                                updateModifier(
                                                    index,
                                                    modifierIndex,
                                                    {
                                                        description:
                                                            event.target.value,
                                                    },
                                                )
                                            }
                                            placeholder="e.g. Extra cheese"
                                            className="h-10 border-transparent bg-transparent px-1 text-sm"
                                            required
                                        />
                                        <InputError
                                            message={errorFor(
                                                `items.${index}.modifiers.${modifierIndex}.description`,
                                            )}
                                        />
                                    </div>

                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor={`items.${index}.modifiers.${modifierIndex}.amount`}
                                            className="sr-only"
                                        >
                                            Amount
                                        </Label>
                                        <Input
                                            id={`items.${index}.modifiers.${modifierIndex}.amount`}
                                            inputMode="decimal"
                                            value={modifier.amount}
                                            onChange={(event) =>
                                                updateModifier(
                                                    index,
                                                    modifierIndex,
                                                    {
                                                        amount: event.target
                                                            .value,
                                                    },
                                                )
                                            }
                                            placeholder="±0.00"
                                            className="bg-background h-10 rounded-[10px] border-transparent px-2 text-right font-mono text-sm"
                                            required
                                        />
                                        <InputError
                                            message={errorFor(
                                                `items.${index}.modifiers.${modifierIndex}.amount`,
                                            )}
                                        />
                                    </div>

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="text-muted-foreground size-10 rounded-full"
                                        onClick={() =>
                                            removeModifier(index, modifierIndex)
                                        }
                                    >
                                        <X />
                                        <span className="sr-only">
                                            Remove modifier {modifierIndex + 1}
                                        </span>
                                    </Button>
                                </div>
                            ))}

                            <button
                                type="button"
                                className="text-muted-foreground hover:text-foreground self-start px-1 pb-1 text-xs font-semibold transition-colors"
                                onClick={() => addModifier(index)}
                            >
                                + Add-on or discount
                            </button>
                        </li>
                    ))}
                </ul>

                <button
                    type="button"
                    className="border-divider text-primary hover:bg-accent/60 flex h-12 items-center justify-center gap-1.5 border-t text-sm font-bold transition-colors"
                    onClick={() =>
                        setData('items', [...data.items, blankBillItem()])
                    }
                >
                    <Plus className="size-4" strokeWidth={2.4} />
                    Add a line
                </button>
            </section>

            <section data-tour="tax-tip" className="grid grid-cols-2 gap-2.5">
                <div className="bg-card flex flex-col gap-1 rounded-lg border px-3.5 py-3">
                    <Label
                        htmlFor="tax"
                        className="text-muted-foreground text-xs font-bold"
                    >
                        Tax
                    </Label>
                    <div className="flex items-center gap-0.5">
                        <span className="text-muted-foreground font-mono">
                            $
                        </span>
                        <Input
                            id="tax"
                            inputMode="decimal"
                            value={data.tax}
                            onChange={(event) =>
                                setData('tax', event.target.value)
                            }
                            placeholder="0.00"
                            className="h-8 border-transparent bg-transparent px-1 font-mono text-base font-semibold"
                        />
                    </div>
                    <InputError message={errors.tax} />
                </div>

                <div className="bg-card flex flex-col gap-1 rounded-lg border px-3.5 py-3">
                    <Label
                        htmlFor="tip"
                        className="text-muted-foreground text-xs font-bold"
                    >
                        Tip
                    </Label>
                    <div className="flex items-center gap-0.5">
                        <span className="text-muted-foreground font-mono">
                            $
                        </span>
                        <Input
                            id="tip"
                            inputMode="decimal"
                            value={data.tip}
                            onChange={(event) =>
                                setData('tip', event.target.value)
                            }
                            placeholder="0.00"
                            className="h-8 border-transparent bg-transparent px-1 font-mono text-base font-semibold"
                        />
                    </div>
                    <InputError message={errors.tip} />
                </div>
            </section>

            <section className="bg-card flex flex-col gap-3 rounded-xl border p-4">
                <div className="flex flex-col gap-0.5">
                    <h2 className="text-[15px] font-extrabold">
                        Fees &amp; discounts
                    </h2>
                    <p className="text-muted-foreground text-[13px]">
                        Anything that changes the whole bill — a promo code, a
                        delivery fee, a large-party gratuity.
                    </p>
                </div>

                <InputError message={errors.modifiers} />

                {data.modifiers.map((modifier, index) => (
                    <div
                        key={index}
                        className="bg-background/60 flex flex-col gap-2 rounded-lg border p-3"
                    >
                        <div className="grid grid-cols-[1fr_auto] items-start gap-2">
                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`modifiers.${index}.name`}
                                    className="sr-only"
                                >
                                    Adjustment name
                                </Label>
                                <Input
                                    id={`modifiers.${index}.name`}
                                    value={modifier.name}
                                    onChange={(event) =>
                                        updateBillModifier(index, {
                                            name: event.target.value,
                                        })
                                    }
                                    placeholder="e.g. Promo SPRING10"
                                    required
                                />
                                <InputError
                                    message={errorFor(
                                        `modifiers.${index}.name`,
                                    )}
                                />
                            </div>

                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="text-muted-foreground rounded-full"
                                onClick={() => removeBillModifier(index)}
                            >
                                <Trash2 />
                                <span className="sr-only">
                                    Remove adjustment {index + 1}
                                </span>
                            </Button>
                        </div>

                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-[7rem_1fr_11rem]">
                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`modifiers.${index}.operation`}
                                    className="sr-only"
                                >
                                    Adds or subtracts
                                </Label>
                                <Select
                                    value={modifier.operation}
                                    onValueChange={(value) =>
                                        updateBillModifier(index, {
                                            operation:
                                                value as BillModifierOperation,
                                        })
                                    }
                                >
                                    <SelectTrigger
                                        id={`modifiers.${index}.operation`}
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="add">Add</SelectItem>
                                        <SelectItem value="subtract">
                                            Subtract
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errorFor(
                                        `modifiers.${index}.operation`,
                                    )}
                                />
                            </div>

                            <div className="order-last col-span-2 grid gap-1 sm:order-none sm:col-span-1">
                                <Label
                                    htmlFor={`modifiers.${index}.value`}
                                    className="sr-only"
                                >
                                    Amount or percentage
                                </Label>
                                <div className="flex gap-2">
                                    <Input
                                        id={`modifiers.${index}.value`}
                                        inputMode="decimal"
                                        value={modifier.value}
                                        onChange={(event) =>
                                            updateBillModifier(index, {
                                                value: event.target.value,
                                            })
                                        }
                                        placeholder={
                                            modifier.calculation_type ===
                                            'percentage'
                                                ? '10'
                                                : '0.00'
                                        }
                                        className="text-right font-mono"
                                        required
                                    />
                                    <Select
                                        value={modifier.calculation_type}
                                        onValueChange={(value) =>
                                            updateBillModifier(index, {
                                                calculation_type:
                                                    value as BillModifierCalculationType,
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            className="w-20"
                                            aria-label={`Adjustment ${index + 1} unit`}
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="fixed">
                                                $
                                            </SelectItem>
                                            <SelectItem value="percentage">
                                                %
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <InputError
                                    message={errorFor(
                                        `modifiers.${index}.value`,
                                    )}
                                />
                                <InputError
                                    message={errorFor(
                                        `modifiers.${index}.calculation_type`,
                                    )}
                                />
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor={`modifiers.${index}.stage_applied_to`}
                                    className="sr-only"
                                >
                                    When it applies
                                </Label>
                                <Select
                                    value={modifier.stage_applied_to}
                                    onValueChange={(value) =>
                                        updateBillModifier(index, {
                                            stage_applied_to:
                                                value as BillModifierStage,
                                        })
                                    }
                                >
                                    <SelectTrigger
                                        id={`modifiers.${index}.stage_applied_to`}
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="pre_total">
                                            {stageLabels.pre_total}
                                        </SelectItem>
                                        <SelectItem value="post_total">
                                            {stageLabels.post_total}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errorFor(
                                        `modifiers.${index}.stage_applied_to`,
                                    )}
                                />
                            </div>
                        </div>

                        <p className="text-muted-foreground font-mono text-xs">
                            {formatMoney(
                                modifierAmountCents(
                                    modifier,
                                    modifier.stage_applied_to === 'pre_total'
                                        ? subtotal
                                        : preTotal,
                                ),
                            )}{' '}
                            <span className="font-sans">on this bill</span>
                        </p>
                    </div>
                ))}

                <button
                    type="button"
                    className="text-primary flex h-10 items-center self-start text-sm font-bold"
                    onClick={() =>
                        setData('modifiers', [
                            ...data.modifiers,
                            blankBillModifier(),
                        ])
                    }
                >
                    + Add fee or discount
                </button>
            </section>

            <section className="bg-card flex flex-col rounded-xl border px-4 pt-1.5 pb-3.5">
                <div className="flex justify-between py-2 text-sm">
                    <span className="text-foreground/80">Items</span>
                    <span className="font-mono font-medium">
                        {formatMoney(subtotal)}
                    </span>
                </div>

                {preTotalAdjustments !== 0 && (
                    <div className="flex justify-between py-2 text-sm">
                        <span className="text-foreground/80">
                            Adjusted subtotal
                        </span>
                        <span className="font-mono font-medium">
                            {formatMoney(preTotal)}
                        </span>
                    </div>
                )}

                <div className="flex justify-between py-2 text-sm">
                    <span className="text-foreground/80">Tax &amp; tip</span>
                    <span className="font-mono font-medium">
                        {formatMoney(toCents(data.tax) + toCents(data.tip))}
                    </span>
                </div>

                {postTotalAdjustments !== 0 && (
                    <div className="flex justify-between py-2 text-sm">
                        <span className="text-foreground/80">
                            Adjustments after the total
                        </span>
                        <span
                            className={cn(
                                'font-mono font-medium',
                                postTotalAdjustments < 0 && 'text-success',
                            )}
                        >
                            {formatMoney(postTotalAdjustments)}
                        </span>
                    </div>
                )}

                <div className="mt-1 flex justify-between border-t border-dashed pt-3 text-base font-extrabold">
                    <span>Total</span>
                    <span className="font-mono">{formatMoney(total)}</span>
                </div>
            </section>

            <StickyFooter>
                <Button
                    type="submit"
                    size="lg"
                    data-tour="save"
                    disabled={processing}
                >
                    {processing ? 'Saving...' : submitLabel}
                </Button>
                <span className="text-muted-foreground text-center text-xs">
                    You can still edit everything on the bill.
                </span>
            </StickyFooter>
        </form>
    );
}
