<?php

declare(strict_types=1);

namespace App\Application\Import;

use InvalidArgumentException;

final readonly class ImportSource
{
    /**
     * @param resource $stream
     */
    public function __construct(
        public string $filename,
        private mixed $stream,
    ) {
        if (!is_resource($stream)) {
            throw new InvalidArgumentException('Import source must be a readable stream.');
        }
    }

    /**
     * @return resource
     */
    public function stream(): mixed
    {
        return $this->stream;
    }
}
