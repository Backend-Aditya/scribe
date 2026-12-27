<?php

namespace App\Enums;

enum VersionStatus: string
{
    case Pending = 'pending';
    case Extracting = 'extracting';
    case Chunking = 'chunking';
    case Embedding = 'embedding';
    case Ready = 'ready';
    case Superseded = 'superseded';
    case Failed = 'failed';
}
