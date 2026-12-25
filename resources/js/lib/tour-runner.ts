import { driver } from 'driver.js';
import type { DestroyReason } from 'driver.js';
import 'driver.js/dist/driver.css';
import '../../css/tour.css';
import type { TourStep } from '@/lib/bill-tour';

const selectorFor = (step: TourStep): string => `[data-tour="${step.target}"]`;

/**
 * Walk through the steps that are on the page right now. Returns a function
 * that ends the tour early.
 *
 * Kept in its own module so Driver.js and its styles are only downloaded when
 * a tour actually runs.
 */
export function runTour(
    steps: TourStep[],
    onEnd: (reason: DestroyReason | undefined) => void,
): () => void {
    const presentSteps = steps.filter(
        (step) => document.querySelector(selectorFor(step)) !== null,
    );

    if (presentSteps.length === 0) {
        return () => {};
    }

    const hasSeveralSteps = presentSteps.length > 1;

    const tour = driver({
        animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        overlayOpacity: 0.6,
        stagePadding: 6,
        stageRadius: 16,
        popoverClass: 'tour-popover',
        showProgress: hasSeveralSteps,
        progressText: '{{current}} of {{total}}',
        showButtons: hasSeveralSteps
            ? ['next', 'previous', 'close']
            : ['next', 'close'],
        nextBtnText: 'Next',
        prevBtnText: 'Back',
        doneBtnText: 'Got it',
        closeBtnLabel: 'Skip the tour',
        steps: presentSteps.map((step) => ({
            element: selectorFor(step),
            popover: { title: step.title, description: step.description },
        })),
        // Tapping the highlighted control means they've got it: the tap goes
        // through and the tour gets out of the way, so nothing it opens (a
        // dialog, the file picker) ends up behind the overlay.
        onInteraction: (_element, _step, { event, region, driver: active }) => {
            if (region === 'element' && event.type === 'click') {
                active.destroy();
            }
        },
        onDestroyed: (_element, _step, { reason }) => onEnd(reason),
    });

    tour.drive();

    return () => tour.destroy();
}
