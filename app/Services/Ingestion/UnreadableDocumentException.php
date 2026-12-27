<?php

namespace App\Services\Ingestion;

use RuntimeException;

/**
 * The document itself is the problem, so retrying cannot help.
 */
class UnreadableDocumentException extends RuntimeException {}
