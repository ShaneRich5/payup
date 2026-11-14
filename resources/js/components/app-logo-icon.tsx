import type { SVGAttributes } from 'react';

/**
 * The Payup mark: three receipt lines, the last one short. Stroke-only, so
 * it inherits `currentColor` and sits on the green tile in AppLogo.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={2.4}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            {...props}
        >
            <path d="M7 7h10M7 12h10M7 17h6" />
        </svg>
    );
}
