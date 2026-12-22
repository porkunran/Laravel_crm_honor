/**
 * One place that turns failed Livewire requests into plain messages, in place of
 * Livewire's default pop-ups. Wording and behaviour follow docs/architecture.md,
 * "App and API errors".
 */
const snackbar = (detail) => window.dispatchEvent(new CustomEvent('snackbar', { detail }));
const meta = (name) => document.querySelector(`meta[name="${name}"]`);

const isBackground = (request) =>
    Array.from(request.messages).every((message) => {
        const actions = Array.from(message.actions);
        return actions.length > 0 && actions.every((action) => action.metadata?.type === 'poll');
    });

/** Runs the same actions again. What the user typed is still in the page, so nothing is lost. */
const retry = (request) => () =>
    Array.from(request.messages).forEach((message) =>
        Array.from(message.actions).forEach((action) => message.component.$wire.call(action.name, ...action.params)),
    );

export function registerErrorHandling(Livewire) {
    Livewire.interceptRequest(({ request, onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            preventDefault();

            if (response.status === 401 || response.status === 419) {
                window.dispatchEvent(new CustomEvent('session-ended'));
                return;
            }

            // A failed background refresh is retried by the next poll, so it stays quiet.
            if (isBackground(request)) return;

            if (response.status === 403) {
                snackbar({ type: 'warning', message: "You don't have access to do that. Ask an admin if you need it." });
            } else if (response.status === 404) {
                snackbar({ type: 'warning', message: 'This record no longer exists. Refresh the page.' });
            } else if (response.status === 429) {
                const seconds = Number(response.headers.get('Retry-After')) || 60;
                const wait = seconds > 90 ? `${Math.ceil(seconds / 60)} minutes` : seconds > 45 ? '1 minute' : `${seconds} seconds`;
                snackbar({ type: 'warning', message: `Too many attempts. Try again in ${wait}.` });
            } else {
                snackbar({
                    type: 'error',
                    message: "That didn't work because of a problem on our side.",
                    reference: response.headers.get('X-Error-Reference'),
                    retry: retry(request),
                });
            }
        });

        onFailure(() => {
            if (isBackground(request) || !navigator.onLine) return; // the offline banner covers this

            snackbar({ type: 'error', message: "The server didn't respond.", retry: retry(request) });
        });
    });
}

/**
 * After signing in again in another tab, this page still holds the old CSRF token.
 * Fetch the new one so the kept form can be saved. Returns false while signed out.
 */
export async function resumeSession() {
    const response = await fetch('/session', { headers: { Accept: 'application/json' }, cache: 'no-store' });

    if (!response.ok) return false;

    const session = await response.json();

    // Someone else signed in: this page shows the previous person's data, so start afresh.
    if (String(session.user) !== meta('user-id')?.content) {
        window.location.assign('/');
        return false;
    }

    meta('csrf-token').content = session.token;
    return true;
}
