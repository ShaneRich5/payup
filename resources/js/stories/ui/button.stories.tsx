import type { Meta, StoryObj } from '@storybook/react-vite';
import { Pencil, Plus, Send } from 'lucide-react';
import { Button } from '@/components/ui/button';

const variants = [
    'default',
    'secondary',
    'outline',
    'ghost',
    'destructive',
    'link',
] as const;

const sizes = ['sm', 'default', 'lg'] as const;

const meta = {
    title: 'UI/Button',
    component: Button,
    args: { children: 'Mark as paid' },
    argTypes: {
        variant: { control: 'select', options: variants },
        size: { control: 'select', options: [...sizes, 'icon'] },
    },
} satisfies Meta<typeof Button>;

export default meta;

type Story = StoryObj<typeof meta>;

export const Playground: Story = {};

export const AllVariants: Story = {
    render: () => (
        <div className="space-y-6">
            {sizes.map((size) => (
                <div key={size} className="flex flex-wrap items-center gap-3">
                    {variants.map((variant) => (
                        <Button key={variant} variant={variant} size={size}>
                            {variant}
                        </Button>
                    ))}
                </div>
            ))}
            <div className="flex flex-wrap items-center gap-3">
                <Button>
                    <Send /> Send remaining requests
                </Button>
                <Button variant="outline">
                    <Pencil /> Edit
                </Button>
                <Button variant="outline">
                    <Plus /> Add
                </Button>
                <Button variant="outline" size="icon" aria-label="Add">
                    <Plus />
                </Button>
                <Button disabled>Disabled</Button>
            </div>
        </div>
    ),
};
