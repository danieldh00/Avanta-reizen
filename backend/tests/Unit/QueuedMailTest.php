<?php

namespace Tests\Unit;

use App\Domains\Mail\TestMailNotification;
use App\Domains\Monitoring\MonitorAlertNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

/**
 * Every mail goes through the queue (fase 3.1): each notification and mailable implements ShouldQueue. The only
 * exceptions are the test mail, which must answer at once, and the alert of the monitoring, which also reports that the
 * queue stands still.
 */
class QueuedMailTest extends TestCase
{
    private const SENT_AT_ONCE = [TestMailNotification::class, MonitorAlertNotification::class];

    public function test_every_notification_and_mailable_is_queued(): void
    {
        $checked = 0;
        foreach (File::allFiles(app_path('Domains')) as $file) {
            $class = 'App\\Domains\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) || in_array($class, self::SENT_AT_ONCE, true)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || ! ($reflection->isSubclassOf(Notification::class) || $reflection->isSubclassOf(Mailable::class))) {
                continue;
            }
            $checked++;
            $this->assertTrue($reflection->implementsInterface(ShouldQueue::class), "{$class} must implement ShouldQueue: all mail goes through the queue.");
        }
        $this->assertGreaterThan(3, $checked);
    }
}
