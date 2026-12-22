<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;

/** Snackbars, the error summary and moving focus to the first field that needs fixing. */
trait WithFormFeedback
{
    public bool $showErrorSummary = false;

    /**
     * Runs a save. Validation errors, from the rules or found by the Action, show the
     * summary and focus the first field; nothing the person typed is cleared.
     *
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    protected function submit(Closure $save): mixed
    {
        try {
            $result = $save();
        } catch (ValidationException $exception) {
            $this->showErrorSummary = true;
            $this->dispatch('focus-first-error');

            throw $exception;
        }

        $this->clearFormFeedback();
        $this->dispatch('form-saved');

        return $result;
    }

    /** Runs a one-tap change. There is no form to put a refusal on, so it is shown as a snackbar. */
    protected function attempt(Closure $change, string $done): bool
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            $this->notify($exception->getMessage(), 'warning');

            return false;
        }

        $this->notify($done);

        return true;
    }

    protected function clearFormFeedback(): void
    {
        $this->showErrorSummary = false;
        $this->resetValidation();
    }

    protected function notify(string $message, string $type = 'success'): void
    {
        $this->dispatch('snackbar', message: $message, type: $type);
    }
}
