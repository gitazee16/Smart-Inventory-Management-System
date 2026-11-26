<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Exception yang pesannya aman ditampilkan ke pengguna
 * (mis. "Stok tersedia hanya 5 unit").
 */
class AppException extends \RuntimeException
{
    /** @var array<string,string> */
    private array $errors;

    /**
     * @param array<string,string> $errors
     */
    public function __construct(string $message, array $errors = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errors = $errors;
    }

    /**
     * @return array<string,string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
