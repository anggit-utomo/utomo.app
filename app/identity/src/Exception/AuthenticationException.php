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

    public static function invalidEmail(): self
    {
        return new self(
            message: 'A valid email address is required.',
            context: 'The supplied email address failed format validation.',
            suggestion: 'Provide a valid email address such as dev@example.com.',
        );
    }

    public static function passwordTooLong(): self
    {
        return new self(
            message: 'Password must not exceed 128 characters.',
            context: 'Passwords longer than 128 characters are rejected during registration.',
            suggestion: 'Provide a password between 12 and 128 characters.',
        );
    }

    public static function invalidSessionTtl(): self
    {
        return new self(
            message: 'Session TTL must be greater than zero seconds.',
            context: 'Sessions cannot be issued with a non-positive lifetime.',
            suggestion: 'Pass a positive TTL in seconds.',
        );
    }

    public static function principalNotFound(string $principalId): self
    {
        return new self(
            message: 'Principal was not found.',
            context: sprintf('No principal exists with ID %s.', $principalId),
            suggestion: 'Verify the principal identifier and retry.',
        );
    }

    public static function invalidVerificationToken(): self
    {
        return new self(
            message: 'Verification link is invalid or has already been used.',
            context: 'The provided email verification token was not found or has already been consumed.',
            suggestion: 'Request a new verification email and try again.',
        );
    }

    public static function expiredVerificationToken(): self
    {
        return new self(
            message: 'Verification link has expired.',
            context: 'The provided email verification token exceeded its expiry window.',
            suggestion: 'Request a new verification email and complete verification promptly.',
        );
    }

    public static function oidcProviderNotConfigured(string $provider): self
    {
        return new self(
            message: sprintf('OIDC provider "%s" is not configured.', $provider),
            context: sprintf('Missing client ID or secret for provider "%s".', $provider),
            suggestion: 'Configure the provider credentials in environment variables or use email/password sign-in.',
        );
    }

    public static function oidcInvalidState(): self
    {
        return new self(
            message: 'Invalid or expired OIDC state parameter.',
            context: 'Callback state did not match the session-bound authorization request.',
            suggestion: 'Restart the sign-in flow and try again.',
        );
    }

    public static function oidcInvalidNonce(): self
    {
        return new self(
            message: 'Invalid OIDC nonce claim.',
            context: 'Identity token nonce did not match the session-bound authorization request.',
            suggestion: 'Restart the sign-in flow and try again.',
        );
    }

    public static function oidcUnsafeAccountLink(): self
    {
        return new self(
            message: 'Automatic OIDC account linking was refused because email verification is incomplete.',
            context: 'Both the existing local principal and the OIDC provider must report a verified email before auto-linking.',
            suggestion: 'Sign in with your password and verify your email address first.',
        );
    }
}
