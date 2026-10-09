# Adaptive Update Center rollback policy

## Goal

Replace the unconditional pre-update full backup with a verified rollback point whose scope matches the actual update risk. Small frontend/backend fixes must not create another full copy of the CMS and database.

## Policy

### FILE SNAPSHOT
Used for an ordinary files-only update. The Update Center stores only pre-update versions of files that are modified or deleted. Newly created files are tracked in the manifest and removed on rollback. The snapshot is SHA-256 verified before the first file mutation.

### FILE + DB SNAPSHOT
Used when the package contains migrations or SQL/database changes. The file snapshot remains mandatory. Database snapshot is added only for the affected database surface. If failover is currently authoritative in SQLite/recovery mode, the existing operational failover snapshot path is used instead of forcing MySQL.

### FULL CHECKPOINT
Used for core/major/system/platform upgrades, release-branch changes, explicit manifest requirements, and scheduled checkpoints. A verified full checkpoint is created before mutation in addition to the normal rollback snapshot.

Scheduled checkpoint: every 10 successful updates or when 7 days have passed since the last full checkpoint.

## Retention

- 10 active rollback points.
- Old snapshot/database payloads are deleted after rollback retention expires.
- Their history record is preserved with expiration metadata.
- Lightweight update history is retained up to 100 events.
- History records form a lineage with `sequence`, `parent_rollback_id`, and `checkpoint_id`.

## Safety gates

An update aborts before the first mutation if the rollback artifact required by the selected policy cannot be created or verified. Database-changing updates abort if their DB snapshot cannot be created. A package requiring a full checkpoint aborts if the checkpoint cannot be created and verified.

## Failover

The policy does not remove or downgrade failover. During SQLite/recovery authority, database protection uses the failover operational snapshot path. Existing replay, conflict, encrypted-vault, checksum and recovery tests remain enabled and pass.
