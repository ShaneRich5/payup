import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { allBillTours, billTours } from '@/lib/bill-tour';
import type { BillTour } from '@/lib/bill-tour';
import type { Auth } from '@/types/auth';

const storageKey = (userId: string): string => `bill-tours-seen:${userId}`;

// Without storage a tour couldn't remember it had run and would come back on
// every page, so it counts as seen; "Show me around" still works.
function seenTours(userId: string): BillTour[] {
    try {
        const stored: unknown = JSON.parse(
            localStorage.getItem(storageKey(userId)) ?? '[]',
        );

        return Array.isArray(stored) ? (stored as BillTour[]) : [];
    } catch {
        return allBillTours;
    }
}

function markSeen(userId: string, tours: BillTour[]): void {
    try {
        localStorage.setItem(
            storageKey(userId),
            JSON.stringify([...new Set([...seenTours(userId), ...tours])]),
        );
    } catch {
        // Nothing to do: seenTours() already treats this browser as done.
    }
}

/** Load and run a tour, remembering how it ended. Returns a way to stop it. */
function playTour(tour: BillTour, userId: string): () => void {
    let isStopped = false;
    let endTour: (() => void) | undefined;

    import('@/lib/tour-runner')
        .then(({ runTour }) => {
            if (isStopped) {
                return;
            }

            endTour = runTour(billTours[tour], (reason) => {
                if (reason === 'close') {
                    // "Skip the tour" is a no to all of it, not just this page.
                    markSeen(userId, allBillTours);
                } else if (reason === 'done' && tour === 'manual') {
                    // Read to the end, it has covered the scanning tips too.
                    markSeen(userId, ['manual', 'scan', 'review']);
                } else {
                    markSeen(userId, [tour]);
                }
            });
        })
        .catch(() => {
            // The tour is a nicety; the page works the same if it can't load.
        });

    return () => {
        isStopped = true;
        endTour?.();
    };
}

/**
 * Runs `autoStart` the first time this browser gets to it, and returns a
 * function that plays any tour on demand. Pass null to never start by itself.
 */
export function useBillTour(
    autoStart: BillTour | null,
): (tour: BillTour) => void {
    const { auth } = usePage<{ auth: Auth }>().props;
    const userId = auth.user.id;
    const stopReplay = useRef<(() => void) | null>(null);

    useEffect(() => {
        if (autoStart === null || seenTours(userId).includes(autoStart)) {
            return;
        }

        return playTour(autoStart, userId);
    }, [autoStart, userId]);

    useEffect(() => () => stopReplay.current?.(), []);

    return (tour) => {
        stopReplay.current?.();
        stopReplay.current = playTour(tour, userId);
    };
}
