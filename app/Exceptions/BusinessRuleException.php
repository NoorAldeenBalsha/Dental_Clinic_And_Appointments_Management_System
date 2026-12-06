<?php

namespace App\Exceptions;

use Exception;

class BusinessRuleException extends Exception
{
    public function __construct( string $message, protected int $statusCode = 422, protected mixed $errors = null) {
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int {
        return $this->statusCode;
    }

    public function getErrors(): mixed {
        return $this->errors;
    }
}