# Hotfix Worker 2

- Branch: `hotfix/v0.4.1`
- Lease: 3
- State: Active; assigned, awaiting design discussion and implementation approval
- Registration base: `a4db985993a2dee689f588fc3d42bd9f4bf9eaa9`

## Assignment

Own #218: complete authentication surfaces and all existing password/security controls in Account & security (`AccountMenuAction::configure()`), including Generate Password, login redesign, reset/recovery, authentication mail and the issue's bounded security review. Do not redesign Settings or implement #222. Agree visual and security-policy decisions with the owner before implementation.

The current [issue](https://github.com/Wiiii90/moeller-lars/issues/218) is the detailed acceptance contract. This is an owner-authorized assignment, not approval to implement before the discussion.

## Current evidence and next step

Registration verified; branch-local method and protocol consulted. No application changes, test execution or deployment recorded. Read the current issue and actual branch source (entrypoint, canonical owner, direct consumers and relevant existing tests); present a source-grounded proposed plan to the owner and resolve design or policy questions before implementation. After explicit approval, complete the assigned scope and focused regression coverage. Integrate intervening branch commits before publishing; shared source files are not exclusive reservations. No unsolicited Continuous Integration, deployment or protected-data mutation.

## Out-of-scope findings

None.
