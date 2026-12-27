<?php

namespace App\Enums;

enum DocumentSource: string
{
    case Upload = 'upload';
    case Url = 'url';
    case Note = 'note';
}
