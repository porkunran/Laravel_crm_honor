<?php

namespace App\Actions\Reports;

use App\Domain\Support\Settings;
use App\Enums\ReportKind;
use App\Enums\RoleName;
use App\Jobs\SendReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Runs every minute and sends the report emails whose time has come, once each. */
class SendDueReports
{
    /** After a server outage a report still goes out this late. Later than that, its "today" is over. */
    private const LATEST_HOURS = 3;

    public function __construct(private readonly Settings $settings) {}

    public function handle(): void
    {
        $now = CarbonImmutable::now();

        foreach (ReportKind::cases() as $kind) {
            $at = $now->setTimeFromTimeString($this->settings->string("reports.{$kind->value}_time"));

            if ($kind->goesOutOn($now) && $now->gte($at) && $now->lt($at->addHours(self::LATEST_HOURS))) {
                $this->send($kind, $now->startOfDay());
            }
        }
    }

    private function send(ReportKind $kind, CarbonImmutable $day): void
    {
        DB::transaction(function () use ($kind, $day) {
            // The unique row makes sure that only one run sends it.
            if (DB::table('report_runs')->insertOrIgnore(['kind' => $kind->value, 'due_on' => $day->toDateString(), 'sent_at' => now()]) === 0) {
                return;
            }

            $people = $this->people($kind);
            $extra = $kind === ReportKind::Daily ? [] : $this->extraEmails($people);

            foreach ($people as $user) {
                SendReport::dispatch($kind, $day->toDateString(), $user);
            }

            foreach ($extra as $email) {
                SendReport::dispatch($kind, $day->toDateString(), null, $email);
            }

            DB::table('report_runs')->where('kind', $kind->value)->where('due_on', $day->toDateString())->update(['recipients' => $people->count() + count($extra)]);
        });
    }

    /** @return Collection<int, User> */
    private function people(ReportKind $kind): Collection
    {
        $roles = match ($this->settings->string("reports.{$kind->value}_to")) {
            'everyone' => RoleName::cases(),
            'managers' => [RoleName::Admin, RoleName::Manager],
            'admins' => [RoleName::Admin],
            default => [],
        };

        return $roles === [] ? new Collection : User::query()->where('is_active', true)->role(array_column($roles, 'value'))->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, User>  $people
     * @return list<string> without those who already get the report as a user
     */
    private function extraEmails(Collection $people): array
    {
        $emails = array_filter(array_map(fn (string $email) => mb_strtolower(trim($email)), explode(',', $this->settings->string('reports.extra_emails'))));

        return array_values(array_diff(array_unique($emails), $people->map(fn (User $user) => mb_strtolower($user->email))->all()));
    }
}
