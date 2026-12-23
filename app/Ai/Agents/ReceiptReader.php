<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

/**
 * Reads a photographed receipt into line items, tax, tip, merchant and date. The schema is
 * enforced by the provider's structured output, so the reply never needs
 * parsing by hand. Its output is a suggestion only: see ReceiptLineItem.
 */
#[Provider(Lab::Anthropic)]
#[MaxTokens(4096)]
#[Timeout(20)]
class ReceiptReader implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
            You read photographed restaurant and shop receipts for a bill-splitting app.
            List every purchased line item, plus the tax and tip printed on the receipt, the business it is from, and the date of the purchase.

            - "merchant_name" is the business's name as a person would say it ("Joe's Pizza"), not its address, branch number, legal entity or website. Null when no business name is printed.
            - "date" is the date of the purchase as YYYY-MM-DD. When day and month could be read either way, follow the receipt's country (month first in the US). Null when no date is printed.
            - One item per distinct line on the receipt, not per unit purchased.
            - "quantity" is how many of that item were bought; use 1 if it isn't printed.
            - "unit_price_cents" is the price of a single unit in integer cents. If only a line total is printed, divide it by the quantity.
            - Tax, tip, subtotal, total, change and payment lines are never items.
            - "tax_cents" and "tip_cents" are null only when that line isn't on the receipt at all, not when it is hard to read.
            - When a value is hard to read, give your best reading rather than leaving it out. People check every line before saving.
            INSTRUCTIONS;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->object(fn (JsonSchema $schema): array => [
                'description' => $schema->string()->required(),
                'quantity' => $schema->integer()->min(1)->required(),
                'unit_price_cents' => $schema->integer()->min(0)->required(),
            ]))->required(),
            'tax_cents' => $schema->integer()->min(0)->nullable()->required(),
            'tip_cents' => $schema->integer()->min(0)->nullable()->required(),
            'merchant_name' => $schema->string()->nullable()->required(),
            'date' => $schema->string()->format('date')->nullable()->required(),
        ];
    }

    /**
     * A fixed-shape extraction, not multi-step reasoning: low effort keeps
     * thinking spend down with no expected loss in accuracy.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        return ($provider === Lab::Anthropic || $provider === 'anthropic')
            ? ['output_config' => ['effort' => 'low']]
            : [];
    }
}
