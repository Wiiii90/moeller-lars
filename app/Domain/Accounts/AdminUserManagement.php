<?php

namespace App\Domain\Accounts;

use App\Domain\Admin\AdminAuditService;
use App\Models\AdminInvitation;
use App\Models\AdminPermissionGroup;
use App\Models\User;
use App\Notifications\AdminInvitationNotification;
use App\Support\AccountEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AdminUserManagement
{
    public const INVITATION_HOURS = 48;

    private const LOCK_KEY = 231_202_617;

    public function __construct(private readonly AdminAuditService $audit) {}

    public function createAccount(User $actor, string $address, int $groupId, string $name, #[\SensitiveParameter] string $password): User
    {
        $actor = $this->authorized($actor);
        $this->assignableGroup($actor, $groupId);
        $email = AccountEmail::normalize($address);
        $name = trim($name);
        Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            ['email' => ['required', 'email', 'max:255'], 'name' => ['required', 'string', 'max:255'], 'password' => ['required', Password::default()]],
        )->validate();
        // Keep password validation and hashing outside the transaction lock.
        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);

        try {
            return DB::transaction(function () use ($actor, $groupId, $user): User {
                $this->lock();
                $actor = $this->authorized($actor);
                $group = $this->assignableGroup($actor, $groupId);
                $this->assertNewAddress($user->email);
                $this->assertNoPendingInvitation($user->email);

                // Direct provisioning does not prove ownership of the mailbox.
                $user->forceFill([
                    'is_admin' => true,
                    'admin_permission_group_id' => $group->getKey(),
                ])->save();
                $this->audit->record($actor, 'user.admin_created', 'user', (int) $user->getKey());

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('An account already uses this email.')]);
        }
    }

    /** @return array{invitation: AdminInvitation, submitted_to_mailer: bool} */
    public function invite(User $actor, string $address, int $groupId): array
    {
        $email = AccountEmail::normalize($address);
        Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->validate();

        $token = Str::random(64);
        $invitation = DB::transaction(function () use ($actor, $email, $groupId, $token): AdminInvitation {
            $this->lock();
            $actor = $this->authorized($actor);
            $group = $this->assignableGroup($actor, $groupId);
            $this->assertNewAddress($email);
            $this->assertNoPendingInvitation($email);

            $invitation = AdminInvitation::query()->create([
                'email' => $email,
                'admin_permission_group_id' => $group->getKey(),
                'invited_by' => $actor->getKey(),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(self::INVITATION_HOURS),
            ]);
            $this->audit->record($actor, 'admin_invitation.created', 'admin_invitation', (int) $invitation->getKey());

            return $invitation;
        });

        return $this->deliver($invitation, $token);
    }

    /** @return array{invitation: AdminInvitation, submitted_to_mailer: bool} */
    public function reissue(User $actor, int $id): array
    {
        $token = Str::random(64);
        $invitation = DB::transaction(function () use ($actor, $id, $token): AdminInvitation {
            $this->lock();
            $actor = $this->authorized($actor);
            $old = AdminInvitation::query()->findOrFail($id);
            $this->assignableGroup($actor, (int) $old->admin_permission_group_id);
            $this->assertNewAddress($old->email);
            if ($old->accepted_at !== null) {
                throw ValidationException::withMessages(['invitation' => __('An accepted invitation cannot be reissued.')]);
            }

            $open = AdminInvitation::query()->where('email', $old->email)->whereNull('accepted_at')->whereNull('revoked_at');
            foreach ((clone $open)->where('expires_at', '>', now())->pluck('admin_permission_group_id')->unique() as $groupId) {
                $this->assignableGroup($actor, (int) $groupId);
            }
            $open->update(['revoked_at' => now()]);
            $invitation = AdminInvitation::query()->create([
                'email' => $old->email,
                'admin_permission_group_id' => $old->admin_permission_group_id,
                'invited_by' => $actor->getKey(),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(self::INVITATION_HOURS),
            ]);
            $this->audit->record($actor, 'admin_invitation.reissued', 'admin_invitation', (int) $invitation->getKey());

            return $invitation;
        });

        return $this->deliver($invitation, $token);
    }

    public function revoke(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->lock();
            $actor = $this->authorized($actor);
            $invitation = AdminInvitation::query()->findOrFail($id);
            $this->assignableGroup($actor, (int) $invitation->admin_permission_group_id);
            if (! $invitation->isPending()) {
                return;
            }

            $invitation->update(['revoked_at' => now()]);
            $this->audit->record($actor, 'admin_invitation.revoked', 'admin_invitation', $id);
        });
    }

    public function accept(#[\SensitiveParameter] string $token, string $name, #[\SensitiveParameter] string $password): User
    {
        $hash = hash('sha256', $token);
        $this->acceptableInvitation($hash);

        // Only a valid invitation can reach the password policy's remote breach check.
        // Perform validation and password hashing before acquiring the global Admin management lock.
        Validator::make(
            ['name' => $name, 'password' => $password],
            ['name' => ['required', 'string', 'max:255'], 'password' => ['required', Password::default()]],
        )->validate();
        $user = new User(['name' => $name, 'password' => $password]);

        try {
            return DB::transaction(function () use ($hash, $user): User {
                $this->lock();
                $invitation = $this->acceptableInvitation($hash);

                $user->forceFill([
                    'email' => $invitation->email,
                    'is_admin' => true,
                    'admin_permission_group_id' => $invitation->admin_permission_group_id,
                    'email_verified_at' => now(),
                ])->save();
                $invitation->update(['accepted_at' => now()]);
                $this->audit->record($user, 'admin_invitation.accepted', 'admin_invitation', (int) $invitation->getKey());

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Provisioning or account email changes may win a concurrent address claim.
            throw $this->unavailableInvitation();
        }
    }

    /** @param list<int> $ids */
    public function revokeMany(User $actor, array $ids): void
    {
        DB::transaction(function () use ($actor, $ids): void {
            $this->lock();
            $actor = $this->authorized($actor);
            $ids = array_values(array_unique($ids));
            $invitations = AdminInvitation::query()->with('adminPermissionGroup')->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($ids === [] || $invitations->count() !== count($ids)
                || ! $invitations->every(fn (AdminInvitation $invitation): bool => self::canRevokeInvitation($actor, $invitation))) {
                throw ValidationException::withMessages(['selection' => __('Every selected invitation must be pending and manageable.')]);
            }

            foreach ($invitations as $invitation) {
                $invitation->update(['revoked_at' => now()]);
                $this->audit->record($actor, 'admin_invitation.revoked', 'admin_invitation', (int) $invitation->getKey());
            }
        });
    }

    /** @param list<int> $ids */
    public function setAccessForMany(User $actor, array $ids, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $ids, $enabled): void {
            $this->lock();
            $actor = $this->authorized($actor);
            $ids = array_values(array_unique($ids));
            $users = User::query()->with('adminPermissionGroup')->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($ids === [] || $users->count() !== count($ids) || ! $users->every(
                fn (User $user): bool => self::canManageAccount($actor, $user) && $user->is_admin !== $enabled,
            )) {
                throw ValidationException::withMessages(['selection' => __('Every selected account must be manageable and have the opposite access state.')]);
            }

            foreach ($users as $user) {
                $user->forceFill(['is_admin' => $enabled]);
                $user->rotateAuthenticationVersion();
                $user->save();
                $this->audit->record($actor, 'user.admin_membership_updated', 'user', (int) $user->getKey());
            }
        });
    }

    public static function canManageAccount(User $actor, User $user): bool
    {
        return ! $actor->is($user) && $user->adminPermissionGroup !== null
            && ($actor->isAdminOwner() || ! $user->adminPermissionGroup->can_manage_users);
    }

    public static function canRevokeInvitation(User $actor, AdminInvitation $invitation): bool
    {
        return $invitation->isPending() && $invitation->adminPermissionGroup !== null
            && ($actor->isAdminOwner() || ! $invitation->adminPermissionGroup->can_manage_users);
    }

    private function acceptableInvitation(string $hash): AdminInvitation
    {
        $invitation = AdminInvitation::query()->with('adminPermissionGroup')->where('token_hash', $hash)->first();
        if ($invitation === null || ! $invitation->isPending() || User::query()->where('email', $invitation->email)->exists()) {
            throw $this->unavailableInvitation();
        }

        $issuer = User::query()->with('adminPermissionGroup')->find($invitation->invited_by);
        if ($issuer === null || ! $issuer->canManageAdminUsers()
            || ($invitation->adminPermissionGroup->can_manage_users && ! $issuer->isAdminOwner())) {
            throw $this->unavailableInvitation();
        }

        return $invitation;
    }

    private function unavailableInvitation(): ValidationException
    {
        return ValidationException::withMessages(['invitation' => __('This invitation is invalid or no longer available.')]);
    }

    public function saveGroup(User $actor, ?int $id, string $name, bool $canManageUsers): AdminPermissionGroup
    {
        return DB::transaction(function () use ($actor, $id, $name, $canManageUsers): AdminPermissionGroup {
            $this->lock();
            $actor = $this->authorized($actor, ownerOnly: true);
            $group = $id === null ? new AdminPermissionGroup : AdminPermissionGroup::query()->findOrFail($id);
            $name = trim($name);
            Validator::make(
                ['name' => $name],
                ['name' => ['required', 'string', 'max:80', Rule::unique('admin_permission_groups')->ignore($group->getKey())]],
            )->validate();
            $group->fill(['name' => $name, 'can_manage_users' => $canManageUsers]);
            if (! $group->isDirty()) {
                return $group;
            }

            // Existing invitation emails never silently gain a newly enabled privilege.
            if ($id !== null && $group->isDirty('can_manage_users')) {
                AdminInvitation::query()->where('admin_permission_group_id', $id)->whereNull('accepted_at')
                    ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            $group->save();
            $this->audit->record($actor, $id === null ? 'admin_permission_group.created' : 'admin_permission_group.updated', 'admin_permission_group', (int) $group->getKey());

            return $group;
        });
    }

    public function deleteGroup(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->lock();
            $actor = $this->authorized($actor, ownerOnly: true);
            $group = AdminPermissionGroup::query()->findOrFail($id);
            if (User::query()->where('admin_permission_group_id', $id)->exists()
                || AdminInvitation::query()->where('admin_permission_group_id', $id)->exists()) {
                throw ValidationException::withMessages(['group' => __('A group referenced by accounts or invitations cannot be removed.')]);
            }

            $group->delete();
            $this->audit->record($actor, 'admin_permission_group.deleted', 'admin_permission_group', $id);
        });
    }

    public function updateMembership(User $actor, int $userId, int $groupId, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $userId, $groupId, $enabled): void {
            $this->lock();
            $actor = $this->authorized($actor);
            $user = User::query()->with('adminPermissionGroup')->findOrFail($userId);

            // Provisioned owners have no group and cannot be disabled or reassigned in the UI.
            abort_unless(self::canManageAccount($actor, $user), 403);
            $group = $this->assignableGroup($actor, $groupId);

            $user->forceFill(['is_admin' => $enabled, 'admin_permission_group_id' => $group->getKey()]);
            if ($user->isDirty()) {
                $user->rotateAuthenticationVersion();
                $user->save();
                $this->audit->record($actor, 'user.admin_membership_updated', 'user', $userId);
            }
        });
    }

    private function lock(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK_KEY]);
    }

    private function authorized(User $actor, bool $ownerOnly = false): User
    {
        $current = User::query()->with('adminPermissionGroup')->find($actor->getKey());
        abort_unless($current !== null && ($ownerOnly ? $current->isAdminOwner() : $current->canManageAdminUsers()), 403);

        return $current;
    }

    private function assignableGroup(User $actor, int $id): AdminPermissionGroup
    {
        $group = AdminPermissionGroup::query()->findOrFail($id);
        abort_if(! $actor->isAdminOwner() && $group->can_manage_users, 403);

        return $group;
    }

    private function assertNewAddress(string $email): void
    {
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('An account already uses this email.')]);
        }
    }

    private function assertNoPendingInvitation(string $email): void
    {
        if (AdminInvitation::query()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
            throw ValidationException::withMessages(['email' => __('There is already a pending invitation for this email.')]);
        }
    }

    /** @return array{invitation: AdminInvitation, submitted_to_mailer: bool} */
    private function deliver(AdminInvitation $invitation, #[\SensitiveParameter] string $token): array
    {
        if (! AuthenticationMail::hasSafeTransport()) {
            return ['invitation' => $invitation, 'submitted_to_mailer' => false];
        }

        try {
            // The configured origin is authoritative; never build a credential link from Host/X-Forwarded-Host.
            // Fragments are not sent in HTTP request URLs or referrers.
            $url = rtrim((string) config('app.url'), '/').route('admin.invitation.show', absolute: false).'#'.$token;
            Notification::route('mail', $invitation->email)->notify(new AdminInvitationNotification($url));

            return ['invitation' => $invitation, 'submitted_to_mailer' => true];
        } catch (Throwable) {
            // Preserve a reissuable record, without logging transport details or the secret.
            return ['invitation' => $invitation, 'submitted_to_mailer' => false];
        }
    }
}
