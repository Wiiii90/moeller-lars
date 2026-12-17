# Admin authentication and account recovery

This document is the canonical application contract for authentication, authorization, multi-factor authentication and password recovery for the artist administration.

Infrastructure-level mail delivery, ingress and secret placement remain owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform). This document describes only the application behavior and the runtime interface it expects.

## Admin route and access boundary

The canonical administration route is `/admin`.

The route is intentionally conventional. Security does not depend on hiding or renaming it. Access is enforced by Laravel/Filament authentication and the application authorization boundary.

Current access contract:

- Filament panel id: `admin`;
- route prefix: `/admin`;
- Laravel session guard: `web`;
- password broker: `users`;
- public self-registration is not enabled;
- `User::canAccessPanel()` requires the `admin` panel and `is_admin=true`;
- passwords remain normal one-way Laravel password hashes and are never recoverable as plaintext.

A valid Laravel user account is therefore not sufficient to enter the administration unless it is explicitly an administrator account.

## Account email identity

Account addresses are trimmed and lowercased by `App\Support\AccountEmail` for administrator provisioning, model writes, login, account editing and password recovery. The shared form helper normalizes before uniqueness validation and dehydration. A spelling-only change is not an identity change and does not require the current password; an actual address change still does. Passwords and reset tokens are never normalized.

The PostgreSQL migration normalizes existing account addresses, refuses collisions without merging or deleting users, and adds a canonical-spelling constraint alongside the existing unique index. Outstanding password-reset links for addresses whose spelling changed are invalidated; users must request a fresh link. Existing passwords, administrator flags and factor credentials are not modified.

## Login and session behavior

The startup presentation begins when the native Login authentication request is sent, with an indeterminate activity rail and the status `Signing in`. Failed authentication, a required second-factor challenge, cancellation and non-protected redirects restore the native form. Only successful full authentication (including any required factor) flashes a boolean arrival marker and retains the overlay across the native intended redirect. The status distinguishes authentication success from loading the destination.

The shared cover is rendered before the protected shell on a successful login arrival or an authenticated full-document GET, including refresh and direct entry with an existing session. Ordinary in-panel Livewire navigation does not receive a new cover. After native initialization, the runtime waits for the real main container to become visible and prepares the local visual runtime and used fonts, including flushing the initial storage chart where present. It then reveals the prepared shell in one rendering turn. The visible rail reports activity rather than invented percentages or equal-weight steps; internal performance marks retain the actual authentication, document, initialization, surface, visual preparation and readiness boundaries. Both an unclaimed cover and an owned cover have a bounded fail-open path; no artificial minimum wait, extra data request or blanket page preload is introduced. Server response time precedes the first document paint and is not shortened by the cover; deferred background reporting is not part of the reveal gate. Actual browser acceptance and measured timing remain separate from this source contract.

The login flow uses Filament's authentication pages on top of Laravel's normal session stack. The panel retains the framework middleware for encrypted cookies, session startup, authenticated-session checks, CSRF protection and route bindings.

Laravel 13's native session guard binds the password signature during login, before the first protected page request; the application does not duplicate that operation. The framework authenticated-session check applies to persistent panel requests and the private preview, media download and upload routes. A successful account password change rotates the remembered-login token and the current session identifier, retaining the current session with its new password signature. Other password-bound sessions and older remembered credentials must be rejected on their next protected request. Password reset already rotates the remembered-login token. The admin session middleware rejects a real pre-existing authenticated session without a stored signature rather than binding it to a new password. Laravel retains ownership of remembered-cookie verification and password-signature checks. The default inactivity lifetime is 120 minutes, with a server-side file session driver by default; deployed values may differ. The example local configuration enables session encryption and permits non-secure cookies for local HTTP only. The session configuration defaults to HTTP-only cookies and SameSite=Lax. Secure transport and the actual production cookie attributes must be verified at the deployed boundary. The fixed authenticated-session age defaults to 720 minutes (12 hours), configured by `ADMIN_SESSION_MAX_MINUTES`. The native remember cookie and its server-side token expiry default to 43200 minutes (30 days), configured by `ADMIN_REMEMBER_MINUTES`. Session activity never renews the fixed session age. An idle session may be restored by a still-valid native remembered credential; this creates a new bounded session. Reaching the absolute age of an existing session clears that browser's recaller and requires a fresh interactive login. A token's persisted expiry is never extended by ordinary requests or cookie restoration. The standard Laravel `web` guard and Eloquent user provider remain authoritative; the account model bounds the native remember token by its stored expiry and authentication version. The native Login event stamps the current session with its fixed start time and account version, including native remembered restoration. A validated recaller also receives its native password signature at that point, even when restoration occurs on a public route before the admin middleware. Protected panel, persistent Livewire, preview and media/upload requests reject missing, expired or stale session bindings. No per-request extra database read is introduced. Runtime acceptance remains open.

The project owns the centered authentication surface through the custom Filament auth pages, `AdminAuthLayout` and `resources/css/admin/auth.css`. The same flat background continues through the outlined form; no cast shadow or raised pane is used. A decorative SVG field around the contour produces diffuse irregular branches, with no sharp visible strokes. The existing Filament system/explicit theme preference determines Light or Dark; the shared optical palette is rose/amber/gold/pale blue in Light and existing amber/orange/lime/cyan in Dark. These decorative hues are distinct from semantic state colors. The login and recovery forms use the shared responsive minimum height, right-aligned secondary navigation and split footer actions. Window width is a single continuous function of available space, retaining a comfortable intermediate width rather than shrinking and expanding at a phone breakpoint. Footer action content shares the form edges and vertical centerline; the symmetrically padded hit areas extend into the surrounding inset by the shared action content offset, including in compact icon-only mode. The left footer icon is aligned with the Remember me checkbox axis, and recovery navigation reuses only the actual outlined X glyph from the dialog close control, alongside the visible Back to login label on the same regular padded action surface as other auth links. No circular control or circled glyph is used. The shared minimum window height reserves the recovery form's field space, with the navigation and action rows anchored at the bottom rather than following the varying field count. Footer actions retain one native action each with icon and label, folding to icon-only in compact action rails while retaining accessible names and tooltips. Shared admin field and action classes own interaction appearance; do not introduce auth-specific hover/focus implementations. Native forms retain submission and validation. Content may expand when validation or narrow viewports require it.

Password fields are masked by default and may be revealed deliberately using the framework's password visibility control.

Sensitive authentication fields must never use per-keystroke or reactive server synchronization. In particular, password/account authentication code must not use Filament `live()`, `liveOnBlur()` or `wire:model.live` for password values. Passwords are sent to the server only as part of the explicit form submission that needs them. This invariant is protected by an architecture test.

## Password policy and generation

`App\Support\AdminPasswordPolicy` is the single password-rule authority for administrator provisioning, account changes and password reset.

### Environment behavior

- Validation, Production and every environment other than `local`/`testing`: 15 to 128 characters.
- `local` and `testing`: 8 to 128 characters and no external breach lookup.
- Character-class composition is not required. Letters, digits, symbols, spaces and Unicode are allowed.
- Strict environments reject obvious administration-specific guesses and use Laravel's uncompromised-password check.
- Existing stored passwords are not revalidated during normal login; the policy applies when a password is provisioned, changed or reset.
- The canonical Laravel hashing driver is Argon2id, with 19 MiB memory, two iterations and one thread as an initial bounded configuration. It processes the entire allowed Unicode password. The native verification path accepts genuinely persisted legacy bcrypt hashes; the framework rehashes them on successful login. No password data rewrite or forced reset is performed by deployment. Production startup requires Argon2id support; target-runtime load and resource acceptance remain necessary.

The relaxed local/testing rule exists only for developer convenience. It is not a production recommendation.

### Generator

`AdminPasswordField` exposes Generate and Copy actions in the Account dialog and password-reset form.

Generation runs in the browser with Web Crypto (`crypto.getRandomValues()`), uses rejection sampling to avoid modulo bias, produces 28-character values from a letters/digits/symbols alphabet and fills the confirmation field at the same time. Copying only happens after an explicit user action.

The generator does not use mouse movement, timing entropy or `Math.random()`. Generated values are not logged or sent to analytics. They reach the application only through the normal form submission needed to hash and store the new password.

A password manager is the preferred storage location for generated credentials.

### Provisioning

`php artisan admin:provision` uses Laravel's configured default password rule, so it cannot drift from Account/reset behavior.

Validation and Production administrator accounts are provisioned independently. Legacy credentials are not imported or reused.

## Account and security surface

Authenticated administrators manage their account from the `Account` action in the user badge. It opens the shared admin dialog system rather than a standalone Filament profile page.

The account dialog owns:

- administrator name and email;
- password changes, with the current password required when changing the email or password;
- optional TOTP setup and disable actions;
- recovery-code regeneration for administrators who enabled TOTP.

There is intentionally no `/admin/profile` account page. Dark/Night mode and Logout remain separate controls in the same Filament user menu and are not coupled to the Account dialog.

## Optional multi-factor authentication

Administrator accounts may enable Filament app authentication (TOTP) with recovery codes, but MFA is not required to enter the administration.

The panel contract is:

- TOTP/app authentication is available but optional;
- recovery codes are enabled for administrators who enable TOTP;
- the `Account` dialog in the user badge is the management surface for TOTP setup, disable and recovery-code actions;
- an administrator without configured MFA can sign in and use the admin normally;
- an administrator who has enabled MFA is challenged according to Filament's MFA flow;
- email is not used as the second authentication factor.

TOTP does not require a phone specifically. Any compatible authenticator can generate the codes, including desktop applications and password managers that support standard TOTP.

`User` implements Filament's app-authentication and recovery contracts. The database stores nullable `app_authentication_secret` and `app_authentication_recovery_codes` fields required by that framework integration. Filament's own concerns and management actions remain responsible for the sensitive-value storage and TOTP/recovery-code semantics; application code must not invent a second implementation.

The Account & Security management row uses plain Enabled/Disabled text in the shared success/danger palette, without a badge or redundant instructional footer. Its native management actions use the shared padded labeled action surface and AdminIcon catalog. The management dialogs reuse the canonical AdminDialog header controls. Setup retains Filament's native two-step Wizard; its existing Back/Previous and Next/Submit actions appear in the header alongside the native X. The common AdminDialog factory supplies the Back action, not an authenticator-specific implementation. The first step's Back action unmounts only setup and returns to Account; Previous on the recovery step returns to the first step. X, Escape and clicking the backdrop dismiss the complete Account/setup action stack through Filament's native parent-cancellation policy, without submitting either form. Setup instructions and the copyable manual secret use the shared explicit centered informational-group presentation around the native QR image, including stacked narrow layouts; the code field's explanation is available through the shared Help control instead of persistent below-field prose. Disable and regeneration use explicit destructive checks, while the new-code acknowledgment retains its required native completion without an X. The acknowledgment action is styled during native action construction, before schema mounting; the provider never resolves a nested modal during schema construction. These credential forms opt out of the generic draft projection; no autosave or duplicated security implementation is introduced. An exhausted recovery-code list is treated as an ordinary failed verification, retaining the native transactional one-time consumption algorithm. Successful setup, disable and recovery-code regeneration rotate the account authentication version and invalidate the stored remembered token in the same native credential write. The account row is locked during that write and stale concurrent credential mutations are rejected. Only the current session that completed the management action is rebound to the new version, with a rotated session identifier but unchanged original start time and CSRF token; its obsolete remember cookie is removed. Other sessions fail their next protected request, even if a factor is later disabled again. Ordinary successful recovery-code consumption does not rotate the version. An in-progress MFA challenge binds both the password and authentication version; a factor change invalidates that challenge. Legacy sessions and remembered credentials require a fresh sign-in after the new forward migration; passwords, factor secrets and recovery-code hashes are preserved. No new authentication guard, token protocol, or background session-cleanup service is introduced.

TOTP secrets and recovery codes are credentials. They must not be logged, copied into Activity/notifications or exposed through application diagnostics. If a setup secret is exposed, abandon that setup and generate a new secret before enabling MFA.

## Password recovery

The administration supports email-based password reset. It never sends the existing password by email.

The request flow is designed to resist account enumeration:

- the request form accepts the account email address;
- every syntactically valid request dispatches the same background job before any account lookup; broker lookup in the job is constrained to `is_admin=true`;
- panel authorization is checked before a reset message is emitted;
- the browser receives the same neutral success message whether an administrator account exists or not;
- a non-admin Laravel user does not receive an admin password-reset message.

Current reset controls:

- reset token lifetime: 30 minutes;
- Laravel password-broker throttle: 60 seconds;
- the Filament request action also applies its own rate limit;
- reset tokens use Laravel's existing `password_reset_tokens` storage;
- the reset link leads back into the Filament admin password-reset flow so the user chooses a new password.

Successful recovery replaces the password through the framework password broker, rotates the remember token, consumes the reset token and clears the submitted password state. The reset page uses Filament's native per-email rate limiter and the canonical notification surface. Passwords are never emailed, logged or made reversible. The broker lookup is explicitly allowlisted to administrator email, token and password. End-to-end and deployed mail acceptance remain required.

## Transactional reset mail

`AdminPasswordResetNotification` is transactional authentication mail. It is separate from the persistent `AdminNotification`/Dashboard inbox contract documented in [ADMIN-NOTIFICATION-CONTRACT.md](notifications.md).

The reset request's neutral Filament feedback is likewise a pre-authentication response, not a persistent admin notification and not an Activity event.

Reset lookup, token generation and mail delivery use the application's existing Laravel background process connection, with no additional permanently running queue worker. The request returns neutral feedback before performing account-dependent work. The queued address is encrypted even at the process-closure boundary. The console process builds the signed URL from the configured application origin. Delivery and dispatch failures emit only generic operational warnings; they do not expose addresses, tokens or mail content. This reduces avoidable timing differences but is not a measured enumeration-resistance guarantee. Production process dispatch and actual mail delivery require acceptance.

Local development defaults to the log mailer for non-authentication mail. Password-reset delivery rejects that transport and the configured logging failover, so development recovery requires an explicitly configured controlled non-logging mail transport. Production/Validation must inject the real mail transport through runtime secrets/configuration. `.env.example` is the variable-name reference and currently documents the intended sender identity as `website@moeller-lars.de`; it does not prove that a deployed SMTP relay is configured or deliverable.

Authentication pages send no-store and no-referrer headers; the application's Apache access-log format omits query strings and referrers on password-reset traffic. The platform must independently redact reset URLs in its ingress logs. The platform owns the concrete SMTP host, port, TLS mode, credentials, relay policy and operational deliverability. No mail credentials belong in this repository.

## Administrator provisioning

Legacy administrator credentials are not imported or seeded.

Initial/explicit administrator provisioning uses:

```sh
php artisan admin:provision
```

The command keeps password entry interactive/hidden rather than accepting a password as a command-line argument. It uses the same canonical password policy as account changes and password recovery. A newly provisioned administrator can use the panel immediately and may enable TOTP later from the `Account` dialog in the user menu.

## Deployment expectations

A deployment that is expected to support password recovery must have working outbound transactional mail before it is considered operationally complete.

At minimum, deployment/release review should establish:

- the required forward migration for MFA columns has been applied;
- the intended administrator account can reach `/admin` without being forced through MFA enrollment;
- the user badge exposes the Account dialog while Dark/Night mode and Logout remain available;
- the strict target-environment password policy is enforced for provisioning, account changes and reset;
- the browser password generator works without a generation-time server request;
- optional MFA can be enabled, challenged and disabled correctly when configured;
- SMTP/runtime mail configuration is injected outside Git;
- the configured sender is accepted by the mail platform;
- a password-reset message can be delivered in the target environment without exposing whether arbitrary addresses are administrator accounts.

Do not use a real password-reset email test as an excuse to place credentials or reset URLs in CI logs.

## Verification ownership

Durable application tests should protect the security contract rather than Filament markup. Current coverage includes private `/admin` access, rejection of authenticated non-admin users, access for administrators without MFA, the user-menu Account surface instead of a standalone profile route, the app-authentication/recovery contract, shared password-policy behavior, the browser password generator, prohibition of reactive auth-field synchronization and admin-only reset mail behavior.

The canonical release verification remains defined in [RELEASE.md](../operations/release.md). Mail-server/runtime verification belongs to the platform/deployment layer, not to unit tests in this repository.

## Admin onboarding and membership

Fresh installations provision the first owner using `php artisan admin:provision`; no reusable password is seeded. The Users workspace is available to owners and group members with Manage Users permission. Existing ungrouped administrators retain owner access. Owners control permission groups; delegated managers may create, invite, or manage ordinary administrators, but cannot grant management permission or change owner access. Existing editorial capabilities remain unchanged.

New in the Users Stage and Add User in the toolbar share two onboarding methods. Create account provisions the administrator immediately with a policy-checked, hashed initial password. It sends no email and does not mark the address verified. Share the initial password separately and ask the user to change it after signing in. Send email invitation lets the recipient set their own password; no account exists until acceptance. A pending invitation is not overwritten by direct provisioning. Pending invitations expire after 48 hours and can be revoked or reissued. Invitation codes travel in mail-link fragments and are submitted only in the acceptance form body. Only token hashes are persisted. The configured application origin and a non-logging mail transport are required. A mail submission is not proof of inbox delivery. Administrator access changes retain user and audit history. Public registrations and profiles remain disabled.
