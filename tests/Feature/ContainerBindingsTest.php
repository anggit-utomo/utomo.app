<?php

declare(strict_types=1);

use App\Backup\Exception\BackupException;
use Marko\Core\Application;
use Marko\Core\Exceptions\BindingException;

it('binds every app module Contract interface in the DI container', function (): void {
    $app = Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    $root = dirname(__DIR__, 2);
    $contractFiles = glob($root . '/app/*/src/Contract/*.php') ?: [];
    sort($contractFiles);

    expect($contractFiles)->not->toBeEmpty();

    $interfaces = [];
    foreach ($contractFiles as $file) {
        $relative = substr($file, strlen($root . '/app/'));
        if (preg_match('#^([^/]+)/src/Contract/([^/]+)\.php$#', $relative, $matches) === 1) {
            $module = str_replace(' ', '', ucwords(str_replace('-', ' ', $matches[1])));
            $interfaces[] = sprintf('App\\%s\\Contract\\%s', $module, $matches[2]);
        }
    }

    $unbound = [];
    foreach ($interfaces as $interface) {
        try {
            $resolved = $app->container->get($interface);
            expect($resolved)->toBeInstanceOf($interface);
        } catch (BindingException $exception) {
            $unbound[] = sprintf('%s => %s', $interface, $exception->getMessage());
        } catch (BackupException $exception) {
            // BackupEnvelopeInterface & BackupCoordinatorInterface are bound; they only fail loudly
            // when BACKUP_ENCRYPTION_KEY is not configured in the current environment.
            expect($exception->getMessage())->toContain('BACKUP_ENCRYPTION_KEY');
        }
    }

    expect($unbound)->toBe([]);
});
