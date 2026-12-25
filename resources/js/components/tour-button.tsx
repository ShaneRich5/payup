import { CircleQuestionMark } from 'lucide-react';
import { Button } from '@/components/ui/button';

/** Replays the walkthrough for the page it's on. Icon only on phones. */
export default function TourButton({ onClick }: { onClick: () => void }) {
    return (
        <Button
            type="button"
            variant="ghost"
            className="text-muted-foreground w-11 rounded-full px-0 has-[>svg]:px-0 sm:w-auto sm:has-[>svg]:px-4"
            onClick={onClick}
        >
            <CircleQuestionMark className="size-5" />
            <span className="sr-only sm:not-sr-only">Show me around</span>
        </Button>
    );
}
