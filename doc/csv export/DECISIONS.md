# CSV export migration – decisions and open questions

For discussion in the team. Tracker: [CSV_EXPORT_MIGRATION.md](CSV_EXPORT_MIGRATION.md),
background: [research.md](research.md).

**Context:** Confluence is dropping XML exports. Only the analyze step will know
the input format (CSV now, direct DB later), so Extract, Convert and Compose stay
unchanged.

---

# Part 1: Open questions

## Blocking

### Q1. Deleted content
- Goal: a near-identical `workspace.sqlite` for XML and CSV exports of the same space.
- **Findings** (showcase `Exp1`, XML vs CSV of the same space, 2026-12-03):
  - The XML has 10 deleted objects: 5 Pages ("This will be deleted", "This will be purged", "A", 2 templates), 4 CustomContent and 1 Attachment.
  - The CSV contains **none of the deleted pages or custom content** (trashed and purged look the same). Their 9 body contents and about 19 content properties are also absent.
  - The CSV **does** contain the deleted attachment (`content_status = deleted`).
  - Statuses seen in all samples: `current`, `draft`, `deleted`. An older XML export also had one `archived`. How CSV represents archiving is unverified.
- **Downstream behavior:**
  - Most queries, title extraction, comments, body-ID fallback and sidebar filter on `current` or skip other statuses. `LogSkippedDeletedAttachments` logs deleted attachments.
  - Exception: `TitleBuilder` walks the parent chain over **all** `pages` rows, and lookups by page id (wiki title, Confluence title, space id, `pageIdExists`) do not filter by status. A current page under a deleted parent would get a different wiki title if the parent row is missing.
  - In all showcase XML files, no current object has a non-current parent or container, so output would not change there.
- **Proposal:**
  1. Store `content_status` verbatim, including `deleted` where the CSV has it.
  2. Accept that deleted pages and custom content are absent from the CSV. Log one info line per unit.
  3. Log every current page whose parent id is not found in the CSV, so the gap is visible.
  4. Add a synthetic test: a current child of a deleted parent, wiki titles with and without the parent row.
  5. Keep the XML path unchanged. Whether to drop deleted rows in both formats can be decided later.
- **Decide:** is the residual DB difference (deleted pages and custom content) acceptable under the "no silent loss" rule?

### Q2. User mentions in page bodies
- Cloud CSV bodies use `ri:account-id`. The converter reads only `ri:userkey`, so every mention becomes a broken link.
- **A (proposed):** analyze adds `ri:userkey` to each `ri:user` and keeps `ri:account-id`. The key comes from `user_mapping` via the account id (aaid), otherwise the account id itself, with a log entry.
  - Lossless, with no converter change.
  - The stored body differs slightly from the source.
- **B:** the converter resolves account ids through its DB lookup.
  - Body content stays untouched.
  - Several converter classes change, and the format leaks into later steps.
- **Decide:** A or B.
- **Findings** (showcase `Exp1`, XML vs CSV, 2026-12-03):
  - XML body: `<ri:user ri:userkey="712020:e317…"/>`. CSV body: `<ri:user ri:account-id="712020:e317…" ri:local-id="…"/>`. After A the CSV body is not byte-identical (extra attributes) but converts identically.
  - In this Cloud sample the XML `userkey` equals the account id, so using the account id as key matches the XML. Old Server-era users (e.g. `8a7f808a…`) have a different key and need `user_mapping`.
  - Option A does **not** make the `users` table identical: XML 6 users, CSV 5 (the user mentioned in the body, `712020:e317…`, is missing in `user_mapping`).
  - Usernames differ for some users: `712020:42edc1f6…` is `daniel.riedmueller@hallowelt.com` in the XML and the account id in the CSV. The two add-on users also differ (account id in the XML, `addon_…` in the CSV). So wiki user names (`makeMWUserName`) differ for those users. Email is absent in both.
  - A mention of a user missing in the CSV falls back to the raw account id, which matches the XML in this sample.
- **Proposal:** A. Identical user rows are impossible because the export lacks the data; a `--usermap` is needed for readable names either way.

### Q3. Drafts and history
- In the research sample, the CSV has 28 draft rows and the XML 17. The cause is unexplained.
- Showcase `Exp1` shows the same pattern: the CSV has 5 draft pages (with bodies) that the XML lacks, each a draft of a page that exists in both. The XML has no drafts the CSV lacks. So the difference looks systematic, not caused by edits between exports. The `DATABASE` and `EMBED` content types (CSV) are exported as `Page` in the XML.
- Proposed rule: historical version = `prevver` set and `content_status = current`. Drafts are excluded, as in the XML.
- **Decide:** confirm the rule, and confirm whether the sample exports were meant to be equal.

### Q4. `ext-zlib`
- The `*.csv.gz` files in the sample are plain text (0 of 56 have the gzip magic bytes).
- Real gzip files appear in **site backup** CSV exports (not verified here; no sample).
- **Two CSV flavors:**
  - **Space export** (our sample): `*.csv.gz` files are plain text. This is the focus of the current work.
  - **Site backup**: real gzipped files. It would be handled by another source adapter later (same layering as the DB source: `IExportSource` plus a table reader), and it may differ in layout and content scope. This is out of scope for now.
- **Option 1:** don't add the extension. Read plain files, and fail with a clear error on real gzip. Sufficient for space exports.
- **Option 2:** add `ext-zlib` to `composer.json` `require`, so both work. Needed once the site backup adapter is built.
- Adding it is a manifest change and needs approval. Q9 may bring similar extension requirements for DB drivers.
- **Proposal:** Option 1 for now. The table reader keeps the gzip sniffing, so the site backup adapter only needs `ext-zlib` added later.
- **Decide:** Option 1 or 2.

## DB source

### Q8. Scope
Cloud offers no DB access, so the DB source realistically targets Server/Data Center. Its schema and user tables (e.g. `cwd_user`) differ from the Cloud CSV. **Decide:** is it Server/DC only?

### Q9. DB engines
Which of PostgreSQL, MySQL, MSSQL and Oracle must be supported? Each needs a PDO driver, which is an extension and possibly a manifest change. Each may also need dialect-specific SQL. **Decide:** the minimum set.

### Q10. Attachment files
The DB holds no files. Options: configure the Confluence home or shared-home path, or require a copy of the attachments folder. The on-disk layout of Server/DC versions may differ from the one we know and has not been verified. **Decide:** how files are located.

### Q11. Timing
Either build only the interfaces now (`IExportSource`, `ITableReader`) and the DB source later (proposal), or implement the DB source in the same project. **Decide:** which.

## Non-blocking

### Q5. Sample data
The BLOGPOST and page-template mappings and the my/team label namespaces are unverified because the sample contains none. **Provide:** anonymized CSV snippets.

### Q6. Log messages
Several messages use `xmlReader->baseURI`, which is empty for synthesized fragments. **Decide:** source-neutral description, accept empty, or keep as is.

### Q7. Enhancements
The CSV contains whiteboard payloads and page restrictions (`content_permissions`, 33 rows in the sample). Neither is migrated today. **Decide:** separate enhancement ticket or not.

---

# Part 2: Already decided

### D1. Architecture: only the analyze step changes (Option A) ✅
- Only analyze knows the export format. Extract, Convert and Compose read everything from the SQLite DB and don't care whether the source was XML, CSV or a database.
- A source layer sits behind `ConfluenceAnalyzer`. The CSV source joins the tables and re-creates one XML fragment per entity, in the same shape Confluence writes. The existing 12 processors read these fragments unchanged through `XMLReader`.
- Why: it is the smallest change. The stored JSON has the same shape as today, the XML path stays regression-free, and the existing processor tests act as the contract.
- Rejected alternatives:
  - **B:** a neutral record DTO that touches every processor. It stays open as a later refactor.
  - **C:** separate CSV processors. They would duplicate the business rules.
  - **D:** a pre-step that writes `entities.xml`. It needs a multi-GB intermediate file.

### D2. Step names stay unchanged ✅
- Analyze reads the raw export into the DB. Extract derives titles and metadata from it. The names look swapped relative to their verbs, but the order is correct because extract depends on the analyze DB.
- Renaming would break the CLI commands, scripts, docs, `bin/migrate-confluence` and the `Analyzer/` and `Extractor/` namespaces.
- A rename could be a separate ticket with deprecated aliases. It is unrelated to the CSV work.

### D3. Pluggable sources, including a future direct-DB source ✅
- The layering is:
  1. `IExportSource` handles discovery, descriptor and entity iteration. It is the pluggable seam.
  2. `RelationalExportSource` holds the shared table-to-entity logic: joins, normalization, the XML builder, `ri:userkey` and attachment paths.
  3. `ITableReader` streams rows per table name. `CsvTableReader` comes first and `DbTableReader` (PDO, read-only) later.
- A DB source then only needs a table reader and a config adapter. The CSV export is a raw dump of the Confluence tables, so the mapping can be shared.
- Constraints already noted:
  - Units become spaces selected by config.
  - `--workers` slices by space.
  - `export_properties` gets a source-neutral value, with no schema change.
  - Credentials are never logged or stored in the DB.

### D4. Format differences are resolved in analyze ✅
- **Attachment paths.** CSV stores every version under its own id (`<container>/<own id>/<version>`), while XML stores them under the original id. The reference is built with the right layout at analyze time. The stored path is valid for both formats and files are not copied.
- **Normalization.**
  - `\r\n` becomes `\n`.
  - Timestamp fractions are padded to 3 digits.
  - An empty cell means the property is absent.
  - FOLDER and WHITEBOARD become Page with `isFolder` or `isWhiteboard` flags.
  - `]]>` inside CDATA is split correctly, and invalid XML characters are logged.
- **Marker detection.** `entities.xml` wins over `content.csv.gz` if both exist. The chosen format is logged. A generic `*.csv` is not a marker, because XML exports contain one.
- *The `ri:userkey` handling is still open (Q2).*

### D5. Quality rules ✅
- Nothing is silently lost or merged. Every skipped row, invalid character, unknown content type, dangling reference or unmappable user is logged.
- Counts are checked against `space_export_counts.csv.gz`.
- The XML path stays regression-free. The existing unit and `FullMigration*Test` suites must stay green.
- Tests use synthetic, anonymized fixtures under `tests/phpunit/data/`. No real customer data is used.
- `composer run test` and `composer run unittest` must pass. There are no schema migrations, and no composer changes without approval.

### D6. Known export limits are accepted as unavoidable ✅
- Users have no email, the username is the account id, and there are fewer users than in XML. A `--usermap` is effectively required for readable names.
- Deleted content is absent (see Q1).
- Not migrated, as with XML today: page restrictions, whiteboard payloads, likes and the inline-tasks table.
