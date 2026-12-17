<?php

use App\Domain\Accounts\AdminUserManagement;
use App\Models\AdminInvitation;
use App\Models\AdminPermissionGroup;
use App\Models\User;
use App\Notifications\AdminInvitationNotification;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function issueAdminInvitation(User $actor, AdminPermissionGroup $group, string $email): array
{
    config(['mail.default' => 'array']);
    Notification::fake();
    $result = app(AdminUserManagement::class)->invite($actor, $email, (int) $group->getKey());
    expect($result['submitted_to_mailer'])->toBeTrue();
    $url = '';
    Notification::assertSentOnDemand(
        AdminInvitationNotification::class,
        function (AdminInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$url, $email): bool {
            $url = $notification->toMail($notifiable)->actionUrl;

            return $channels === ['mail'] && $notifiable->routes['mail'] === strtolower(trim($email));
        },
    );

    expect($url)->toStartWith(rtrim((string) config('app.url'), '/').'/admin/invitations/accept#');

    return [$result['invitation'], parse_url($url, PHP_URL_FRAGMENT)];
}

it('keeps owner access and permits only explicitly authorized users to open the Admin workspace', function (): void {
    $panel = Filament::getPanel('admin');
    $owner = User::factory()->admin()->create();
    $ordinary = User::factory()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    $admin = User::factory()->admin()->create();
    $admin->forceFill(['admin_permission_group_id' => $group->getKey()])->save();

    expect($owner->canManageAdminUsers())->toBeTrue()
        ->and($ordinary->canAccessPanel($panel))->toBeFalse()
        ->and($admin->canAccessPanel($panel))->toBeTrue()
        ->and($admin->canManageAdminUsers())->toBeFalse();

    $this->actingAs($admin, 'web')->get('/admin/users')->assertForbidden();
    $this->get('/admin')->assertOk()->assertDontSee(route('filament.admin.pages.users'), false);
    $this->actingAs($owner, 'web')->get('/admin/users')->assertOk()
        ->assertSee('Permission Groups')->assertSee('Pending invitations');
});

it('provisions an ordinary Admin account without sending mail or verifying their address', function (): void {
    Notification::fake();
    $service = app(AdminUserManagement::class);
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    $password = 'Synthetic-direct-admin-2026';

    $user = $service->createAccount($owner, ' Direct.Admin@Example.com ', (int) $group->getKey(), ' Direct Admin ', $password);

    expect($user->email)->toBe('direct.admin@example.com')
        ->and($user->name)->toBe('Direct Admin')
        ->and($user->is_admin)->toBeTrue()
        ->and($user->isAdminOwner())->toBeFalse()
        ->and($user->admin_permission_group_id)->toBe($group->getKey())
        ->and($user->email_verified_at)->toBeNull()
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and(AdminInvitation::query()->where('email', $user->email)->exists())->toBeFalse();
    Notification::assertNothingSent();
    $this->assertDatabaseHas('audit_events', ['action' => 'user.admin_created', 'entity_id' => $user->getKey()]);

    expect(fn () => $service->createAccount($owner, 'DIRECT.ADMIN@example.com', (int) $group->getKey(), 'Duplicate', $password))
        ->toThrow(ValidationException::class);
});

it('does not silently replace a pending invitation with a direct account', function (): void {
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    [$invitation] = issueAdminInvitation($owner, $group, 'pending@example.com');

    expect(fn () => app(AdminUserManagement::class)->createAccount(
        $owner, 'pending@example.com', (int) $group->getKey(), 'Pending', 'Synthetic-direct-admin-2026',
    ))->toThrow(ValidationException::class);
    expect($invitation->fresh()->isPending())->toBeTrue()
        ->and(User::query()->where('email', 'pending@example.com')->exists())->toBeFalse();
});

it('creates an Admin account only after accepting the single-use invitation and never stores its code', function (): void {
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    [$invitation, $code] = issueAdminInvitation($owner, $group, ' Invited.Admin@Example.com ');
    expect($invitation->getRawOriginal('token_hash'))->toBe(hash('sha256', $code))
        ->and(User::query()->where('email', 'invited.admin@example.com')->exists())->toBeFalse();
    $this->get(route('admin.invitation.show'))->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

    $password = 'Synthetic-invited-admin-2026';
    $payload = ['invitation' => $code, 'name' => 'Invited Admin', 'password' => $password, 'password_confirmation' => $password];
    $this->postJson(route('admin.invitation.accept'), $payload)->assertOk()->assertJson(['accepted' => true]);
    $this->postJson(route('admin.invitation.accept'), $payload)->assertUnprocessable()->assertJsonValidationErrors('invitation');
    $this->assertGuest('web');

    $user = User::query()->where('email', 'invited.admin@example.com')->sole();
    expect($user->is_admin)->toBeTrue()
        ->and($user->isAdminOwner())->toBeFalse()
        ->and($user->admin_permission_group_id)->toBe($group->getKey())
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($invitation->fresh()->accepted_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_events', ['action' => 'admin_invitation.accepted', 'entity_id' => $invitation->getKey()]);
});

it('rejects expired, revoked, and replaced invitations', function (): void {
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();
    $service = app(AdminUserManagement::class);
    [$expired, $expiredCode] = issueAdminInvitation($owner, $group, 'expired@example.com');
    $expired->update(['expires_at' => now()->subMinute()]);
    [$revoked, $revokedCode] = issueAdminInvitation($owner, $group, 'revoked@example.com');
    $service->revoke($owner, (int) $revoked->getKey());
    [$replaced, $replacedCode] = issueAdminInvitation($owner, $group, 'replaced@example.com');
    $replacement = $service->reissue($owner, (int) $replaced->getKey())['invitation'];
    expect($replacement->getKey())->not->toBe($replaced->getKey());
    foreach ([$expiredCode, $revokedCode, $replacedCode] as $code) {
        expect(fn () => $service->accept($code, 'No access', 'Synthetic-password-2026'))
            ->toThrow(ValidationException::class);
    }
    expect(AdminInvitation::query()->whereNotNull('accepted_at')->count())->toBe(0);
});

it('prevents a delegated manager from granting manager access or changing installation owners', function (): void {
    $service = app(AdminUserManagement::class);
    $owner = User::factory()->admin()->create();
    $managerGroup = $service->saveGroup($owner, null, 'Managers', true);
    $manager = User::factory()->admin()->create();
    $manager->forceFill(['admin_permission_group_id' => $managerGroup->getKey()])->save();

    expect(fn () => $service->invite($manager, 'escalation@example.com', (int) $managerGroup->getKey()))
        ->toThrow(HttpException::class);
    expect(fn () => $service->createAccount($manager, 'escalation@example.com', (int) $managerGroup->getKey(), 'Escalation', 'Synthetic-direct-admin-2026'))
        ->toThrow(HttpException::class);
    expect(fn () => $service->saveGroup($manager, null, 'Unauthorized group', true))
        ->toThrow(HttpException::class);
    expect(fn () => $service->updateMembership($manager, (int) $owner->getKey(), (int) $managerGroup->getKey(), false))
        ->toThrow(HttpException::class);
    expect(fn () => $service->updateMembership($owner, (int) $owner->getKey(), (int) $managerGroup->getKey(), false))
        ->toThrow(HttpException::class);
    expect($owner->fresh()->isAdminOwner())->toBeTrue();
});

it('does not send an invitation through the development log mailer', function (): void {
    config(['mail.default' => 'log']);
    Notification::fake();
    $owner = User::factory()->admin()->create();
    $group = AdminPermissionGroup::query()->firstOrFail();

    $result = app(AdminUserManagement::class)->invite($owner, 'unsent@example.com', (int) $group->getKey());
    expect($result['submitted_to_mailer'])->toBeFalse();
    Notification::assertNothingSent();
});
