<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** One short step of a job; the next one follows by itself. */
final class Work implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 5;

    public int $timeout = 50;

    public string $queue = 'standard';

    public mixed $delay = null;

    public function __construct(private readonly int $number, private readonly int $tick) {}

    public function handle(Steps $steps): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        $lock = Cache::lock('palworld:work:'.$this->number, 60);
        if (! $lock->get()) {
            return;
        }
        try {
            $job = Job::query()->find($this->number);
            if ($job === null || $job->status !== 'running' || $job->tick !== $this->tick) {
                return;
            }
            // Counted before the work: a worker that dies in it runs nothing afterwards, and would be given the same again for ever.
            $tried = (int) ($job->data['tried'] ?? 0);
            if ($tried >= 3) {
                $steps->abandon($job);

                return;
            }
            $job->data = ['tried' => $tried + 1] + $job->data;
            $job->save();
            $wait = $steps->run($job);
            $job->data = array_diff_key($job->data, ['tried' => 0]);
            $job->tick++;
            $job->save();
        } finally {
            $lock->release();
        }
        if ($job->status === 'running') {
            self::next($job, $wait);
        }
    }

    public static function next(Job $job, int $seconds): void
    {
        $work = new self($job->id, $job->tick);
        $work->delay = $seconds > 0 ? $seconds : null;
        dispatch($work);
    }
}
