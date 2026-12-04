# Hotfix Worker 6

- Branch: `hotfix/v0.4.1`
- Lease: 7
- State: Active; assigned, awaiting design discussion and implementation approval
- Registration base: `540398496962b31b2e6beb8e10026a906dd6e0d1`

## Assignment

Own #222: browser-local visitor exclusion in the distinct top-right Settings dialog (`AccountMenuAction::settingsAction()`), not Account & security or Analytics. Preserve cookie/marker semantics and actual visitor reporting; platform #55 is a separate release dependency, not an application-branch implementation task. Do not redesign authentication or wider preferences.

The current [issue](https://github.com/Wiiii90/moeller-lars/issues/222) is the detailed acceptance contract. This is an owner-authorized assignment, not approval to implement before the discussion.

## Current evidence and next step

Registration verified; branch-local method and protocol consulted. No application changes, test execution or deployment recorded. Read the current issue and actual branch source (entrypoint, canonical owner, direct consumers and relevant existing tests); present a source-grounded proposed plan to the owner and resolve design or policy questions before implementation. After explicit approval, complete the assigned scope and focused regression coverage. Integrate intervening branch commits before publishing; shared source files are not exclusive reservations. No unsolicited Continuous Integration, deployment or protected-data mutation.

## Out-of-scope findings

None.
