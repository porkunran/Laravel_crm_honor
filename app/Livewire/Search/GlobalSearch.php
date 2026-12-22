<?php

namespace App\Livewire\Search;

use App\Models\Lead;
use App\Models\User;
use App\Queries\CustomerSearch;
use App\Queries\LeadListQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Search from anywhere by name, mobile, email or lead number. Finds only what the person may see. */
class GlobalSearch extends Component
{
    public string $term = '';

    public function render(CustomerSearch $customers): View
    {
        /** @var User $user */
        $user = Auth::user();
        $ready = mb_strlen(trim($this->term)) >= 2;
        $isLeadCode = preg_match('/^L-?\d+$/i', trim($this->term)) === 1;

        return view('livewire.search.global-search', [
            'ready' => $ready,
            'leads' => $ready && $isLeadCode
                ? Lead::query()->visibleTo($user)->tap(fn ($query) => LeadListQuery::search($query, $this->term))->with(['customer', 'project', 'stage'])->limit(5)->get() : collect(),
            'customers' => $ready && ! $isLeadCode ? $customers->find($user, $this->term) : collect(),
        ]);
    }
}
