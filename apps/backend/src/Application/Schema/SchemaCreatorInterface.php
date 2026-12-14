<?php

declare(strict_types=1);

namespace App\Application\Schema;

interface SchemaCreatorInterface
{
    public function create(): SchemaCreationResult;
}
