/**
 * A tappable link that opens a provider's app (or site, if the app isn't
 * installed) with the amount and note pre-filled. Only Venmo, Cash App, and
 * PayPal.me have a link like this — Zelle has no universal one; it's embedded
 * per-bank rather than a standalone service. "Other" is, by definition, not
 * one of the three we know how to build a link for.
 *
 * The web form is used rather than a custom app scheme (`venmo://…`): it
 * degrades gracefully — opens the app via universal link where one is
 * registered, falls back to the provider's site otherwise, and works the same
 * way on desktop. A raw `venmo://` link just fails silently when the app
 * isn't installed or the page isn't on a phone.
 *
 * Returns null when there's nothing safe to build: no amount, an unsupported
 * provider, or a handle that doesn't look like a bare username (already a
 * pasted URL, or contains whitespace) — too ambiguous to rewrite with
 * confidence, so the handle is left as plain text instead of a guess.
 */
export function buildPaymentLink(
    provider: string,
    handle: string,
    amountCents: number,
    note?: string,
): string | null {
    if (amountCents <= 0) {
        return null;
    }

    const username = normalizeHandle(handle);

    if (username === null) {
        return null;
    }

    const amount = (amountCents / 100).toFixed(2);

    switch (provider) {
        case 'venmo':
            return (
                `https://venmo.com/${encodeURIComponent(username)}` +
                `?txn=pay&amount=${amount}` +
                (note ? `&note=${encodeURIComponent(note)}` : '')
            );
        case 'paypal_me':
            return `https://paypal.me/${encodeURIComponent(username)}/${amount}`;
        case 'cash_app':
            return `https://cash.app/$${encodeURIComponent(username)}/${amount}`;
        default:
            return null;
    }
}

/**
 * Strips a single leading "@" or "$" — how people commonly write their own
 * handle regardless of provider convention. Bails out (returns null) on
 * anything that looks like a pasted URL or contains whitespace, rather than
 * guessing at a rewrite that might not be the right one.
 */
function normalizeHandle(handle: string): string | null {
    const trimmed = handle.trim();

    if (trimmed === '' || trimmed.includes('://') || /\s/.test(trimmed)) {
        return null;
    }

    return trimmed.replace(/^[@$]/, '');
}
