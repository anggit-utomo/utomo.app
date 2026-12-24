<?php

declare(strict_types=1);

namespace App\Identity\Exception;

use Marko\Core\Exceptions\MarkoException;

class AuthenticationException extends MarkoException
{
    public static function invalidCredentials(): self
    {
        return new self(
            message: 'Invalid email or password.',
            context: 'Credentials did not match an existing principal.',
            suggestion: 'Verify your email and password and try again.',
        );
    }

    public static function weakPassword(): self
    {
        return new self(
            message: 'Password must be at least 12 characters.',
            context: 'Passwords below 12 characters are rejected during registration.',
            suggestion: 'Provide a password with at least 12 characters.',
        );
    }

    public static function duplicateEmail(): self
    {
        return new self(
            message: 'Unable to register with the provided email.',
            context: 'Email address is already registered.',
            suggestion: 'Sign in with the existing principal or use a different email.',
        );
    }
}
