# CSV export migration – progress tracker

Confluence is dropping XML space exports; only CSV export remains. This
document tracks the work to support CSV as input for the pipeline
(analyze → extract → convert → compose). Background and verified facts:
[research.md](research.md).

Status legend: `[ ]` open, `[~]` in progress, `[x]` done, `[!]` blocked / needs decision.

## Goals

- Only the **analyze** step knows about the export format. Extract, Convert and
  Compose are format-blind and read everything from the SQLite DB.
- XML path stays regression-free (existing tests unchanged and green).
- No silent loss: every skipped row, invalid character, unknown content type,
  dangling reference or unmappable user is logged.
- Step names (analyze/extract/convert/compose) stay as they are (decided).

## Design decisions

- [x] **Architecture: Option A** – source abstraction behind `ConfluenceAnalyzer`.
  A `CsvExportSource` joins the CSV tables and re-creates per-entity XML
  fragments that the existing, unmodified processors read via `XMLReader`.
  Option B (neutral record DTO) is a possible later refactor.
- [x] **Analyze-only scope.** Format differences are resolved in analyze:
  - Attachment path: own-id layout (`<container>/<own id>/<version>`) resolved
    when the reference is built; stored reference is valid for both formats.
  - User mentions: add `ri:userkey` to `ri:user` elements and keep
    `ri:account-id` (additive, lossless). Key from `user_mapping` via aaid;
    otherwise the account id is used as key and a log entry is written.
  - Normalization: `\r\n` → `\n`, timestamps padded to 3 fraction digits,
    empty cell = absent, FOLDER/WHITEBOARD → Page with flags.
- [x] **Pluggable sources (new requirement).** A later source with direct Confluence DB access must be addable. Layering:
  1. `IExportSource` – discovery, descriptor, entity iteration (pluggable seam).
  2. `RelationalExportSource` – shared table-to-entity logic (joins, normalization, XML builder, `ri:userkey`, attachment paths).
  3. `ITableReader` – streams rows per table name; `CsvTableReader` now, `DbTableReader` (PDO, read-only, cursor streaming) later.
  - Units for a DB source are spaces chosen via config (DSN, space keys), not files; `--workers` slices by space; `export_properties` gets a source-neutral value (no schema change).
  - Attachment files are not in the DB: needs a configured Confluence home path; layout unverified.
  - DB access is realistically Server/DC; schema/user tables differ from the Cloud CSV, so mapping is per dialect.
  - Credentials: read-only user, never logged or stored in the DB.
  - Option B (neutral entity record) becomes more attractive; the shared layer keeps that migration mechanical.
- [ ] Converter user lookup by account id is **not** needed with the above (pending Q2).

## Open questions / decisions

- [ ] Q1: Is the residual difference acceptable? CSV has no deleted pages/custom content (it does keep deleted attachments). See DECISIONS.md for findings and proposal.
- [ ] Q2: Approve additive `ri:userkey` rewrite in analyze (proposal A; `users` table still differs, see DECISIONS.md).
- [ ] Q3: Draft rows (CSV 28 vs XML 17 in sample): confirm rule historical = `prevver` set + `content_status = current`.
- [ ] Q4: May `ext-zlib` be added to `composer.json`? Space exports (focus) are plain text; site backup CSV has real gzip and would be a separate adapter later. Proposal: Option 1 (no zlib) for now.
- [ ] Q5: Provide anonymized CSV snippets for BLOGPOST, page templates, labels in my/team namespaces.
- [ ] Q6: Log messages using `xmlReader->baseURI`: neutral description, empty, or keep?
- [ ] Q7: Whiteboard payloads / page restrictions (`content_permissions`) as later enhancement ticket?

- [ ] Q8: Is the DB source for Server/DC only (Cloud has no DB access)?
- [ ] Q9: Which DB engines must be supported (PostgreSQL, MySQL, MSSQL, Oracle)? Needs PDO drivers; composer/ext changes need approval.
- [ ] Q10: How are attachment files located for a DB source (Confluence home path config, layout)?
- [ ] Q11: Plan only the interfaces for the DB source now and implement it later?

## Known unavoidable differences (CSV export itself)

- Users: no email, username = account id, fewer users → `--usermap` effectively required for readable names.
- Deleted content absent.
- Not migrated (same as XML today): page restrictions, whiteboard payloads, likes, inline tasks table.

## Tasks

### 0. Decisions
- [ ] Answer Q1–Q4 (blocking), Q5–Q7 (non-blocking)

### 1. First slice (no further decisions needed)
- [ ] `ITableReader` interface (rows per table name, streaming generator)
- [ ] `CsvTableReader` implements `ITableReader` (gzip sniffing, header-keyed rows, CRLF, empty cells, BOM, bad rows)
- [ ] `PropertiesFileReader` (`exportDescriptor.properties[.gz]`)
- [ ] `EntityXmlBuilder` (CDATA `]]>` splitting, invalid-char policy with logging)
- [ ] Synthetic fixtures and unit tests for the above

### 2. Source abstraction
- [ ] `IExportSource`, `RelationalExportSource`, `XmlExportSource` (move current loop, no behavior change), `ExportSourceFactory`
- [ ] Wire `ConfluenceAnalyzer` and `Analyze::makeFileList()` (marker: `entities.xml` wins over `content.csv.gz`; mind `file-extension-whitelist`)
- [ ] Existing unit and `FullMigration*Test` suites still green

### 3. CsvExportSource
- [ ] Spaces, SpaceDescription, Pages (+folder/whiteboard), Attachments, Comments
- [ ] Labels, Labellings, BodyContents, ContentProperties, Users, PageTemplates
- [ ] Join maps (memory: stream bodies; scratch SQLite only if needed, no `ALTER TABLE`)
- [ ] Value normalization
- [ ] Attachment own-id layout flag + tests (3 versions fixture)
- [ ] `ri:userkey` addition + tests
- [ ] Store `content_status` verbatim; log current pages whose parent id is missing; info line when no deleted content
- [ ] Map CSV content types `DATABASE` and `EMBED` to `Page` (new, seen in showcase `Exp1`); log unknown types
- [ ] Test: current child of a deleted parent (wiki titles with/without parent row)
- [ ] Find out how archived pages are represented in XML and CSV (unverified)
- [ ] Completeness check vs `space_export_counts.csv.gz`, skip/unknown-type logging

### 3b. DB source (later)
- [ ] `DbTableReader` (PDO, read-only), config for DSN/space keys/home path
- [ ] Per-dialect table/column mapping (Server/DC)
- [ ] Attachment location from home path

### 4. Tests & docs
- [ ] Hand-written matching XML/CSV fixture pair for parity test
- [ ] Update `doc/ANALYZER_RULES.md`, `doc/how_to_export_confluence_spaces.md`, `doc/usage.md`, `doc/index.md`, `README.md`
- [ ] Decide on `PrintUsers` CSV counterpart
- [ ] `composer run test` and `composer run unittest` pass

## Log

| Date       | Note                                                                    |
|------------|-------------------------------------------------------------------------|
| 2026-11-25 | Tracking document created.                                              |
| 2026-11-30 | Research added. Decided: Option A, analyze-only scope, keep step names. |
| 2026-12-02 | New requirement: pluggable sources incl. direct DB access; layering added. |
| 2026-12-03 | Compared showcase `Exp1` XML vs CSV: CSV lacks deleted pages/custom content, has extra drafts, new types DATABASE/EMBED. Q1/Q3 updated. |
