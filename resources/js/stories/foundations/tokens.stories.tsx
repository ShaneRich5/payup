import type { Meta, StoryObj } from '@storybook/react-vite';

const colorTokens = [
    'background',
    'foreground',
    'card',
    'card-foreground',
    'popover',
    'popover-foreground',
    'primary',
    'primary-foreground',
    'secondary',
    'secondary-foreground',
    'muted',
    'muted-foreground',
    'accent',
    'accent-foreground',
    'destructive',
    'destructive-foreground',
    'border',
    'input',
    'ring',
    'chart-1',
    'chart-2',
    'chart-3',
    'chart-4',
    'chart-5',
];

const typeScale = [
    ['text-3xl', 'Payup — $205.78'],
    ['text-2xl', 'Osteria — every kind of adjustment'],
    ['text-xl', 'Splitting between'],
    ['text-lg', 'Payment requests'],
    ['text-base', 'Pay however’s easiest — they all land in the same place.'],
    ['text-sm', 'People you add here are saved, so you can reuse them.'],
    ['text-xs', 'Viewed · link only'],
] as const;

const meta = {
    title: 'Foundations/Tokens',
    parameters: { layout: 'fullscreen' },
} satisfies Meta;

export default meta;

type Story = StoryObj<typeof meta>;

export const Colors: Story = {
    render: () => (
        <div className="grid grid-cols-2 gap-4 p-6 sm:grid-cols-4">
            {colorTokens.map((token) => (
                <div key={token} className="space-y-2">
                    <div
                        className="h-16 rounded-lg border"
                        style={{ background: `var(--${token})` }}
                    />
                    <p className="font-mono text-xs">--{token}</p>
                </div>
            ))}
        </div>
    ),
};

export const Typography: Story = {
    render: () => (
        <div className="space-y-4 p-6">
            {typeScale.map(([size, sample]) => (
                <div key={size} className="flex items-baseline gap-6">
                    <span className="text-muted-foreground w-20 shrink-0 font-mono text-xs">
                        {size}
                    </span>
                    <span className={size}>{sample}</span>
                </div>
            ))}
            <div className="flex items-baseline gap-6">
                <span className="text-muted-foreground w-20 shrink-0 font-mono text-xs">
                    weights
                </span>
                <span className="space-x-4 text-base">
                    <span className="font-normal">Regular 400</span>
                    <span className="font-medium">Medium 500</span>
                    <span className="font-semibold">Semibold 600</span>
                </span>
            </div>
        </div>
    ),
};

export const Radii: Story = {
    render: () => (
        <div className="flex gap-6 p-6">
            {[
                'rounded-sm',
                'rounded-md',
                'rounded-lg',
                'rounded-xl',
                'rounded-full',
            ].map((radius) => (
                <div key={radius} className="space-y-2 text-center">
                    <div className={`bg-muted size-16 border ${radius}`} />
                    <p className="font-mono text-xs">{radius}</p>
                </div>
            ))}
        </div>
    ),
};
