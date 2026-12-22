import { registerErrorHandling } from './errors';
import { registerFormGuard } from './forms';
import { registerShortcuts } from './shortcuts';
import { registerComponents } from './components';

// Alpine and Livewire are bundled together by Livewire, so everything hooks into their events.
document.addEventListener('alpine:init', () => registerComponents(window.Alpine));
document.addEventListener('livewire:init', () => {
    registerErrorHandling(window.Livewire);
    registerFormGuard(window.Livewire);
});
registerShortcuts();
