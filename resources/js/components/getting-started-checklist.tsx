import { Link } from "@inertiajs/react";
import { Check, ChevronRight } from "lucide-react";
import { cn } from "@/lib/utils";
import { create } from "@/routes/bills";
import {
    index as paymentMethodsIndex,
    preview,
} from "@/routes/payment-methods";
import { index as recipientsIndex } from "@/routes/recipients";

export type OnboardingState = {
    has_payment_method: boolean;
    has_recipient: boolean;
    has_bill: boolean;
};

/**
 * The first-run checklist on the bills home. Each step is ticked by the data
 * existing, not by a click, and the whole card disappears once every step is
 * done — so it never needs dismissing by hand.
 */
export default function GettingStartedChecklist({
    onboarding,
}: {
    onboarding: OnboardingState;
}) {
    const steps = [
        {
            done: onboarding.has_payment_method,
            title: "Add how people pay you",
            detail: "Venmo, Cash App, Zelle — whatever you accept.",
            href: paymentMethodsIndex(),
        },
        {
            done: onboarding.has_recipient,
            title: "Add the people you split with",
            detail: "Save them once, pick them on every bill.",
            href: recipientsIndex(),
        },
        {
            done: onboarding.has_bill,
            title: "Start your first bill",
            detail: "Scan a receipt or type it in.",
            href: create(),
        },
    ];

    const remaining = steps.filter((step) => !step.done).length;

    if (remaining === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="getting-started"
            className="bg-card flex flex-col gap-3 rounded-xl border p-4"
        >
            <div className="flex items-baseline justify-between gap-2">
                <h2 id="getting-started" className="text-[17px] font-extrabold">
                    Get set up
                </h2>
                <span className="text-muted-foreground text-[13px]">
                    {steps.length - remaining} of {steps.length} done
                </span>
            </div>

            <ol className="flex flex-col gap-1">
                {steps.map((step) => (
                    <li key={step.title}>
                        <Link
                            href={step.href}
                            className="hover:bg-accent/60 -mx-2 flex min-h-11 items-center gap-3 rounded-lg px-2 py-2 transition-colors"
                        >
                            <span
                                className={cn(
                                    "flex size-6 shrink-0 items-center justify-center rounded-full border-2",
                                    step.done
                                        ? "bg-primary border-primary text-primary-foreground"
                                        : "border-input",
                                )}
                            >
                                {step.done && (
                                    <Check
                                        className="size-3.5"
                                        strokeWidth={3}
                                    />
                                )}
                            </span>
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span
                                    className={cn(
                                        "text-sm font-bold",
                                        step.done &&
                                            "text-muted-foreground line-through",
                                    )}
                                >
                                    {step.title}
                                    {step.done && (
                                        <span className="sr-only"> (done)</span>
                                    )}
                                </span>
                                <span className="text-muted-foreground text-[13px]">
                                    {step.detail}
                                </span>
                            </span>
                            <ChevronRight
                                className="text-muted-foreground size-4 shrink-0"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                ))}
            </ol>

            {onboarding.has_payment_method && (
                <p className="text-muted-foreground text-[13px]">
                    Want to see what payers get?{" "}
                    <Link
                        href={preview()}
                        className="text-foreground font-semibold underline underline-offset-2"
                    >
                        Preview your pay page
                    </Link>
                </p>
            )}
        </section>
    );
}
