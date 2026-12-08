# Hotfix Worker 2

- Branch: `hotfix/v0.4.1`
- Lease: 3
- State: Active; implementation authorized 2026-12-05
- Registration base: `a4db985993a2dee689f588fc3d42bd9f4bf9eaa9`

## Assignment and ownership

Own all of #218: authentication, session security, Account & security, passwords, optional app-based two-factor authentication and recovery codes, authentication email, and focused security/regression tests. This scope remains with hotfix-2 across chat replacements and context exhaustion; a replacement must recover this record, current issue and source. Do not redesign Settings or implement #222; coordinate Contact mail with #223. User explicitly authorized implementation, iterative clean revisions and cleanup on 2026-12-05. No unsolicited CI, deployment or protected-data mutation.

## Accepted owner decisions (2026-12-05)

- Preserve and improve the existing Laravel/Filament stack; prioritize actual session/token/cookie architecture, access boundaries, password hashing and security, not merely proving authentication exists.
- Login: transform actual existing form into established admin language, not an independent generic concept. Keep centered composition, but not a modal or generic card; remove existing border/rounding and arbitrary 432px restriction. Derive a monochrome architectural “admin tunnel” from the actual favicon: central white area with black outward-extending surfaces at top/left/right/bottom. Refine iteratively, responsive consistently with the rest of the site. No orange sign-in button. Keep Lars Möller eyebrow and Administration heading with much smaller separation. Remove “Sign in to manage the website” entirely. Use actual shared typography, checkbox, input, spacing/alignment and icon-action grammar. Put Forgot password on the same row as Remember me. Review/remove redundant required-field stars on login. Keep email login unless a reason for username is agreed; owner asked for comparison, not explicit username addition. Sign in and View Site should be icon buttons; reuse existing navigation View Site icon, inspect existing icon vocabulary for sign-in. No generated mockups; real browser review decides visual refinements.
- Account: owner reports Generate, Copy, saving and password changes fail; reveal is missing and should be enabled. Confirmation/current-password validation, cancellation, factor enrollment and recovery codes are unverified in actual use. Do not treat source presence as functionality. Owner provisionally likes proposed layout, but require shared Admin dialog/controls and actual browser review. Repair all existing functions end to end; no per-keystroke password sync, no autosave, no secret logging. Password reveal is deliberate and available for password fields. Keep existing secure generator if correct, repair integration rather than replace algorithm.
- Security proposal approved: production minimum 15 characters, maximum 128 if fully supported, no arbitrary composition/rotation, retain compromised-password and context screening, verify long/Unicode password hashing and avoid truncation. Rotate session on login, invalidate on logout, keep current session after password change while revoking others, revoke all previous sessions after reset, require current password for email change, fresh authentication for factor disable, invalidate old recovery codes on regeneration, 30-minute single-use reset links. Optional existing second factor remains; no requirement change authorized. Verify trusted HTTPS links, enumeration/timing, throttles, access and sensitive-data exposure. Review existing dependencies and settings within scope.
- Email: provisional approval of restrained site-consistent reset mail, no generic Laravel branding, greetings or marketing; preserve link and recipient semantics and plaintext fallback. Owner wants actual output review. Coordinate other outgoing templates with #223.
- Tests: durable focused regression coverage is mandatory, including actual browser controls and complete authentication/security flows. No invented success claims. Clean rejected paths rather than hide/duplicate them.

## Current evidence and next step

Initial source orientation at `5dffb8a032d46ee5e42d12d4b958439a0ba8a060`: AdminPanelProvider, Login, RequestPasswordReset, ResetPassword, AdminAppAuthentication, AccountMenuAction, AdminPasswordField, AdminPasswordPolicy, User, AdminNotifier, admin-password-tools.js, auth.css, mail notification, session/auth config and existing auth tests inspected. Panel uses web session guard and users password broker; password reveal is explicitly disabled; generator implementation has isolated random-source tests but no demonstrated browser integration; synchronous reset email creates timing risk; example config uses bcrypt rounds and file sessions, actual deployed values not verified. Prior source inspection does not prove runtime behavior. Start with security/session/password foundations, then account functionality and actual login styling, email and focused acceptance. Verify latest head/lease before each write. Record exact changes, checks and blockers; no tests executed yet.

## First implementation slice

- Make the existing Filament authenticated-session middleware persistent; add Laravel authenticated-session checks to private preview/media/upload routes, and use the admin login redirect for expired sessions.
- Bind successful login immediately to the password signature; rotate remember token and current session identifier on account password change; constrain reset credentials to administrators. Prevent the camel-case password fields from being flashed. Enable deliberate reveal and remove the rejected login subheading. Add focused stale-session route tests and update the auth contract.
- Source evidence only; tests not executed. Still open: exact Livewire session behavior, old sessions with no stored signature, factor-change session revocation, actual account submission/generator/copy reproduction, long-password hashing migration, remaining visual changes and email. No deployment.

## Further owner correction and visible implementation

The CMS is intended to evolve into a general system with future user databases and potentially substantial user populations. Do not justify architecture by assuming a small user population; compare server-side sessions, opaque tokens and self-contained tokens by security, revocation, scalability and application topology. No stack replacement authorized. Owner prioritizes actual product implementation over repeated reports and test-only work.

Implemented the first visible tunnel iteration using the four planes from the real favicon, shared control tokens and required-marker rules, existing View Site icon, a Sign In icon, and the Remember/Forgot row. Actual browser rendering and interaction still need acceptance. This is not a claim of successful execution.

## Account and mail implementation

- Verified the locked Filament 5.12.1 Action source: custom Alpine click handlers do not disable the default Livewire action handler. Password Generate/Copy had both handlers; now explicitly disable the server action handler and scope lookups to the owning modal/form. Preserve the existing secure generator and provide truthful transient feedback, including clipboard failure.
- Account optional password fields explicitly nullable, reject orphan confirmation, hash at the validated write boundary, allowlist account mutations, require actual panel authorization, rotate session identifier without invalidating the mounted Livewire CSRF token.
- Reset request and reset submit use monochrome icon actions; transactional reset mail has project-owned HTML and plaintext views. MFA time window reduced from eight 30-second steps on either side to one; vendor already provides fresh password plus factor verification and hashed one-use recovery codes.
- Browser/runtime acceptance remains unexecuted. Do not equate these commits with a verified repaired Account workflow. Remaining architecture work includes hashing algorithm migration, absolute session lifetime, factor-change revocation, actual runtime configuration and mail/link timing.
 
## Tunnel visual refinement (2026-12-08)

The owner accepted the four-plane composition and the first visual reference with thin diagonal joints and restrained shaded walls. Add only a single black inset rectangle, equally spaced on all four sides, with subtle shading at the white opening's edges. Preserve original typography, icons, form geometry, square corners and behavior; no chamfers, corner marks, extra lines, texture or image assets. Implement on the actual page, not another mockup. The owner refined the design again: the diagonal joints and perimeter must both be 10 CSS pixels wide, with continuous shading and a softer inner rectangular contour. The shared frame material and derived 45-degree polygon offset now own both widths and the transition; the white surface keeps square corners and a subtle edge gradient. Typography, controls and responsive form layout remain unchanged. Browser acceptance pending.

## Shared authentication window geometry

Owner requests consistent responsive opening dimensions across login and recovery, with Back to login replacing Forgot password on the right above the footer, View Site bottom left and submit bottom right. Shared layout now owns navigation links and View Site actions, native forms own submission and validation. Shared minimum height and flexible schema layout anchor the options/actions without clipping additional validation content. Reset password pairs its new and confirmation fields when space permits. Removed the superseded reset render hooks and partials. Browser acceptance pending; no runtime claims.

## Follow-up acceptance and control repair (2026-12-08)

Owner requests a whiter, polished shared frame and closure of the previous review findings. Lightened the same continuous frame material and softened the contour; preserved geometry. Reused the canonical icon-action and field classes for login/recovery controls and password suffix/visibility actions; removed auth-local icon background/focus suppression. Shared text-action hover for the secondary navigation. Removed duplicated reset email throttling in favor of the locked Filament implementation and its notification extension; explicitly allowlisted reset credentials and clear secrets on successful submission. Runtime acceptance not yet performed.

Still open: actual mail delivery and measured timing; target-runtime hashing resource/migration acceptance; factor-change revocation and maximum session age; account save/generator/copy and optional second-factor lifecycle browser acceptance; remaining auth CSS negation debt and equal-height/hover responsive browser verification. Production requires secure cookies, but deployed session values are not verified. Do not equate source changes with runtime success.

## Recovery delivery and lifecycle slice

Reused the existing background process connection to move the entire account lookup and delivery outside the response. The job encrypts the submitted address before process serialization, uses the native password broker and fixed admin panel, generates the signed URL in the console process and emits generic warnings without secret/recipient details. All valid addresses take the same dispatch path. This is not a guarantee of delivery or durable queue retry; actual process and mail acceptance remain required. Added synthetic feature coverage for dispatch parity, recipient authorization, valid link/reset/login, invalid/expired/non-admin tokens, password mismatch and token consumption. Removed redundant auth field decoration (AdminControl already owns the wrapper) and placed native password visibility styling at that same shared owner. No tests run.

## Password hashing and credential boundary slice

Configured the framework's Argon2id driver (19 MiB, two passes, one thread) as the sole writer; native verification retains existing persisted bcrypt hashes and Laravel's login rehash upgrades them. Added a production capability check, synthetic long Unicode and legacy-login tests. Native PHP 8.4.24 in the available isolated tool environment verified a 128-character Unicode password, rejection of an alternative final character and detection of a legacy bcrypt hash requiring rehash; this was not the application runtime. Removed redundant manual login signature assignment after reading Laravel 13.43.0 SessionGuard::login. The shared protected-route session middleware extends native verification to reject unbound pre-existing authenticated sessions. Added authentication response protections, Apache reset-query/referrer log redaction, logging-mailer rejection, and explicit reused-token rejection coverage. The reverse proxy's own log policy and actual mail configuration remain platform acceptance gates. No production data changes or deployments; application tests remain unexecuted.

## Out-of-scope findings

None established.
