<?php

namespace App\Livewire\Concerns;

use App\Actions\Matches\SendMatchDetails;
use App\Actions\Matches\UpdateMatch;
use App\Domain\Support\MasterData;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\ProjectMatch;
use App\Rules\MasterDataOptionRules;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** What can be done with a match, wherever its card is shown. */
trait WithMatches
{
    use WithActor, WithFormFeedback;

    /** The match being dismissed. */
    #[Locked]
    public ?int $dismissing = null;

    public bool $open = false;

    public string $reason_id = '';

    public function send(int $id, string $channel, SendMatchDetails $action): void
    {
        abort_unless(in_array($channel, ['whatsapp', 'email'], true), 404);

        $match = $this->match($id);
        $link = null;
        $sent = $this->attempt(function () use ($match, $channel, $action, &$link) {
            $link = $action->handle($match, $channel, $this->actor());
        }, match (true) {
            $channel === 'email' => "Email to {$match->customer->name} on its way",
            default => "Details for {$match->customer->name}: done. We remind you if they don't reply.",
        });

        if ($sent && $link) {
            $this->dispatch('open-link', url: $link);
        }
    }

    public function convert(int $id, UpdateMatch $action): void
    {
        $match = $this->match($id);

        try {
            $lead = $action->convert($match, $this->actor());
        } catch (ValidationException $exception) {
            $this->notify($exception->getMessage(), 'warning');

            return;
        }

        session()->flash('snackbar', "New lead {$lead->code} created for {$match->customer->name}");
        $this->redirectRoute($this->actor()->can('view', Lead::findOrFail($lead->id)) ? 'leads.show' : 'leads.index', $lead);
    }

    public function askReason(int $id): void
    {
        $this->dismissing = $this->match($id)->id;
        $this->reset('reason_id');
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(UpdateMatch $action): void
    {
        $match = $this->match((int) $this->dismissing);

        $this->submit(function () use ($match, $action) {
            $this->validate(['reason_id' => ['required', 'integer', MasterDataOptionRules::choice('dismiss_reason')]], ['reason_id.*' => 'Choose a reason']);
            $action->dismiss($match, MasterDataOption::findOrFail((int) $this->reason_id), $this->actor());
        });

        $this->open = false;
        $this->notify('Match dismissed');
    }

    /** @param  array{sent: int, left: int}  $result */
    protected function tellResult(array $result): void
    {
        ['sent' => $sent, 'left' => $left] = $result;

        $this->notify(implode(' ', array_filter([
            $sent ? "Sending to {$sent} ".Str::plural('customer', $sent).'.' : 'Nothing sent.',
            $left ? "{$left} have not agreed to WhatsApp and have no email. Message them one by one." : null,
        ])), $left ? 'warning' : 'success');
    }

    /** @return array<int, string> */
    protected function dismissReasons(): array
    {
        return app(MasterData::class)->labels('dismiss_reason');
    }

    protected function match(int $id): ProjectMatch
    {
        $match = ProjectMatch::with(['customer', 'project'])->whereHas('customer')->findOrFail($id);
        $this->authorize('update', $match);

        return $match;
    }
}
