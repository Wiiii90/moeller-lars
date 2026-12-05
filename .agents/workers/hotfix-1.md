# Hotfix Worker 1

- Branch: `hotfix/v0.4.1`
- Lease: 1
- State: Active; coordination and independent review
- Registration base: `7a72a7c4d73f9d2b4bb10ba93e63e0cc62e77d4d`

## Assignment

Coordinate the six active implementation workers at the owner's direction; review actual diffs, scope, architectural consistency, regression coverage, verification evidence and blockers when asked. No application implementation claim. The owner approves designs, implementation starts, acceptance, retirement and release actions.

## Current evidence and next step

All seven registrations checked. Issues #218–#223 allocated to workers 2–7. #222 clarified as Settings rather than Account & security. Owner additionally approved the fixed hotfix local-preview launcher and shared build logic. Checked dev and hotfix: all 163 migration files and Compose configuration match byte-for-byte. Hotfix entry delegates to the existing preview script; it explicitly selects the maintenance branch and aborts before Docker operations on migration-source divergence. Source reviewed; Windows/Docker execution not available in this chat. The hotfix launcher exists on the hotfix branch; making it directly available from a dev checkout requires the separately coordinated selective tooling transfer to dev. A local preview was blocked by the user-reported untracked `qualification-logs.zip` after qualification. The user requested stronger cleanup rules. The shared protocol now requires a pre-task status baseline, scoped cleanup including failure paths, and verified absence of task-generated tracked/untracked/ignored outputs before handoff; AGENTS.md links to this gate. Local deletion was instructed but has not been independently verified. Pending durable consolidation: selectively propagate this shared rule to the published dev and testing methods through their authorized owners; preserve branch-local records. Wait for requested progress or review checks; do not launch implementation or qualification on behalf of workers.

## Out-of-scope findings

None.
