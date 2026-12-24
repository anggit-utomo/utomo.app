<?php

declare(strict_types=1);

namespace App\Backup\Driver;

use App\Backup\Contract\BackupDestinationInterface;
use App\Backup\Exception\BackupException;
use Marko\Core\Support\JsonEncoder;
use Marko\Filesystem\Contracts\FilesystemInterface;
use Throwable;

class S3BackupDestination implements BackupDestinationInterface
{
    public function __construct(
        private readonly FilesystemInterface $filesystem,
        private readonly string $destinationName = 's3',
    ) {}

    public function name(): string
    {
        return $this->destinationName;
    }

    /**
     * @param array<string, mixed> $manifest
     */
    public function put(string $objectKey, string $ciphertext, array $manifest): void
    {
        try {
            $okData = $this->filesystem->write($objectKey, $ciphertext);
            $okManifest = $this->filesystem->write($this->manifestKey($objectKey), JsonEncoder::encode($manifest));
            if (!$okData || !$okManifest) {
                throw BackupException::destinationFailure('put', 'Filesystem write returned false.');
            }
        } catch (BackupException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw BackupException::destinationFailure('put', $exception->getMessage());
        }
    }

    /**
     * @return array{ciphertext: string, manifest: array<string, mixed>}
     */
    public function get(string $objectKey): array
    {
        try {
            $ciphertext = $this->filesystem->read($objectKey);
            $manifestRaw = $this->filesystem->read($this->manifestKey($objectKey));
            /** @var array<string, mixed> $manifest */
            $manifest = (array) json_decode($manifestRaw, true, 512, JSON_THROW_ON_ERROR);

            return [
                'ciphertext' => $ciphertext,
                'manifest' => $manifest,
            ];
        } catch (Throwable $exception) {
            throw BackupException::destinationFailure('get', $exception->getMessage());
        }
    }

    public function exists(string $objectKey): bool
    {
        return $this->filesystem->exists($objectKey) && $this->filesystem->exists($this->manifestKey($objectKey));
    }

    public function delete(string $objectKey): void
    {
        try {
            $this->filesystem->delete($objectKey);
            $this->filesystem->delete($this->manifestKey($objectKey));
        } catch (Throwable $exception) {
            throw BackupException::destinationFailure('delete', $exception->getMessage());
        }
    }

    private function manifestKey(string $objectKey): string
    {
        return $objectKey . '.manifest.json';
    }
}
