# Enix Platform Today

EnixCMS 2.3.46n16 — audited clean release, adaptive Update Center rollback policy.

## Adaptive backup / snapshot policy

Update Center no longer creates a full CMS + DB backup for every small fix.

- `FILE SNAPSHOT` — ordinary files-only fixes. Only the old versions of files that will be changed/deleted are saved and SHA-256 verified before the first mutation.
- `FILE + DB SNAPSHOT` — migrations/SQL changes. A file snapshot plus a database snapshot is required; in SQLite/recovery failover mode an operational failover snapshot is used.
- `FULL CHECKPOINT` — core/major/platform upgrades, release-branch changes, explicit manifest requirement, or a periodic checkpoint.
- Periodic checkpoint cadence: every 10 successful updates or after 7 days, whichever comes first.
- Retention: 10 active rollback points. When an old rollback expires, heavy snapshot/DB artifacts are deleted but lightweight history is retained up to 100 events.
- Rollback lineage records `sequence`, `parent_rollback_id`, and `checkpoint_id`.

## Verification

The implementation was verified locally before this commit:

- `tests/*.php`: 200/200 PASS
- PHP lint: 1530/1530 PASS
- JavaScript syntax: 14/14 PASS
- stabilization suite: PASS
- release validator: PASS
- final integration audit: OK
- failover replay/conflict/recovery tests: PASS

The exact changed-source bundle is stored in `artifacts/enix_adaptive_backup_changed_sources.tar.gz`.

Full clean source release generated on 2026-10-10:

`cms_clean_20261010_snapshot_policy.zip`

SHA-256: `0237c70cddc138edecdf0f595bb8365ce047fd8865d1e0b7c033cc8e5273a952`
