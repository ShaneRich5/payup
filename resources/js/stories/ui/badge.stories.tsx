import type { Meta, StoryObj } from '@storybook/react-vite';
import { Badge } from '@/components/ui/badge';

const meta = {
    title: 'UI/Badge',
    component: Badge,
    args: { children: 'Viewed' },
    argTypes: {
        variant: {
            control: 'select',
            options: ['default', 'secondary', 'destructive', 'outline'],
        },
    },
} satisfies Meta<typeof Badge>;

export default meta;

type Story = StoryObj<typeof meta>;

export const Playground: Story = {};

export const AllVariants: Story = {
    render: () => (
        <div className="space-y-4">
            <div className="flex flex-wrap gap-2">
                <Badge>default</Badge>
                <Badge variant="secondary">secondary</Badge>
                <Badge variant="destructive">destructive</Badge>
                <Badge variant="outline">outline</Badge>
            </div>
            <p className="text-muted-foreground text-xs">
                As used for payment request status today
            </p>
            <div className="flex flex-wrap gap-2">
                <Badge variant="secondary">Sent</Badge>
                <Badge variant="secondary">Viewed</Badge>
                <Badge variant="secondary">Paid</Badge>
                <Badge variant="outline">Cancelled</Badge>
                <Badge variant="outline">Default</Badge>
            </div>
        </div>
    ),
};
