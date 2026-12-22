/** Form behaviour shared by every screen: focus the first error, and warn before losing changes. */
export function registerFormGuard(Livewire) {
    Livewire.on('focus-first-error', () => {
        // Wait until the messages have been drawn.
        setTimeout(() => {
            const field = document.querySelector('[aria-invalid="true"]');
            field?.focus();
            field?.scrollIntoView({ block: 'center' });
        }, 50);
    });

    const dirty = new Set();

    document.addEventListener('input', (event) => {
        const form = event.target.closest?.('form[data-guard]');
        if (form) dirty.add(form);
    });

    Livewire.on('form-saved', () => dirty.clear());
    window.addEventListener('form-discarded', () => dirty.clear());

    window.addEventListener('beforeunload', (event) => {
        if ([...dirty].some((form) => form.isConnected && form.offsetParent !== null)) event.preventDefault();
    });

    window.hasUnsavedChanges = () => [...dirty].some((form) => form.isConnected && form.offsetParent !== null);
}
