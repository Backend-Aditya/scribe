<?php

namespace App\Enums;

enum AnswerOutcome: string
{
    case Answered = 'answered';
    case NotFound = 'not_found';
}
