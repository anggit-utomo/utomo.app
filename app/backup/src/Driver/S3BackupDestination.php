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
        $dataWritten = false;
        try {
            $okData = $this->filesystem->write($objectKey, $ciphertext);
            if (!$okData) {
                throw BackupException::destinationFailure('put', 'Filesystem write for ciphertext returned false.');
            }
            $dataWritten = true;

            $okManifest = $this->filesystem->write($this->manifestKey($objectKey), JsonEncoder::encode($manifest));
            if (!$okManifest) {
                throw BackupException::destinationFailure('put', 'Filesystem write for manifest returned false.');
            }
        } catch (BackupException $exception) {
            if ($dataWritten) {
                $this->bestEffortDelete($objectKey);
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($dataWritten) {
                $this->bestEffortDelete($objectKey);
            }
            throw BackupException::destinationFailure('put', $exception->getMessage(), $exception);
        }
    }

    /**
     * @return array{ciphertext: string, manifest: array<string, mixed>}
     */
    public function get(string $objectKey): array
    {
        try {
            if (!$this->exists($objectKey)) {
                throw BackupException::destinationFailure('get', sprintf('Backup object or manifest not found for key "%s".', $objectKey));
            }

            $ciphertext = $this->filesystem->read($objectKey);
            $manifestRaw = $this->filesystem->read($this->manifestKey($objectKey));
            $decoded = json_decode($manifestRaw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw BackupException::destinationFailure('get', 'Backup manifest JSON must decode to an object/array.');
            }

            /** @var array<string, mixed> $manifest */
            $manifest = $decoded;

            return [
                'ciphertext' => $ciphertext,
                'manifest' => $manifest,
            ];
        } catch (BackupException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw BackupException::destinationFailure('get', $exception->getMessage(), $exception);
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
            throw BackupException::destinationFailure('delete', $exception->getMessage(), $exception);
        }
    }

    private function bestEffortDelete(string $objectKey): void
    {
        try {
            $this->filesystem->delete($objectKey);
        } catch (Throwable) {
            // Preserve the original write failure exception.
        }
    }

    private function manifestKey(string $objectKey): string
    {
        return $objectKey . '.manifest.json';
    }
}
