<?php

declare(strict_types=1);

namespace App\Domain\Enrolment;

enum EnrolmentStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
