import { Expand } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

type Props = {
    src: string;
    className?: string;
};

/**
 * A receipt thumbnail that opens the full photo, so items can be checked
 * against what was printed while they are being corrected.
 */
export default function ReceiptPhoto({ src, className }: Props) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    className={cn(
                        'group relative h-20 w-16 shrink-0 overflow-hidden rounded-md border',
                        className,
                    )}
                    aria-label="View the receipt photo"
                >
                    <img src={src} alt="" className="size-full object-cover" />
                    <span className="bg-background/85 absolute right-1 bottom-1 flex size-6 items-center justify-center rounded-full">
                        <Expand className="size-3.5" aria-hidden="true" />
                    </span>
                </button>
            </DialogTrigger>
            <DialogContent className="max-h-[95dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Receipt photo</DialogTitle>
                    <DialogDescription>
                        Prices are the easiest thing to misread. Check them
                        against the photo.
                    </DialogDescription>
                </DialogHeader>
                <img
                    src={src}
                    alt="The scanned receipt"
                    className="w-full rounded-md border object-contain"
                />
            </DialogContent>
        </Dialog>
    );
}
