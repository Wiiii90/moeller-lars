<?php

use App\Models\AdminInvitation;
use App\Models\AdminPermissionGroup;
use App\Models\User;

it('shows distinct outcomes for every recorded Admin invitation', function (): void {
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    $now = now();

    foreach ([
        'accepted' => ['accepted_at' => $now->copy()->subHour(), 'expires_at' => $now->copy()->subMinute()],
        'pending' => ['expires_at' => $now->copy()->addHour()],
        'expired' => ['expires_at' => $now->copy()->subMinute()],
        'revoked' => ['revoked_at' => $now->copy()->subHour(), 'expires_at' => $now->copy()->subMinute()],
    ] as $status => $state) {
        AdminInvitation::query()->create([
            'email' => $status.'@example.com',
            'invited_by' => $owner->getKey(),
            'admin_permission_group_id' => $group->getKey(),
            'token_hash' => hash('sha256', $status),
            ...$state,
        ]);
    }

    $response = $this->actingAs($owner, 'web')->get('/admin/users')->assertOk()
        ->assertSee('Invitation outcomes')
        ->assertSee('Share of all recorded invitations')
        ->assertSee('admin-invitation-outcomes__row--accepted', false)
        ->assertSee('admin-invitation-outcomes__row--revoked', false);

    expect(substr_count($response->getContent(), '--admin-invitation-share: 25%;'))->toBe(4);
});
