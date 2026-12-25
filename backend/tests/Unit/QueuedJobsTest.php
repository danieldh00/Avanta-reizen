<?php

namespace Tests\Unit;

use App\Domains\Media\ProcessUploadJob;
use App\Domains\Queue\FailedJobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Everything that goes into the queue has a Dutch label in Beheer > Taken, and is not picked up twice while running.
 */
class QueuedJobsTest extends TestCase
{
    public function test_every_queued_class_has_a_label(): void
    {
        $queued = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php')->contains('ShouldQueue') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (class_exists($class) && is_subclass_of($class, ShouldQueue::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $queued[] = $class;
            }
        }
        $labelled = array_keys(FailedJobs::LABELS);
        sort($queued);
        sort($labelled);

        $this->assertSame($queued, $labelled);
    }

    public function test_a_running_photo_job_is_not_handed_out_again(): void
    {
        $this->assertGreaterThan((new ProcessUploadJob('id', 'pad'))->timeout, config()->integer('queue.connections.database.retry_after'));
    }
}
