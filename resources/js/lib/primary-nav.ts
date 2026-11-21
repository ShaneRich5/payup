import { CreditCard, HandCoins, ReceiptText, Users } from 'lucide-react';
import { dashboard } from '@/routes';
import { index as paymentMethodsIndex } from '@/routes/payment-methods';
import { index as paymentRequestsIndex } from '@/routes/payment-requests';
import { index as recipientsIndex } from '@/routes/recipients';
import type { NavItem } from '@/types';

export type PrimaryNavItem = NavItem & { matchPrefixes: string[] };

export const primaryNavItems: PrimaryNavItem[] = [
    {
        title: 'Bills',
        href: dashboard(),
        icon: ReceiptText,
        matchPrefixes: ['/dashboard', '/bills'],
    },
    {
        title: 'Requests',
        href: paymentRequestsIndex(),
        icon: HandCoins,
        matchPrefixes: ['/payment-requests'],
    },
    {
        title: 'People',
        href: recipientsIndex(),
        icon: Users,
        matchPrefixes: ['/recipients'],
    },
    {
        title: 'Get paid',
        href: paymentMethodsIndex(),
        icon: CreditCard,
        matchPrefixes: ['/payment-methods'],
    },
];
