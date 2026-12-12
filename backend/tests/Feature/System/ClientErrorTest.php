<?php

namespace Tests\Feature\System;

use App\Domains\Identity\User;
use App\Domains\System\ClientErrorController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ClientErrorTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const REPORT = ['name' => 'TypeError', 'message' => 'x is undefined', 'route' => 'persons', 'source' => 'vue'];

    public function test_a_report_needs_a_session(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/client-errors', self::REPORT)->assertUnauthorized();
    }

    public function test_a_report_goes_to_the_log_with_masked_personal_data(): void
    {
        $log = Log::spy();
        $user = User::factory()->create();

        $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->postJson('/api/client-errors', [
            ...self::REPORT,
            'message' => "Geen deelnemer kim@example.com met nummer 0612345678\nregel twee",
        ])->assertNoContent();

        $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === 'client-error'
            && $context['message'] === 'Geen deelnemer [e-mail] met nummer [getal] regel twee'
            && $context['route'] === 'persons' && $context['source'] === 'vue' && $context['user_id'] === $user->id);
    }

    public function test_invalid_reports_are_refused(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withHeaders(self::SPA_ORIGIN);

        $this->postJson('/api/client-errors', [...self::REPORT, 'source' => 'server'])->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson('/api/client-errors', [...self::REPORT, 'name' => '<script>'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/client-errors', [...self::REPORT, 'route' => '/deelnemers/1'])->assertUnprocessable()->assertJsonValidationErrors('route');
        $this->postJson('/api/client-errors', [...self::REPORT, 'message' => str_repeat('a', 501)])->assertUnprocessable()->assertJsonValidationErrors('message');
    }

    public function test_reports_are_limited_per_user(): void
    {
        Log::spy();
        $user = User::factory()->create();
        $this->actingAs($user)->withHeaders(self::SPA_ORIGIN);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/client-errors', self::REPORT)->assertNoContent();
        }
        $this->postJson('/api/client-errors', self::REPORT)->assertTooManyRequests();
    }

    public function test_the_mask_hides_phone_numbers_and_dates_with_separators(): void
    {
        $this->assertSame('Bel [getal] of [getal] (geboren [getal])', ClientErrorController::mask('Bel 06 12 34 56 78 of +31 6-1234 5678 (geboren 01-02-1990)'));
    }

    public function test_the_mask_keeps_short_numbers_and_ordinary_text(): void
    {
        $this->assertSame('Fout 404 bij [getal] (zie [e-mail])', ClientErrorController::mask("Fout 404 bij 2026\t(zie a@b.nl)"));
    }
}
