import type { Meta, StoryObj } from '@storybook/react-vite';
import AppLogoIcon from '@/components/app-logo-icon';
import Heading from '@/components/heading';
import { PayableMethodList } from '@/components/payable-method-list';
import type { PayableMethod } from '@/components/payable-method-list';
import PaymentMethodRow from '@/components/payment-method-row';
import PaymentRequestRow from '@/components/payment-request-row';
import type { PaymentRequestData } from '@/components/payment-request-row';
import RecipientRow from '@/components/recipient-row';
import ShareLinkRow from '@/components/share-link-row';

const providers = [
    { value: 'venmo', label: 'Venmo' },
    { value: 'paypal_me', label: 'PayPal.me' },
    { value: 'cash_app', label: 'Cash App' },
    { value: 'zelle', label: 'Zelle' },
    { value: 'other', label: 'Other' },
];

const methods: PayableMethod[] = [
    {
        id: '1',
        provider: 'venmo',
        provider_label: 'Venmo',
        handle: 'test-user',
        label: null,
        is_default: true,
    },
    {
        id: '2',
        provider: 'cash_app',
        provider_label: 'Cash App',
        handle: '$testuser',
        label: null,
        is_default: false,
    },
    {
        id: '3',
        provider: 'zelle',
        provider_label: 'Zelle',
        handle: 'test@example.com',
        label: 'Chase checking',
        is_default: false,
    },
];

const requests: PaymentRequestData[] = [
    ['sent', 'Sent', 'Jordan', 9575],
    ['viewed', 'Viewed', 'Alex', 20578],
    ['paid', 'Paid', 'Sam', 9575],
    ['cancelled', 'Cancelled', 'Riley', 4200],
].map(([status, label, name, cents], index) => ({
    id: String(index),
    recipient_name: String(name),
    amount_cents: Number(cents),
    paid_cents: status === 'paid' ? Number(cents) : 0,
    outstanding_cents:
        status === 'paid' || status === 'cancelled' ? 0 : Number(cents),
    status: String(status),
    status_label: String(label),
    url: `https://payup.test/pay/token-${index}`,
    reported_payment_method: null,
    reminder: null,
    events: [],
}));

const meta = {
    title: 'Payup/Components',
} satisfies Meta;

export default meta;

type Story = StoryObj<typeof meta>;

export const Headings: Story = {
    render: () => (
        <div className="grid gap-8">
            <Heading
                title="Payment methods"
                description="Where people can send you money. Your default shows first."
            />
            <Heading
                variant="small"
                title="Profile information"
                description="Update your name and email address"
            />
            <div className="flex items-center gap-2">
                <div className="bg-primary text-primary-foreground flex size-7.5 items-center justify-center rounded-[9px]">
                    <AppLogoIcon className="size-4" />
                </div>
                <span className="text-xl font-extrabold tracking-tight">
                    Payup
                </span>
            </div>
        </div>
    ),
};

export const PayableMethods: Story = {
    render: () => (
        <div className="max-w-sm">
            <PayableMethodList
                methods={methods}
                amountCents={20578}
                note="Osteria — every kind of adjustment"
            />
        </div>
    ),
};

export const PaymentRequestRows: Story = {
    render: () => (
        <ul className="flex max-w-md flex-col gap-2.5">
            {requests.map((request) => (
                <PaymentRequestRow
                    key={request.id}
                    request={request}
                    currency="USD"
                    providers={providers}
                />
            ))}
        </ul>
    ),
};

export const PaymentMethodRows: Story = {
    render: () => (
        <ul className="bg-card max-w-lg overflow-hidden rounded-xl border">
            {methods.map((method) => (
                <PaymentMethodRow
                    key={method.id}
                    method={method}
                    providers={providers}
                />
            ))}
        </ul>
    ),
};

export const RecipientRows: Story = {
    render: () => (
        <ul className="bg-card max-w-lg overflow-hidden rounded-xl border">
            <RecipientRow
                recipient={{
                    id: '1',
                    name: 'Alex',
                    email: 'alex@example.com',
                    phone: null,
                    bill_count: 3,
                }}
            />
            <RecipientRow
                recipient={{
                    id: '2',
                    name: 'Jordan',
                    email: null,
                    phone: '(555) 010-2030',
                    bill_count: 1,
                }}
            />
            <RecipientRow
                recipient={{
                    id: '3',
                    name: 'Morgan',
                    email: null,
                    phone: null,
                    bill_count: 0,
                }}
            />
        </ul>
    ),
};

export const ShareLinks: Story = {
    render: () => (
        <ul className="grid max-w-md gap-2">
            <ShareLinkRow
                link={{
                    id: '1',
                    url: 'https://payup.test/preview/a1b2c3d4',
                    amount_cents: 2500,
                    description: 'Concert tickets',
                    created_at: 'Nov 3',
                }}
            />
            <ShareLinkRow
                link={{
                    id: '2',
                    url: 'https://payup.test/preview/e5f6g7h8',
                    amount_cents: 1200,
                    description: null,
                    created_at: 'Oct 28',
                }}
            />
        </ul>
    ),
};
