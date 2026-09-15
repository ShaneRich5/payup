import { Receipt, UserRound, Wallet } from 'lucide-react';
import { dashboard } from '@/routes';
import { index as paymentMethodsIndex } from '@/routes/payment-methods';
import { index as recipientsIndex } from '@/routes/recipients';
import type { NavItem } from '@/types';

export type PrimaryNavItem = NavItem & { matchPrefixes: string[] };

export const primaryNavItems: PrimaryNavItem[] = [
    {
        title: 'Bills',
        href: dashboard(),
        icon: Receipt,
        matchPrefixes: ['/dashboard', '/bills'],
    },
    {
        title: 'People',
        href: recipientsIndex(),
        icon: UserRound,
        matchPrefixes: ['/recipients'],
    },
    {
        title: 'Payment methods',
        href: paymentMethodsIndex(),
        icon: Wallet,
        matchPrefixes: ['/payment-methods'],
    },
];
