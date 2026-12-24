<?php

declare(strict_types=1);

namespace App\Backup\Contract;

/**
 * Pluggable backup storage destination.
 *
 * Public beta ships S3BackupDestination (RustFS local / Cloudflare R2 prod).
 * Optional customer-connected destinations (e.g. Google Drive) can implement
 * this contract post-beta without changing BackupCoordinator.
 */
interface BackupDestinationInterface
{
    public function name(): string;

    /**
     * @param array<string, mixed> $manifest
     */
    public function put(string $objectKey, string $ciphertext, array $manifest): void;

    /**
     * @return array{ciphertext: string, manifest: array<string, mixed>}
     */
    public function get(string $objectKey): array;

    public function exists(string $objectKey): bool;

    public function delete(string $objectKey): void;
}
