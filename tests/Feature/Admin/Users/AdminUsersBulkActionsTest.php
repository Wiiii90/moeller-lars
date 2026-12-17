<?php

use App\Domain\Accounts\AdminUserManagement;
use App\Models\AdminPermissionGroup;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('rejects an entire access batch when any selected administrator is protected or already in the requested state', function (): void {
    $service = app(AdminUserManagement::class);
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    $member = User::factory()->admin()->create();
    $member->forceFill(['admin_permission_group_id' => $group->getKey()])->save();
    $disabled = User::factory()->create();
    $disabled->forceFill(['admin_permission_group_id' => $group->getKey()])->save();
    $authVersion = $member->authenticationVersion();

    expect(fn () => $service->setAccessForMany($owner, [$member->id, $owner->id], false))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->setAccessForMany($owner, [$member->id, $disabled->id], false))
        ->toThrow(ValidationException::class);
    expect($member->fresh()->is_admin)->toBeTrue()
        ->and($member->fresh()->authenticationVersion())->toBe($authVersion);

    $service->setAccessForMany($owner, [$member->id], false);
    expect($member->fresh()->is_admin)->toBeFalse()
        ->and($member->fresh()->authenticationVersion())->not->toBe($authVersion);
    $service->setAccessForMany($owner, [$member->id, $disabled->id], true);
    expect($member->fresh()->is_admin)->toBeTrue()
        ->and($disabled->fresh()->is_admin)->toBeTrue()
        ->and($member->fresh()->admin_permission_group_id)->toBe($group->id);
    $this->assertDatabaseHas('audit_events', ['action' => 'user.admin_membership_updated', 'entity_id' => $member->id]);
});

it('revokes an invitation batch atomically without sending email', function (): void {
    config(['mail.default' => 'log']);
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    $service = app(AdminUserManagement::class);
    $first = $service->invite($owner, 'first.bulk@example.com', (int) $group->id)['invitation'];
    $second = $service->invite($owner, 'second.bulk@example.com', (int) $group->id)['invitation'];
    $expired = $service->invite($owner, 'expired.bulk@example.com', (int) $group->id)['invitation'];
    $expired->update(['expires_at' => now()->subMinute()]);

    expect(fn () => $service->revokeMany($owner, [$first->id, $second->id, $expired->id]))
        ->toThrow(ValidationException::class);
    expect($first->fresh()->isPending())->toBeTrue()
        ->and($second->fresh()->isPending())->toBeTrue();

    $service->revokeMany($owner, [$first->id, $second->id]);
    expect($first->fresh()->revoked_at)->not->toBeNull()
        ->and($second->fresh()->revoked_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_events', ['action' => 'admin_invitation.revoked', 'entity_id' => $second->id]);
});
