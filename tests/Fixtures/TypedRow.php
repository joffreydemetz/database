<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Fixtures;

/**
 * A row class with typed properties: the drivers fill it with the strings and ints
 * they read, converted to the declared types.
 */
class TypedRow
{
    public int $id = 0;
    public float $price = 0.0;
    public bool $active = false;
    public readonly string $code;
    private ?string $note = null;

    public function values(): array
    {
        return [$this->id, $this->price, $this->active, $this->code, $this->note];
    }
}
