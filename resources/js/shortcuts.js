/** Keyboard shortcuts: Ctrl+K or / search, N new lead, F follow-ups. Ignored while typing or with a dialog open. */
export function registerShortcuts() {
    document.addEventListener('keydown', (event) => {
        if (document.querySelector('meta[name="user-id"]') === null) return;

        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            window.dispatchEvent(new Event('open-search'));
            return;
        }

        const typing = event.target.closest?.('input, textarea, select, [contenteditable]');
        const dialogOpen = [...document.querySelectorAll('[role="dialog"]')].some((dialog) => dialog.offsetParent !== null || getComputedStyle(dialog).display !== 'none');
        if (typing || dialogOpen || event.ctrlKey || event.metaKey || event.altKey) return;

        if (event.key === '/') {
            event.preventDefault();
            window.dispatchEvent(new Event('open-search'));
        } else if (event.key.toLowerCase() === 'n') {
            window.location.assign('/leads/new');
        } else if (event.key.toLowerCase() === 'f') {
            window.location.assign('/follow-ups');
        }
    });
}
