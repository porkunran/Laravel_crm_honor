<?php

namespace App\Integrations\Http;

use App\Actions\Integrations\ReceiveInboundEvent;
use App\Domain\Support\Settings;
use App\Enums\IntegrationKind;
use App\Integrations\Clients\Turnstile;
use App\Models\Integration;
use App\Models\Project;
use App\Rules\EnquiryFormRules;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

/**
 * The ready-made enquiry form, made to be shown inside another website. What is sent goes the same way as
 * the website's own posts. A visitor who is stopped by a spam check always sees why, and keeps what they typed.
 */
class EnquiryFormController
{
    /** Several people can share one address on a mobile network. */
    private const SENDS_A_MINUTE = 10;

    private const SENDS_A_TOKEN = 5;

    private const FIELDS = ['name', 'mobile', 'email', 'project', 'budget', 'message'];

    public function __construct(private readonly Settings $settings, private readonly Turnstile $turnstile) {}

    public function show(Request $request): Response
    {
        $integration = Integration::enabled(IntegrationKind::Website);
        $project = $this->text($request, 'project', 100);

        return $integration ? $this->page($request, $integration, ['project' => in_array($project, $this->projects(), true) ? $project : '']) : $this->closed($request);
    }

    public function send(Request $request, ReceiveInboundEvent $receive): Response
    {
        $integration = Integration::enabled(IntegrationKind::Website);

        if (! $integration) {
            return $this->closed($request);
        }

        $typed = array_combine(self::FIELDS, array_map(fn (string $field) => $this->text($request, $field, 5000), self::FIELDS));
        $token = FormToken::read($this->text($request, 'token', 200), $integration->credential('secret'));

        // Programs send at once and don't read the answer; a person just presses Send again.
        if (! $token || $token->isOld() || $token->isTooFast()) {
            return $this->page($request, $integration, $typed, ['form' => 'Please check your details and press Send once more.'], 422);
        }

        $validator = Validator::make($typed, EnquiryFormRules::rules($this->projects()), EnquiryFormRules::messages());

        if ($validator->fails()) {
            return $this->page($request, $integration, $typed, array_map(fn (array $messages) => $messages[0], $validator->errors()->toArray()), 422, $this->text($request, 'token', 200));
        }

        if ($this->isTooMany('enquiry-form-ip:'.$request->ip(), self::SENDS_A_MINUTE, 60) || $this->isTooMany("enquiry-form-token:{$token->id}", self::SENDS_A_TOKEN, 86_400)) {
            return $this->page($request, $integration, $typed, ['form' => 'Too many enquiries were sent from here. Wait a minute, then press Send again.'], 429);
        }

        // People never see this field. Some browsers fill it in by themselves, so it is kept under Ignored.
        $isSpam = $this->text($request, 'fax_number', 200) !== '';

        if (! $isSpam && $this->turnstile->isOn($integration) && ! $this->turnstile->passes($integration, $this->text($request, 'cf-turnstile-response', 2100))) {
            return $this->page($request, $integration, $typed, ['form' => 'We could not confirm that you are not a robot. Wait for the check above the button to finish, then press Send again.'], 422);
        }

        $form = array_filter($typed + ['form' => $this->text($request, 'form', 100) ?: 'Website enquiry form', 'page' => $this->text($request, 'page', 300), 'campaign' => $this->text($request, 'campaign', 100)], fn (string $value) => $value !== '');

        // Pressing Send twice is one enquiry; sending a corrected form is another.
        $receive->handle($integration, 'form:'.hash('sha256', $token->id.json_encode($typed)), $form, title: $typed['name'], leaveOut: $isSpam ? 'Looks like spam: a hidden field was filled in' : null);

        return $this->view($request, ['sent' => true]);
    }

    /**
     * @param  array<string, string>  $typed
     * @param  array<string, string>  $errors
     */
    private function page(Request $request, Integration $integration, array $typed, array $errors = [], int $status = 200, ?string $token = null): Response
    {
        return $this->view($request, [
            'typed' => $typed + array_fill_keys(self::FIELDS, ''),
            'problems' => $errors,
            'projects' => $this->projects(),
            'token' => $token ?? FormToken::make($integration->credential('secret')),
            'siteKey' => $this->turnstile->isOn($integration) ? $integration->setting('turnstile_site_key') : null,
            'hidden' => ['form' => $this->text($request, 'form', 100), 'page' => $this->text($request, 'page', 300), 'campaign' => $this->text($request, 'campaign', 100), 'theme' => $this->text($request, 'theme', 10)],
        ], $status);
    }

    private function closed(Request $request): Response
    {
        return $this->view($request, ['closed' => true], 503);
    }

    /** @param  array<string, mixed>  $data */
    private function view(Request $request, array $data, int $status = 200): Response
    {
        // The field components read this; it normally comes with the session, which this page doesn't have.
        View::share('errors', new ViewErrorBag);

        return response()->view('enquiry-form', $data + ['company' => $this->settings->string('company.name'), 'isDark' => $this->text($request, 'theme', 10) === 'dark'], $status)
            ->withHeaders(['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Content-Security-Policy' => "base-uri 'none'; object-src 'none'; form-action 'self'"]);
    }

    private function isTooMany(string $key, int $most, int $seconds): bool
    {
        return ! RateLimiter::attempt($key, $most, fn () => true, $seconds);
    }

    /** @return list<string> */
    private function projects(): array
    {
        return array_values(Project::query()->takingEnquiries()->orderBy('name')->pluck('name')->all());
    }

    private function text(Request $request, string $key, int $longest): string
    {
        $value = $request->input($key);

        return is_scalar($value) ? trim(mb_substr(mb_scrub((string) $value, 'UTF-8'), 0, $longest)) : '';
    }
}
