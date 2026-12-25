<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** Something that cannot be done now. The message is a word; every language has a sentence for it under "stops". */
final class Refused extends RuntimeException
{
    /** @param array<string, string|int> $about what the sentence names */
    public function __construct(string $word, public readonly int $status = 409, public readonly array $about = [])
    {
        parent::__construct($word);
    }

    /** The panel shows it by itself wherever a route throws it. */
    public function render(): JsonResponse
    {
        return new JsonResponse(['stop' => $this->getMessage(), 'about' => (object) $this->about], $this->status);
    }

    public function report(): bool
    {
        return true;
    }

    public static function locked(string $name, int $seconds, int $wait, \Closure $do): mixed
    {
        try {
            return Cache::lock($name, $seconds)->block($wait, $do);
        } catch (LockTimeoutException) {
            throw new self('working');
        }
    }
}
