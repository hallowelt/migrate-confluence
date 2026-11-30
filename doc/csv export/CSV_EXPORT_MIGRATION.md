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
- [ ] Converter user lookup by account id is **not** needed with the above (pending Q2).

## Open questions / decisions

- [ ] Q1: Is dropping deleted content acceptable (CSV has none)?
- [ ] Q2: Approve additive `ri:userkey` rewrite in analyze (instead of converter lookup)?
- [ ] Q3: Draft rows (CSV 28 vs XML 17 in sample): confirm rule historical = `prevver` set + `content_status = current`.
- [ ] Q4: May `ext-zlib` be added to `composer.json`? (Files in sample are plain text despite `.csv.gz`; without zlib: read plain, fail clearly on real gzip.)
- [ ] Q5: Provide anonymized CSV snippets for BLOGPOST, page templates, labels in my/team namespaces.
- [ ] Q6: Log messages using `xmlReader->baseURI`: neutral description, empty, or keep?
- [ ] Q7: Whiteboard payloads / page restrictions (`content_permissions`) as later enhancement ticket?

## Known unavoidable differences (CSV export itself)

- Users: no email, username = account id, fewer users → `--usermap` effectively required for readable names.
- Deleted content absent.
- Not migrated (same as XML today): page restrictions, whiteboard payloads, likes, inline tasks table.

## Tasks

### 0. Decisions
- [ ] Answer Q1–Q4 (blocking), Q5–Q7 (non-blocking)

### 1. First slice (no further decisions needed)
- [ ] `CsvTableReader` (gzip sniffing, header-keyed rows, CRLF, empty cells, BOM, bad rows)
- [ ] `PropertiesFileReader` (`exportDescriptor.properties[.gz]`)
- [ ] `EntityXmlBuilder` (CDATA `]]>` splitting, invalid-char policy with logging)
- [ ] Synthetic fixtures and unit tests for the above

### 2. Source abstraction
- [ ] `IExportSource`, `XmlExportSource` (move current loop, no behavior change), `ExportSourceFactory`
- [ ] Wire `ConfluenceAnalyzer` and `Analyze::makeFileList()` (marker: `entities.xml` wins over `content.csv.gz`; mind `file-extension-whitelist`)
- [ ] Existing unit and `FullMigration*Test` suites still green

### 3. CsvExportSource
- [ ] Spaces, SpaceDescription, Pages (+folder/whiteboard), Attachments, Comments
- [ ] Labels, Labellings, BodyContents, ContentProperties, Users, PageTemplates
- [ ] Join maps (memory: stream bodies; scratch SQLite only if needed, no `ALTER TABLE`)
- [ ] Value normalization
- [ ] Attachment own-id layout flag + tests (3 versions fixture)
- [ ] `ri:userkey` addition + tests
- [ ] Completeness check vs `space_export_counts.csv.gz`, skip/unknown-type logging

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
