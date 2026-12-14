<?php

namespace Tnt\Account\Tests\Fakes;

/**
 * A session handler that keeps the serialized sessions in an array.
 */
class InMemorySessionHandler implements \SessionHandlerInterface
{
    /**
     * @var array<string, string>
     */
    public $sessions = [];

    public function close(): bool
    {
        return true;
    }

    public function destroy(string $id): bool
    {
        unset($this->sessions[$id]);

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        return $this->sessions[$id] ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $this->sessions[$id] = $data;

        return true;
    }
}
