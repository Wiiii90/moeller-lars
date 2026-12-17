<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\AccountEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'admin_region', 'admin_number_format', 'admin_time_format', 'admin_time_zone', 'admin_language'])]
#[Hidden(['password', 'remember_token', 'remember_token_expires_at', 'remember_token_version', 'auth_session_version'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'remember_token_expires_at' => 'immutable_datetime',
            'is_admin' => 'boolean',
            'dashboard_notification_retention' => 'integer',
            'dashboard_delete_without_confirmation' => 'boolean',
            'pages_delete_without_confirmation' => 'boolean',
            'custom_page_delete_without_confirmation' => 'boolean',
            'gallery_delete_without_confirmation' => 'boolean',
            'journal_delete_without_confirmation' => 'boolean',
            'storage_delete_related_artworks' => 'boolean',
            'admin_auto_publish_preferences' => 'array',
        ];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::make(set: AccountEmail::normalize(...));
    }

    public function authenticationVersion(): string
    {
        return (string) $this->getAttribute('auth_session_version');
    }

    /** Invalidate previous sessions and remembered credentials in the same model save. */
    public function rotateAuthenticationVersion(): void
    {
        $this->setAttribute('auth_session_version', Str::random(40));
        $this->setRememberToken(null);
    }

    public function getRememberToken(): ?string
    {
        $expiry = $this->getAttribute('remember_token_expires_at');

        // The native Eloquent provider calls this accessor before accepting
        // a recaller. Browser expiry alone cannot reject a replayed cookie.
        if ($expiry === null || $expiry->lessThanOrEqualTo(now())
            || $this->getAttribute('remember_token_version') !== $this->authenticationVersion()) {
            return null;
        }

        return parent::getRememberToken() ?: null;
    }

    public function setRememberToken(#[\SensitiveParameter] $value): void
    {
        parent::setRememberToken($value);

        $this->setAttribute('remember_token_expires_at', filled($value)
            ? now()->addMinutes((int) config('auth.guards.web.remember'))
            : null);
        // Bind the token to the version seen at issuance, including when a
        // concurrent factor change commits before the token write completes.
        $this->setAttribute('remember_token_version', filled($value)
            ? $this->authenticationVersion()
            : null);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && (bool) $this->getAttribute('is_admin');
    }

    /** @return BelongsTo<AdminPermissionGroup, $this> */
    public function adminPermissionGroup(): BelongsTo
    {
        return $this->belongsTo(AdminPermissionGroup::class);
    }

    public function isAdminOwner(): bool
    {
        return (bool) $this->getAttribute('is_admin')
            && $this->getAttribute('admin_permission_group_id') === null;
    }

    public function canManageAdminUsers(): bool
    {
        return (bool) $this->getAttribute('is_admin')
            && ($this->isAdminOwner() || $this->adminPermissionGroup?->can_manage_users === true);
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class, 'admin_user_id');
    }
}
