<?php

declare(strict_types=1);

use App\Ui\Enum\TruthfulStatusBadge;
use App\Ui\Service\UiViewModelBuilder;

it('maps domain statuses to truthful status badges', function (string $status, string $expectedKey): void {
    $badge = TruthfulStatusBadge::fromDomainStatus($status)->meta();

    expect($badge['key'])->toBe($expectedKey);
    expect($badge['label'])->not->toBeEmpty();
    expect($badge['description'])->not->toBeEmpty();
})->with([
    ['accepted', 'pending'],
    ['in_progress', 'pending'],
    ['ready', 'ready'],
    ['outcome_unknown', 'outcome_unknown'],
    ['unknown', 'outcome_unknown'],
    ['revocation_verified', 'revocation_verified'],
    ['activated', 'activated'],
    ['suspended', 'suspended'],
    ['deleted', 'deleted'],
    ['backup_verified', 'backup_verified'],
    ['restored_verified', 'restore_verified'],
    ['expired_grace', 'expired_grace'],
]);

it('disables GitHub and Google auth providers with Coming Soon label and strips sensitive keys from dashboard props', function (): void {
    $builder = new UiViewModelBuilder();

    $auth = $builder->authProps();
    $providersById = array_column($auth['providers'], null, 'id');

    expect($providersById['email']['enabled'])->toBeTrue();
    expect($providersById['github']['enabled'])->toBeFalse();
    expect($providersById['github']['badge'])->toBe('Coming Soon');
    expect($providersById['google']['enabled'])->toBeFalse();
    expect($providersById['google']['badge'])->toBe('Coming Soon');

    $dashboard = $builder->dashboardProps(
        founding50: ['slot_number' => 1, 'status' => 'reserved', 'password' => 'leak-me'],
        databases: [['id' => 'db-1', 'logical_name' => 'app-db', 'status' => 'outcome_unknown', 'activated_at' => null, 'one_time_password' => 'leak-me']],
        auditEvents: [['id' => 'a-1', 'action' => 'database.activated', 'target_type' => 'database_resource', 'outcome' => 'succeeded', 'token' => 'leak-me']],
    );

    $json = json_encode($dashboard, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('leak-me');
    expect($dashboard['databases'][0]['badge']['key'])->toBe('outcome_unknown');
    expect($dashboard['databases'][0]['activated'])->toBeFalse();

    $reveal = $builder->oneTimeCredentialPayload('db-1', 2, 'ephemeral-secret');
    expect($reveal['revealOnce'])->toBeTrue();
    expect($reveal['oneTimePassword'])->toBe('ephemeral-secret');
});

it('enforces Vega Design System tokens, disabled social auth copy, and one-time reveal scrubbing in UI resources', function (): void {
    $root = dirname(__DIR__, 2) . '/resources';

    $css = (string) file_get_contents($root . '/css/vega.css');
    expect($css)->toContain('--background: #f9f9f9');
    expect($css)->toContain('--card: #ffffff');
    expect($css)->toContain('--primary: #202020');
    expect($css)->toContain('--vega-weight: 500');
    expect($css)->toContain('.shadow-card');
    expect($css)->toContain('.shadow-button');
    expect($css)->toContain(':focus-visible');

    $login = (string) file_get_contents($root . '/js/Pages/Auth/Login.vue');
    expect($login)->toContain('Continue with GitHub');
    expect($login)->toContain('Continue with Google');
    expect($login)->toContain('Coming Soon');
    expect($login)->toContain('aria-disabled="true"');

    $modal = (string) file_get_contents($root . '/js/Components/OneTimeCredentialModal.vue');
    expect($modal)->toContain('role="dialog"');
    expect($modal)->toContain('aria-modal="true"');
    expect($modal)->toContain('visiblePassword.value = null');
    expect($modal)->toContain('dismissed.value = true');
    expect($modal)->toContain("event.key === 'Escape'");
});
