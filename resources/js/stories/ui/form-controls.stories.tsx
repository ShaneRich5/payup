import type { Meta, StoryObj } from '@storybook/react-vite';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const providers = [
    { value: 'venmo', label: 'Venmo' },
    { value: 'paypal_me', label: 'PayPal.me' },
    { value: 'cash_app', label: 'Cash App' },
    { value: 'zelle', label: 'Zelle' },
    { value: 'other', label: 'Other' },
];

const meta = {
    title: 'UI/Form controls',
} satisfies Meta;

export default meta;

type Story = StoryObj<typeof meta>;

export const AllControls: Story = {
    render: () => (
        <div className="grid max-w-sm gap-6">
            <div className="grid gap-2">
                <Label htmlFor="title">Title</Label>
                <Input id="title" placeholder="Friday dinner" />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="amount">Amount</Label>
                <Input id="amount" defaultValue="205.78" inputMode="decimal" />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="email-error">Email address</Label>
                <Input
                    id="email-error"
                    defaultValue="not-an-email"
                    aria-invalid
                />
                <InputError message="The email field must be a valid email address." />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="disabled">Disabled</Label>
                <Input id="disabled" placeholder="Can't touch this" disabled />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password">Password</Label>
                <PasswordInput id="password" placeholder="Password" />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="provider">Provider</Label>
                <Select defaultValue="venmo">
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
            </div>
            <div className="flex items-center gap-3">
                <Checkbox id="remember" defaultChecked />
                <Label htmlFor="remember">Remember me</Label>
            </div>
            <div className="grid gap-2">
                <Label>Authentication code</Label>
                <InputOTP maxLength={6} defaultValue="123">
                    <InputOTPGroup>
                        {[0, 1, 2, 3, 4, 5].map((index) => (
                            <InputOTPSlot key={index} index={index} />
                        ))}
                    </InputOTPGroup>
                </InputOTP>
            </div>
        </div>
    ),
};
