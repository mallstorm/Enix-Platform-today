# Legacy pre-baseline tests

These checks were written for the 2.3.46n16 line and assert the *existence or text of historical
migration files* (`data/migrations/001..131`) or of services that 2.3.55 removed.
2.3.55 performed a baseline reset: every historical migration is squashed into `install/schema.sql`
(the schema is a strict superset of the n16 schema: 439 tables vs 334 — verified), and
`data/migrations/` only carries declared post-baseline changes (`post_baseline.json`).

They are kept for reference and are **not** executed by `scripts/run-stabilization-tests.sh`.
Do not delete them without porting any still-relevant assertion to `install/schema.sql`.
