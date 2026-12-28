<?php

namespace Tests\Feature\Contact;

use App\Domains\Audit\AuditEntry;
use App\Domains\Contact\ContactMessage;
use App\Domains\Contact\ContactMessageNotification;
use App\Domains\Contact\ContactMessagesRule;
use App\Domains\Contact\MessageStatus;
use App\Domains\Contact\PublicContactController;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Retention\RetentionRule;
use App\Domains\Retention\RetentionRules;
use App\Domains\Trips\Trip;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Mail\ConfiguresMail;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * The contact form on the API (POST /api/public/contact) and the messages in the CRM (/api/berichten): rights, list
 * with search and counts, handling, reopening and deleting, and the notice to office through the queue.
 */
class ContactTest extends TestCase
{
    use ConfiguresMail;
    use RefreshDatabase;

    private const PUBLIC_URL = '/api/public/contact';

    private const URL = '/api/berichten';

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('contact-visitor|127.0.0.1');
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + ['name' => 'Anne de Vries', 'phone' => '0612345678', 'email' => 'Anne@Example.com',
            'subject' => 'Vraag', 'message' => "Is er nog plek?\nGroet, Anne", 'consent' => true];
    }

    private function trip(bool $published = true): Trip
    {
        $guide = Guide::query()->create(['name' => 'Jan', 'slug' => 'jan-'.Str::lower(Str::random(4))]);
        $trip = new Trip(['title' => 'Noorwegen', 'slug' => 'noorwegen-'.Str::lower(Str::random(4)), 'departure_date' => '2027-07-01',
            'published' => $published, 'guide_id' => $guide->id]);
        $trip->save();

        return $trip;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function message(array $values = []): ContactMessage
    {
        return ContactMessage::query()->create($values + ['name' => 'Piet', 'email' => 'piet@example.com', 'message' => 'Hallo', 'consent_at' => now()]);
    }

    private function office(): User
    {
        return User::factory()->role(Role::Office)->create();
    }

    public function test_a_visitor_sends_a_message(): void
    {
        $trip = $this->trip();
        $this->postJson(self::PUBLIC_URL, $this->form(['trip_id' => $trip->id]))->assertStatus(202)->assertExactJson(['message' => 'Ontvangen.']);
        $message = ContactMessage::query()->sole();
        $this->assertSame('anne@example.com', $message->email);
        $this->assertSame($trip->id, $message->trip_id);
        $this->assertSame(MessageStatus::New, $message->status);
        Notification::assertNothingSent();

        // An unpublished or unknown trip is not kept.
        $this->postJson(self::PUBLIC_URL, $this->form(['trip_id' => $this->trip(false)->id]))->assertStatus(202);
        $this->postJson(self::PUBLIC_URL, $this->form(['trip_id' => fake()->uuid()]))->assertStatus(202);
        $this->assertSame(2, ContactMessage::query()->whereNull('trip_id')->count());
    }

    public function test_the_fields_honeypot_and_limit(): void
    {
        $this->postJson(self::PUBLIC_URL, $this->form(['consent' => false, 'email' => 'geen-adres', 'name' => "a\x07b"]))
            ->assertStatus(422)->assertJsonValidationErrors(['consent', 'email', 'name']);
        $this->postJson(self::PUBLIC_URL, $this->form(['website' => 'spam']))->assertStatus(202);
        $this->assertSame(0, ContactMessage::query()->count());
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson(self::PUBLIC_URL, [])->assertStatus(422);
        }
        $this->postJson(self::PUBLIC_URL, $this->form())->assertStatus(429)
            ->assertJsonPath('message', 'Te veel berichten in korte tijd. Probeer het over tien minuten opnieuw.');
    }

    public function test_old_messages_are_removed_by_the_retention_round(): void
    {
        $old = $this->message(['name' => 'Oud']);
        $old->forceFill(['created_at' => now()->subMonths(13)])->save();
        $recent = $this->message(['name' => 'Recent']);
        $recent->forceFill(['created_at' => now()->subMonths(11)])->save();

        $rule = $this->app->make(ContactMessagesRule::class);
        $this->assertContains('contact_messages', array_map(fn (RetentionRule $each): string => $each->key(), $this->app->make(RetentionRules::class)->all()));
        $this->assertFalse($rule->alwaysRuns());
        $this->assertSame(1, $rule->count(CarbonImmutable::now()));
        $this->assertSame(1, $rule->purge(CarbonImmutable::now()));
        $this->assertSame(['Recent'], ContactMessage::query()->pluck('name')->all());
    }

    public function test_the_overall_ceiling_counts_only_valid_messages(): void
    {
        $this->postJson(self::PUBLIC_URL, ['name' => 'Anne'])->assertUnprocessable();
        $this->assertSame(0, RateLimiter::attempts(PublicContactController::CEILING_KEY));
        for ($attempt = 0; $attempt < PublicContactController::CEILING_PER_HOUR; $attempt++) {
            RateLimiter::hit(PublicContactController::CEILING_KEY, 3600);
        }
        $this->postJson(self::PUBLIC_URL, $this->form())->assertTooManyRequests()
            ->assertJsonPath('message', 'Het contactformulier is even erg druk. Probeer het over een uur opnieuw.');
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_office_gets_a_notice_with_reply_to_the_sender(): void
    {
        $this->configureMailServer();
        $this->saveMailSettings('meldingen', ['notify_email' => 'kantoor@example.com']);
        $this->postJson(self::PUBLIC_URL, $this->form(['subject' => 'Hulp! Vraag over [Noorwegen]', 'message' => 'Zie [hier](https://x.example)']))->assertStatus(202);

        Notification::assertSentTo(new AnonymousNotifiable, ContactMessageNotification::class, function (ContactMessageNotification $mail, array $channels, AnonymousNotifiable $to): bool {
            $message = $mail->toMail($to);
            $text = implode("\n", array_map(fn (mixed $line): string => $line instanceof Htmlable ? $line->toHtml() : (is_string($line) ? $line : ''), $message->introLines));

            return $to->routes['mail'] === 'kantoor@example.com' && $message->replyTo[0][0] === 'anne@example.com'
                && str_contains($text, 'Zie \[hier\](https://x.example)') && $message->subject === 'Nieuw bericht via de website: Hulp! Vraag over [Noorwegen]';
        });

        $this->saveMailSettings('meldingen', ['notify_contact' => false]);
        RateLimiter::clear('contact-visitor|127.0.0.1');
        $this->postJson(self::PUBLIC_URL, $this->form())->assertStatus(202);
        Notification::assertCount(1);
    }

    public function test_rights_on_the_messages(): void
    {
        $message = $this->message();
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        foreach ([Role::Editor, Role::TripLeader, Role::Accounting] as $role) {
            $as = $this->actingAs(User::factory()->role($role)->create())->withHeaders(self::SPA_ORIGIN);
            $as->getJson(self::URL)->assertForbidden();
            $as->getJson(self::URL.'/'.$message->id)->assertForbidden();
            $as->postJson(self::URL.'/'.$message->id.'/afhandelen')->assertForbidden();
            $as->deleteJson(self::URL.'/'.$message->id)->assertForbidden();
        }
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.fake()->uuid())->assertNotFound();
    }

    public function test_the_list_searches_filters_and_counts(): void
    {
        $trip = $this->trip();
        $this->message(['name' => 'Anne', 'subject' => 'Noorwegen', 'trip_id' => $trip->id]);
        $handled = $this->message(['name' => 'Bert', 'message' => 'Vraag over betalen']);
        $handled->forceFill(['status' => MessageStatus::Handled])->save();

        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $response = $as->getJson(self::URL)->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('counts.0.total', 1)->assertJsonPath('counts.1.total', 1);
        ApiContract::assertMatches($response, 'messages.index');
        $first = $response->json('items.0');
        $this->assertIsArray($first);
        $this->assertArrayNotHasKey('message', $first);
        $as->getJson(self::URL.'?status=afgehandeld')->assertJsonPath('total', 1)->assertJsonPath('items.0.name', 'Bert');
        $as->getJson(self::URL.'?zoek=betalen')->assertJsonPath('total', 1)->assertJsonPath('counts.0.total', 0);
        $as->getJson(self::URL.'?zoek=100%25')->assertJsonPath('total', 0);
    }

    public function test_handle_reopen_and_delete_with_audit(): void
    {
        $user = $this->office();
        $message = $this->message(['trip_id' => $this->trip()->id, 'phone' => '0600000000']);
        $as = $this->actingAs($user)->withHeaders(self::SPA_ORIGIN);

        $response = $as->postJson(self::URL.'/'.$message->id.'/afhandelen', ['note' => 'Gebeld.'])->assertOk()
            ->assertJsonPath('data.status', 'afgehandeld')->assertJsonPath('data.note', 'Gebeld.')
            ->assertJsonPath('data.handled_by_name', $user->name);
        ApiContract::assertMatches($response, 'messages.show');
        $as->postJson(self::URL.'/'.$message->id.'/afhandelen')->assertStatus(409);
        $as->postJson(self::URL.'/'.$message->id.'/afhandelen', ['note' => str_repeat('x', 1001)])->assertStatus(422);

        $as->postJson(self::URL.'/'.$message->id.'/heropenen')->assertOk()->assertJsonPath('data.status', 'nieuw')
            ->assertJsonPath('data.note', 'Gebeld.');
        $as->postJson(self::URL.'/'.$message->id.'/heropenen')->assertStatus(409);

        $as->deleteJson(self::URL.'/'.$message->id)->assertNoContent();
        $this->assertSame(0, ContactMessage::query()->count());
        $as->deleteJson(self::URL.'/'.$message->id)->assertNotFound();

        $this->assertSame(['contact_message.handled', 'contact_message.reopened', 'contact_message.deleted'],
            AuditEntry::query()->orderBy('occurred_at')->orderBy('id')->pluck('action')->all());
        $this->assertSame([[], [], []], AuditEntry::query()->pluck('metadata')->map(fn ($meta): array => (array) $meta)->all());
    }

    public function test_a_deleted_trip_leaves_the_message(): void
    {
        $trip = $this->trip();
        $message = $this->message(['trip_id' => $trip->id]);
        $trip->delete();
        $this->assertNull($message->refresh()->trip_id);
    }

    public function test_the_demo_messages_once_and_never_in_production(): void
    {
        $command = $this->artisan('contact:demo');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutput('Berichten aangemaakt: 2')->assertExitCode(0)->run();
        $again = $this->artisan('contact:demo');
        $this->assertInstanceOf(PendingCommand::class, $again);
        $again->expectsOutput('Berichten aangemaakt: 0')->assertExitCode(0)->run();
        $this->assertSame(1, ContactMessage::query()->where('status', MessageStatus::Handled->value)->count());

        ContactMessage::query()->delete();
        $this->app->detectEnvironment(fn (): string => 'production');
        $refused = $this->artisan('contact:demo');
        $this->assertInstanceOf(PendingCommand::class, $refused);
        $refused->expectsOutput('Niet in productie.')->assertExitCode(1)->run();
        $this->assertSame(0, ContactMessage::query()->count());
    }
}
