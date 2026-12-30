import * as Sentry from '@sentry/react';

/** Remove bearer links wherever the SDK includes them in its JSON payload. */
export function redactShareTokens<T>(payload: T): T {
    return JSON.parse(
        JSON.stringify(payload, (_key, value: unknown) =>
            typeof value === 'string'
                ? value.replace(
                      /\/(pay|preview)\/[^/?#\s"'<>]+/gi,
                      '/$1/[redacted]',
                  )
                : value,
        ),
    ) as T;
}

/**
 * Start browser error reporting when a DSN is configured at build time.
 *
 * Without `VITE_SENTRY_DSN` this is a no-op, so local builds and CI never
 * report. Default PII is off and there is no session replay: the pay page
 * shows people's payment handles, which should not leave the browser.
 *
 * Also a no-op during server-side rendering, where there is no page to read
 * the release from. Laravel reports server errors itself.
 */
export function initializeSentry(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const dsn = import.meta.env.VITE_SENTRY_DSN;

    if (!dsn) {
        return;
    }

    Sentry.init({
        dsn,
        beforeSend: (event) => redactShareTokens(event),
        beforeSendTransaction: (event) => redactShareTokens(event),
        beforeSendSpan: (span) => redactShareTokens(span),
        beforeBreadcrumb: (breadcrumb) => redactShareTokens(breadcrumb),
        environment:
            import.meta.env.VITE_SENTRY_ENVIRONMENT || import.meta.env.MODE,
        // The server's release name, so browser and server events match.
        release:
            import.meta.env.VITE_SENTRY_RELEASE ||
            document.querySelector<HTMLMetaElement>(
                'meta[name="sentry-release"]',
            )?.content ||
            undefined,
        integrations: [Sentry.browserTracingIntegration()],
        tracesSampleRate: Number(
            import.meta.env.VITE_SENTRY_TRACES_SAMPLE_RATE ?? 0.1,
        ),
        tracePropagationTargets: [window.location.origin],
    });
}
