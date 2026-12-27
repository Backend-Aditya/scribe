<?php

namespace App\Enums;

enum AiOperation: string
{
    case Text = 'text';
    case Embedding = 'embedding';
    case Reranking = 'reranking';
}
