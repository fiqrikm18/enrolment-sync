<?php

declare(strict_types=1);

namespace App\Domain\Enrolment;

enum EnrolmentRole: string
{
    case Student = 'student';
    case Assistant = 'assistant';
    case Teacher = 'teacher';
}
