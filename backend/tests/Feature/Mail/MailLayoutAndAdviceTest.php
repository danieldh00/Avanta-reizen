<?php

namespace Tests\Feature\Mail;

use App\Domains\Mail\MailFailure;
use App\Domains\Mail\MailHostRejected;
use App\Domains\Mail\MailLayout;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

/**
 * The mail layout values (colour with contrast fallback, footer lines) and the advice per kind of failure.
 */
class MailLayoutAndAdviceTest extends TestCase
{
    use ConfiguresMail;
    use RefreshDatabase;

    public function test_the_defaults_are_those_of_the_current_app(): void
    {
        $layout = $this->app->make(MailLayout::class);
        $this->assertSame('#a95c4c', $layout->headerColor());
        $this->assertSame(['Avanta Reizen', 'www.avantareizen.nl'], $layout->footerLines());
        $this->assertSame('Avanta Reizen', $layout->organisationName());
    }

    public function test_a_colour_too_light_for_white_text_falls_back_to_the_default(): void
    {
        $this->saveMailSettings('mail-opmaak', ['mail_header_color' => '#FFEE00', 'mail_footer_text' => '']);
        $layout = $this->app->make(MailLayout::class);
        $this->assertSame('#a95c4c', $layout->headerColor());
        $this->assertSame([], $layout->footerLines());
        $this->assertGreaterThan(4.5, MailLayout::contrastWithWhite('#a95c4c'));
        $this->assertLessThan(4.5, MailLayout::contrastWithWhite('#ffee00'));
    }

    public function test_the_footer_and_payment_text_have_a_line_limit(): void
    {
        $this->expectException(ValidationException::class);
        $validator = validator(['v' => "1\n2\n3\n4\n5\n6\n7"], ['v' => $this->footerRules()]);
        $validator->validate();
    }

    /**
     * @return list<mixed>
     */
    private function footerRules(): array
    {
        $field = $this->app->make(SettingsRegistry::class)->field('mail_footer_text');
        $this->assertNotNull($field);

        return $field->rules();
    }

    public function test_each_failure_gets_its_own_advice(): void
    {
        $this->assertStringContainsString('beveiligde verbinding', MailFailure::advice(new TransportException('Unable to connect with STARTTLS.')));
        $this->assertStringContainsString('afzenderadres', MailFailure::advice(new UnexpectedResponseException('Expected response code "250" but got code "550", with message "550 5.7.60 SMTP; Client does not have permissions to send as this sender" for MAIL FROM', 550)));
        $this->assertSame('De mailserver weigert de mail (code 451).', MailFailure::advice(new UnexpectedResponseException('Expected response code "250" but got code "451", with message "451 try later".', 451)));
        $this->assertSame('De mail is niet verstuurd: de mailserver gaf een onverwacht antwoord.', MailFailure::advice(new RuntimeException('iets anders')));
        $this->assertSame('eigen melding', MailFailure::advice(new MailHostRejected('eigen melding')));
    }
}
