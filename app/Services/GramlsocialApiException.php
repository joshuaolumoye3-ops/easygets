<?php

namespace App\Services;

use RuntimeException;

class GramlsocialApiException extends RuntimeException
{
    public function __construct(
        public readonly ?int $httpStatus,
        public readonly bool $uncertain = false
    ) {
        parent::__construct('The logs provider request could not be completed.');
    }
}
