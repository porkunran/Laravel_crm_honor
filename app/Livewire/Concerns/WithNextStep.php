<?php

namespace App\Livewire\Concerns;

use App\Domain\Leads\NextStep;
use App\Domain\Support\DateText;
use App\Domain\Support\WorkingHours;
use App\Enums\FollowUpType;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;

/** The "when next?" chips used wherever a lead gets its next action. */
trait WithNextStep
{
    public string $next_choice = '';

    public ?string $next_date = null;

    public string $next_time = '10:00';

    public string $next_type = 'call';

    public string $next_title = '';

    protected function resetNextStep(string $choice = ''): void
    {
        $this->reset('next_date', 'next_time', 'next_type', 'next_title');
        $this->next_choice = $choice;
    }

    /**
     * Chips with the exact time each one means.
     *
     * @param  list<string>  $keys
     * @return array<string, array{0: string, 1: string}>
     */
    protected function nextOptions(array $keys): array
    {
        $names = ['in_15' => 'In 15 min', 'in_2h' => 'In 2 hrs', 'today_6pm' => 'This evening', 'tomorrow' => 'Tomorrow'];
        $options = [];

        foreach ($keys as $key) {
            if ($key === 'pick') {
                $options[$key] = ['Pick date', 'dd/mm/yyyy'];
            } elseif ($time = $this->quickTime($key)) {
                $minutes = ['in_15' => 15, 'in_2h' => 120][$key] ?? null;
                $waits = $minutes && $time->gt(CarbonImmutable::now()->addMinutes($minutes));
                $options[$key] = [$waits ? 'When we open' : $names[$key], $time->isToday() || $key === 'tomorrow' ? DateText::time($time) : DateText::moment($time)];
            }
        }

        return $options;
    }

    protected function nextStep(?FollowUpType $type = null): NextStep
    {
        return new NextStep($type ?? FollowUpType::from($this->next_type), $this->nextAt(), $this->next_title);
    }

    protected function nextAt(): CarbonImmutable
    {
        return $this->quickTime($this->next_choice) ?? CarbonImmutable::parse("{$this->next_date} {$this->next_time}");
    }

    /** @return array<string, list<mixed>> */
    protected function nextStepRules(): array
    {
        $pick = $this->next_choice === 'pick';

        return [
            'next_choice' => ['required', Rule::in(['in_15', 'in_2h', 'today_6pm', 'tomorrow', 'pick', 'keep'])],
            'next_date' => $pick ? ['bail', 'required', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail) {
                if (preg_match('/^\d{2}:\d{2}$/', $this->next_time) === 1 && CarbonImmutable::parse("{$value} {$this->next_time}")->isPast()) {
                    $fail('Pick a time from now on');
                }
            }] : ['nullable'],
            'next_time' => $pick ? ['required', 'date_format:H:i'] : ['nullable'],
            'next_type' => ['required', Rule::in(array_keys(FollowUpType::choices()))],
            'next_title' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    protected function nextStepMessages(): array
    {
        return [
            'next_choice.*' => 'Choose when to follow up next',
            'next_date.required' => 'Pick a date',
            'next_date.date_format' => 'Pick a date',
            'next_time.*' => 'Pick a time',
            'next_type.*' => 'Choose the kind of follow-up',
            'next_title.max' => 'Shorten this to 150 characters',
        ];
    }

    private function quickTime(string $key): ?CarbonImmutable
    {
        $now = CarbonImmutable::now()->startOfMinute();
        $hours = app(WorkingHours::class);

        return match ($key) {
            'in_15' => $hours->clamp($now->addMinutes(15)),
            'in_2h' => $hours->clamp($now->addHours(2)),
            'today_6pm' => $now->hour < 18 ? $now->setTime(18, 0) : null,
            'tomorrow' => $now->addDay()->setTime(10, 0),
            default => null,
        };
    }
}
