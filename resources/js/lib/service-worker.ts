/**
 * Register /sw.js so PayUp can be installed to a home screen and shows its
 * own offline page instead of the browser's.
 *
 * Production builds only: in dev the assets come from the Vite server, and a
 * worker left over from an earlier session would only get in the way.
 */
export function registerServiceWorker(): void {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js');
    });
}
