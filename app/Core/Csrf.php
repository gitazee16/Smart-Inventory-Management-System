<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Proteksi CSRF berbasis token session.
 * Token dikirim lewat hidden input atau header X-CSRF-Token (AJAX).
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        if (!isset($_SESSION[self::KEY]) || !is_string($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . self::token() . '">';
    }

    public static function validate(?string $token): bool
    {
        $sessionToken = $_SESSION[self::KEY] ?? null;

        if (!is_string($sessionToken) || $sessionToken === '' || !is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($sessionToken, $token);
    }

    public static function validateRequest(Request $request): bool
    {
        $token = $request->input('_token') ?? $request->header('X-CSRF-Token');

        return self::validate(is_string($token) ? $token : null);
    }

    public static function rotate(): void
    {
        $_SESSION[self::KEY] = bin2hex(random_bytes(32));
    }
}
