# Legacy LMS migration assessment

## Status and safety boundary

The supplied MariaDB dump contains 16 tables and 59,776 rows. The write-capable importer and a forward migration are implemented, but neither has been run against the supplied dump, a real clone, or the configured Laravel database. Automated tests use only synthetic data and temporary SQLite files; migrations run by those tests are confined to the test database.

The importer never uses Laravel's configured database connection. It accepts an explicit SQLite clone, is restricted to `APP_ENV=local`, requires `--confirm-isolated-clone`, and rejects configured SQLite database paths. Its default mode is a read-only preflight. Writes require `--commit`, a new `--backup` path, an isolated `--storage-root`, and a fresh clone with all importer destination and archive tables empty. The importer validates the backup checksum, copies media only into the supplied storage root, writes rows in a transaction, and removes copied files if the transaction fails. It does not run migrations.

The new forward-only migration adds legacy enrollment metadata to canonical `course_enrollments`, read status to the raw and canonical message tables, and an aggregate `legacy_import_runs` marker. Its `down()` refuses to remove the schema; restore a verified backup to reverse it. The tagged alignment migration was not modified. Apply migrations to a clone only after separate approval; do not roll back the tagged alignment migration.

**No import has been authorized or performed.** The previous approval covered implementation only. Running the importer or migrations against the actual dump/clone requires separate approval.

## Agreed mapping policies

- Canonical Laravel models and tables are authoritative for active application data.
- Legacy-only or unsupported records remain in their corresponding legacy archive tables where possible. Teacher and course-designer accounts are excluded from canonical users; mailbox credentials are never imported or archived.
- Active source accounts are treated as verified. A source password hash is reused only when its algorithm matches Laravel's configured hasher; otherwise a random unusable password is created and `must_change_password` is set.
- All referenced media must exist under an explicitly supplied media root. Absolute, traversing, external, missing, or invalid image references block import.
- Existing target rows are not merged or overwritten. A non-empty destination table, duplicate source identity, or repeated dump checksum blocks import.

## Source mapping

| Legacy table | Rows | Canonical mapping or disposition |
| --- | ---: | --- |
| `users` | 1,214 | Import only `admin` and `student` accounts to `users`; exclude teacher/designer roles. Compatible hashes are used in `password`, never copied to `password_hash`. |
| `courses` | 2 | Import to canonical `courses`; preserve legacy fields, derive open/closed access from legacy status, and copy any cover into the clone's public media tree. |
| `course_modules` | 16 | Import as per-course `course_sections`, not global `learning_modules`; archive the original rows. |
| `course_teachers` | 0 | Archive; no active teacher relationship is created. |
| `enrollments` | 1,212 | Import to `course_enrollments`, including status, progress, enrollment date, and cohort/class fields; archive original rows. |
| `module_items` | 49 | `document` and `item` become lessons. Supported single-answer MCQs become assessments. Unsupported item kinds and quizzes remain in the archive. |
| `item_blocks` | 211 | Sanitize text/HTML into lesson content; dividers become `<hr>`; referenced files become private course materials. Original blocks remain archived. |
| `item_completions` | 25,471 | Map only to imported lessons and users in canonical `lesson_progress`; preserve other rows in the archive. |
| `item_timers` | 21,369 | Map start time and elapsed seconds to lesson progress, always inactive; archive original timers. |
| `quiz_questions` | 40 | Single-answer MCQs become canonical questions. Multi-answer or malformed questions remain archived. |
| `quiz_settings` | 9 | Map supported settings to canonical assessments; quizzes using unsupported `step` flow remain archive-only. Preserve source rows in the archive. |
| `quiz_attempts` | 9,482 | Import only for supported assessments when every answer maps and recomputed score, total, and percentage match the source. Ambiguous attempts remain archived. |
| `quiz_certificates` | 667 | Import only for supported assessments and imported users; duplicate quiz/user pairs remain archived. New UUID certificate codes are generated. |
| `announcements` | 1 | Import a sanitized active announcement and retain the original legacy row. |
| `messages` | 32 | Import messages between imported accounts, including `read_at`, and retain all original rows. Messages involving excluded accounts remain archive-only. |
| `graph_mailbox_connection` | 1 | Discard. Access and refresh tokens are redacted during parsing and never written or printed. |

Source verification found 2,293 attempts belonging to continuous-flow single-answer quizzes; the one quiz using unsupported `step` flow has 905 attempts and remains archive-only. Of the 2,293, 2,153 had answers that mapped unambiguously and matched the stored score and total; 1,978 also matched the stored percentage to two decimal places. Other attempts are retained only in the archive. The source has no duplicate enrollment pairs or duplicate certificate quiz/user pairs.

## Media handling

The dump references course covers in 2/2 courses, avatars in 12/1,214 users, files in 3/49 module items, and files in 74/211 item blocks. Their availability has not been verified. A missing media root or any unresolved reference blocks import. Image references must be readable supported image files; non-image lesson files are copied to the private disk. New paths are content-independent hashes under `legacy-import/`, and copied files are removed if database writes roll back.

## Commands

Read-only preflight:

```text
php artisan legacy:import "C:\path\to\legacy.sql" --clone-db="C:\path\to\isolated-clone.sqlite" --assets="C:\path\to\legacy-media" --storage-root="C:\path\to\clone\storage\app" --confirm-isolated-clone
```

The report contains aggregate counts and blockers only; it does not print personal data, message bodies, content, password hashes, or tokens. Review `can_import`, clone conflicts, and media checks before any write.

Commit mode additionally requires a **new** backup path:

```text
php artisan legacy:import "C:\path\to\legacy.sql" --clone-db="C:\path\to\isolated-clone.sqlite" --assets="C:\path\to\legacy-media" --storage-root="C:\path\to\clone\storage\app" --backup="C:\path\to\clone-before-import.sqlite" --confirm-isolated-clone --commit
```

Do not run this command on a real clone until the user separately approves the migration and import run. The current test suite verifies successful mappings, unsupported-data archiving, media copying and validation, non-empty clone refusal, rollback, and that the configured test database remains unchanged.

## Remaining cutover checks

1. Obtain and verify the full media bundle; do not waive missing-asset checks.
2. Separately approve forward migrations and an importer run on a disposable, restorable SQLite clone.
3. Review the aggregate preflight and backup; confirm the clone is isolated and its destination tables are empty.
4. Reconcile imported and archived row counts, media files, account access, assessments, attempts, certificates, and student progress.
5. Obtain separate production approval, a verified production backup, and a maintenance window before any production change.
