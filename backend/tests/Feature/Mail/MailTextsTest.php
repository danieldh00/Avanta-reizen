<?php

namespace Tests\Feature\Mail;

use App\Domains\Identity\User;
use App\Domains\Mail\MailText;
use App\Domains\Mail\RichTextAsText;
use App\Domains\Traveller\TravellerNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * What a reader sees of the mails: every mail is Dutch from greeting to footer, visitor text is never formatting, and
 * the text version is readable without Markdown marks.
 */
class MailTextsTest extends TestCase
{
    use RefreshDatabase;

    /** Lines of the default template of the framework; one of these in a mail means a text is missing. */
    private const ENGLISH = ['Hello!', 'Whoops!', 'Regards,', 'having trouble'];

    public function test_every_mail_is_dutch_in_both_versions(): void
    {
        $user = User::factory()->create();
        $checked = 0;
        foreach (File::allFiles(app_path('Domains')) as $file) {
            $class = 'App\\Domains\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! str_ends_with($class, 'Notification') || ! is_subclass_of($class, Notification::class)) {
                continue;
            }
            foreach ($this->examples($class) as $notification) {
                $mail = method_exists($notification, 'toMail') ? $notification->toMail($user) : null;
                $this->assertInstanceOf(MailMessage::class, $mail, $class);
                foreach ([(string) $mail->render(), $this->text($mail)] as $version) {
                    foreach (self::ENGLISH as $line) {
                        $this->assertStringNotContainsString($line, $version, $class);
                    }
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(15, $checked);
    }

    public function test_the_default_texts_of_the_template_are_dutch(): void
    {
        $mail = (new MailMessage)->error()->line('Regel')->action('Openen', 'https://example.com/x');
        $text = html_entity_decode((string) $mail->render(), ENT_QUOTES).$this->text($mail);

        $this->assertStringContainsString('Er ging iets mis', $text);
        $this->assertStringContainsString('Werkt de knop "Openen" niet?', $text);
        $this->assertStringContainsString('Met vriendelijke groet,', $text);
    }

    public function test_visitor_text_is_shown_as_written(): void
    {
        $lines = ['# Geen kop', '1. eerste', '- streep', '+ plus', '~~~', 'a_b* [x](https://x.example) <b>vet</b> & zo!', 'c:\\map'];
        $mail = (new MailMessage)->greeting('Beste A,')->salutation('Groet');
        foreach ($lines as $line) {
            $mail->line(MailText::plain($line));
        }
        $html = (string) $mail->render();
        $text = $this->text($mail);

        foreach ($lines as $line) {
            $this->assertStringContainsString('>'.htmlspecialchars($line, ENT_NOQUOTES).'</p>', $html);
            $this->assertStringContainsString("\n".$line."\n", $text);
        }
        $this->assertStringNotContainsString('<li', $html);
        $this->assertStringContainsString("\nBeste A,\n", $text);
    }

    public function test_a_subject_has_no_escapes_or_line_breaks(): void
    {
        $this->assertSame('Hulp! Vraag over [Noorwegen]', MailText::subject(" Hulp! Vraag\r\nover [Noorwegen]\0"));
    }

    public function test_formatted_text_becomes_readable_plain_text(): void
    {
        $html = '<h2>Paklijst</h2><p>Eerste alinea.</p><p>Zie <a href="https://x.example/lijst">de paklijst</a><br>of <a href="mailto:a@example.com">a@example.com</a>.</p>'
            .'<ul><li>Tent</li><li><p>Slaapzak &amp; mat</p></li></ul><ol><li>Een</li><li>Twee</li></ol><table><tr><td>A</td><td>B</td></tr></table><p><img src="/x.webp" alt="Kaart"></p>';

        $this->assertSame("Paklijst\n\nEerste alinea.\n\nZie de paklijst (https://x.example/lijst)\nof a@example.com.\n\n- Tent\n- Slaapzak & mat\n\n1. Een\n2. Twee\n\nA  B\n\nKaart",
            RichTextAsText::convert($html));
        $this->assertSame("Kaart\n\nRoute dag 1", RichTextAsText::convert('<figure><img src="/x" alt="Kaart"><figcaption>Route dag 1</figcaption></figure>'));
        $this->assertSame('', RichTextAsText::convert(''));
    }

    private function text(MailMessage $mail): string
    {
        return (string) app(Markdown::class)->renderText($mail->markdown ?? 'notifications::email', $mail->data());
    }

    /**
     * The notification with example values, for the traveller account one per kind.
     *
     * @param  class-string<Notification>  $class
     * @return list<Notification>
     */
    private function examples(string $class): array
    {
        if ($class === TravellerNotification::class) {
            return array_map(fn (string $kind): Notification => new TravellerNotification($kind, 'geheim'), [
                TravellerNotification::CONFIRM, TravellerNotification::RESET, TravellerNotification::EXISTS,
                TravellerNotification::CODE, TravellerNotification::PASSWORD_CHANGED,
            ]);
        }
        $values = [];
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : 'string';
            $values[] = match (true) {
                enum_exists($name) => $name::cases()[0],
                $name === CarbonImmutable::class => CarbonImmutable::now(),
                $name === 'bool' => true,
                $name === 'int' => 1,
                $name === 'array' => $parameter->getName() === 'lines' ? ['Regel'] : [['Reis', 'Noorwegen']],
                default => str_contains(strtolower($parameter->getName()), 'link') ? 'https://example.com/x' : 'Voorbeeld',
            };
        }

        return [(new ReflectionClass($class))->newInstanceArgs($values)];
    }
}
