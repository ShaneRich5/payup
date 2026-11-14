import { router } from '@inertiajs/react';
import { Check, Copy, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatMoney } from '@/lib/utils';
import { destroy } from '@/routes/preview-links';

export type ShareLinkData = {
    id: string;
    url: string;
    amount_cents: number;
    description: string | null;
    created_at: string | null;
};

export default function ShareLinkRow({ link }: { link: ShareLinkData }) {
    const [copiedText, copy] = useClipboard();
    const isCopied = copiedText === link.url;

    const remove = () => {
        router.delete(destroy.url(link.id), { preserveScroll: true });
    };

    return (
        <li className="bg-card flex flex-col gap-2.5 rounded-xl border p-3.5">
            <div className="flex items-baseline justify-between gap-4">
                <p className="min-w-0 truncate text-sm">
                    <span className="font-mono font-semibold">
                        {formatMoney(link.amount_cents)}
                    </span>
                    {link.description && (
                        <span className="text-muted-foreground">
                            {' '}
                            for {link.description}
                        </span>
                    )}
                </p>
                {link.created_at && (
                    <span className="text-muted-foreground shrink-0 text-xs">
                        {link.created_at}
                    </span>
                )}
            </div>

            <div className="flex items-center gap-2">
                <Input
                    readOnly
                    value={link.url}
                    onFocus={(event) => event.target.select()}
                    className="h-10 font-mono text-[13px]"
                />
                <Button
                    type="button"
                    size="icon"
                    variant="outline"
                    className="size-10 shrink-0"
                    onClick={() => copy(link.url)}
                >
                    {isCopied ? (
                        <Check className="size-3.5" />
                    ) : (
                        <Copy className="size-3.5" />
                    )}
                    <span className="sr-only">Copy link</span>
                </Button>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    className="size-10 shrink-0"
                    onClick={remove}
                >
                    <Trash2 className="size-3.5" />
                    <span className="sr-only">Revoke link</span>
                </Button>
            </div>
        </li>
    );
}
