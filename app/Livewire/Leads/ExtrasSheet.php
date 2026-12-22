<?php

namespace App\Livewire\Leads;

use App\Actions\Activities\AddNote;
use App\Actions\Leads\AddLeadToAnotherProject;
use App\Actions\Leads\AssignLead;
use App\Actions\Leads\SetLeadProject;
use App\Actions\Partners\ClaimLeadForPartner;
use App\Livewire\Concerns\WithLeadSheet;
use App\Models\ChannelPartner;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The smaller things a lead's menu offers: a note, another project, another owner. */
class ExtrasSheet extends Component
{
    use WithLeadSheet;

    public const LABELS = ['note' => 'Note', 'project_id' => 'Project', 'owner_id' => 'Owner', 'partner_id' => 'Broker'];

    public const TITLES = ['note' => 'Add a note', 'first_project' => 'Choose the project', 'project' => 'Add to another project', 'owner' => 'Change owner', 'broker' => 'Add a broker'];

    #[Locked]
    public string $mode = 'note';

    public string $note = '';

    public ?int $project_id = null;

    public ?int $owner_id = null;

    public ?int $partner_id = null;

    #[On('open-extras')]
    public function show(int $lead, string $mode): void
    {
        abort_unless(array_key_exists($mode, self::TITLES), 404);
        $record = $this->openFor($lead);

        if ($mode === 'owner') {
            $this->authorize('assign', $record);
        }

        $this->reset('note', 'project_id', 'owner_id', 'partner_id');
        $this->mode = $mode;
    }

    public function save(AddNote $addNote, AddLeadToAnotherProject $addToProject, AssignLead $assign, ClaimLeadForPartner $claimLead, SetLeadProject $setProject): void
    {
        $lead = $this->lead();

        if ($this->mode === 'project') {
            $new = $this->submit(function () use ($lead, $addToProject) {
                $this->validate(['project_id' => ['required', 'integer', Rule::in(array_keys($this->projects()))]], ['project_id.*' => 'Choose a project']);

                return $addToProject->handle($lead, Project::findOrFail($this->project_id), $this->actor());
            });

            session()->flash('snackbar', "Second lead {$new->code} created and linked");
            $this->redirectRoute('leads.show', $new);

            return;
        }

        if ($this->mode === 'first_project') {
            $this->submit(function () use ($lead, $setProject) {
                $this->validate(['project_id' => ['required', 'integer', Rule::in(array_keys($this->projects()))]], ['project_id.*' => 'Choose a project']);
                $setProject->handle($lead, Project::findOrFail($this->project_id), $this->actor());
            });

            $this->saved('Project saved');

            return;
        }

        if ($this->mode === 'owner') {
            $this->authorize('assign', $lead);

            $this->submit(function () use ($lead, $assign) {
                $this->validate(['owner_id' => ['required', 'integer', Rule::in(array_keys($this->people()))]], ['owner_id.*' => 'Choose a person']);
                $assign->handle($lead, User::findOrFail($this->owner_id), $this->actor());
            });

            $this->saved('Owner changed');

            return;
        }

        if ($this->mode === 'broker') {
            $claim = $this->submit(function () use ($lead, $claimLead) {
                $this->validate(['partner_id' => ['required', 'integer']], ['partner_id.*' => 'Choose a broker']);

                return $claimLead->handle($lead, ChannelPartner::findOrFail($this->partner_id), $this->actor());
            });

            $this->saved($claim->result());

            return;
        }

        $this->submit(function () use ($lead, $addNote) {
            $this->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Write a note', 'note.max' => 'Shorten the note to 2,000 characters']);
            $addNote->handle($lead, $this->note, $this->actor());
        });

        $this->saved('Note added');
    }

    public function render(): View
    {
        return view('livewire.leads.extras-sheet', [
            'lead' => $this->open ? $this->lead() : null,
            'projects' => $this->open && in_array($this->mode, ['project', 'first_project'], true) ? $this->projects() : [],
            'brokers' => $this->open && $this->mode === 'broker' ? ChannelPartner::choices() : [],
            'people' => $this->open && $this->mode === 'owner' ? $this->people() : [],
        ]);
    }

    /** @return array<int, string> */
    private function projects(): array
    {
        return Project::query()->takingEnquiries()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    private function people(): array
    {
        return User::query()->visibleTo($this->actor())->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
