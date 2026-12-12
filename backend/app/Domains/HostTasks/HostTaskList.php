<?php

namespace App\Domains\HostTasks;

use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache as CacheStore;
use Throwable;

/**
 * The server tasks (config/host-tasks.php) with their state. A task is done when the host script ticked it off
 * (host-tasks.json in the status directory, read only and checked before use) or someone ticked it off by hand
 * (internal setting `host_tasks_done`, with audit).
 */
final class HostTaskList
{
    public const DONE_SETTING = 'host_tasks_done';

    /** Format of a task id. */
    public const TASK_ID = '/^[0-9]{3}-[a-z0-9-]{1,80}$/';

    /** host-tasks.json is a few hundred bytes; anything far bigger is not ours. */
    private const MAX_LEDGER_BYTES = 65536;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return list<array{id: string, title: string, description: string, added_at: string}>
     */
    public function definitions(): array
    {
        /** @var list<array{id: string, title: string, description: string, added_at: string}> $tasks */
        $tasks = config('host-tasks.tasks', []);

        return $tasks;
    }

    public function known(string $id): bool
    {
        return in_array($id, array_column($this->definitions(), 'id'), true);
    }

    /**
     * The command, when the host last reported, the number of open tasks and every task with its state.
     *
     * @return array{command: string, checked_at: string|null, pending: int, tasks: list<array<string, mixed>>}
     */
    public function view(): array
    {
        $ledger = $this->ledger();
        $hostDone = is_array($ledger['done'] ?? null) ? $ledger['done'] : [];
        $manual = $this->manuallyDone();
        $tasks = [];
        foreach ($this->definitions() as $task) {
            $hostAt = self::cleanTime($hostDone[$task['id']] ?? null);
            $doneBy = $hostAt !== null ? 'server' : (in_array($task['id'], $manual, true) ? 'handmatig' : null);
            $tasks[] = $task + ['done' => $doneBy !== null, 'done_by' => $doneBy, 'done_at' => $hostAt];
        }

        return [
            'command' => self::configString('host-tasks.command'),
            'checked_at' => self::cleanTime($ledger['checkedAt'] ?? null),
            'pending' => count(array_filter($tasks, fn (array $task): bool => ! $task['done'])),
            'tasks' => $tasks,
        ];
    }

    /**
     * Ticks a task off by hand or opens it again; returns whether anything changed. Read and write run under one
     * lock, and the read goes straight to the database (no cache), so two admins ticking different tasks at the same
     * time do not overwrite each other.
     */
    public function mark(string $id, bool $done, ?string $actorId): bool
    {
        $changed = false;
        CacheStore::lock(self::DONE_SETTING.'.lock', 5)->block(3, function () use ($id, $done, $actorId, &$changed): void {
            $ids = array_values(array_diff($this->manuallyDone(fresh: true), [$id]));
            if ($done) {
                $ids[] = $id;
            }
            sort($ids);

            $changed = $this->settings->updateInternal(
                self::DONE_SETTING,
                implode(',', $ids),
                $actorId,
                $done ? 'host_task.done' : 'host_task.reopened',
                ['task' => $id],
            );
        });

        return $changed;
    }

    /**
     * @return list<string>
     */
    private function manuallyDone(bool $fresh = false): array
    {
        $stored = $fresh ? $this->settings->fresh(self::DONE_SETTING) : $this->settings->get(self::DONE_SETTING);
        $ids = array_map(trim(...), explode(',', (string) $stored));

        return array_values(array_filter($ids, fn (string $id): bool => preg_match(self::TASK_ID, $id) === 1));
    }

    /**
     * host-tasks.json from the status directory; a link, a directory, a big or broken file counts as absent.
     *
     * @return array<string, mixed>
     */
    private function ledger(): array
    {
        $directory = self::configString('host-tasks.status_dir');
        $path = rtrim($directory, '/').'/host-tasks.json';
        if ($directory === '' || is_link($path) || ! is_file($path) || filesize($path) > self::MAX_LEDGER_BYTES) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }

    /** A time from the host as ISO 8601 in UTC, or null when it is not a time. */
    private static function cleanTime(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 40) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc()->toIso8601ZuluString();
        } catch (Throwable) {
            return null;
        }
    }
}
