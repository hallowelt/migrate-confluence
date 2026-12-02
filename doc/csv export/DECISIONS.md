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
- The XML export has 2 pages with `contentStatus=deleted`. The CSV has none.
- No code under `src` refers to deleted content. Downstream queries already use `content_status = 'current'`, so it is probably ignored today.
- **Proposal:** accept the loss and log one info line, "CSV export contains no deleted content".
- **Decide:** is that acceptable under the "no silent loss" rule?

### Q2. User mentions in page bodies
- Cloud CSV bodies use `ri:account-id`. The converter reads only `ri:userkey`, so every mention becomes a broken link.
- **A (proposed):** analyze adds `ri:userkey` to each `ri:user` and keeps `ri:account-id`. The key comes from `user_mapping` via the account id (aaid), otherwise the account id itself, with a log entry.
  - Lossless, with no converter change.
  - The stored body differs slightly from the source.
- **B:** the converter resolves account ids through its DB lookup.
  - Body content stays untouched.
  - Several converter classes change, and the format leaks into later steps.
- **Decide:** A or B.

### Q3. Drafts and history
- In the sample, the CSV has 28 draft rows and the XML 17. The cause is unexplained.
- Proposed rule: historical version = `prevver` set and `content_status = current`. Drafts are excluded, as in the XML.
- **Decide:** confirm the rule, and confirm whether the sample exports were meant to be equal.

### Q4. `ext-zlib`
- The `*.csv.gz` files in the sample are plain text (0 of 56 have the gzip magic bytes).
- Real gzip files may appear in other exports.
- **Option 1:** don't add the extension. Read plain files, and fail with a clear error on real gzip.
- **Option 2:** add `ext-zlib` to `composer.json` `require`, so both work.
- Adding it is a manifest change and needs approval. Q9 may bring similar extension requirements for DB drivers.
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
