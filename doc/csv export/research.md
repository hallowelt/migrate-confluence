Report: Supporting the Confluence CSV export in analyze
Status: research + plan only. Nothing is implemented. Basis: _data/personal_xml (entities.xml export) vs. _data/personal_csv (CSV export) of the same Confluence Cloud space, plus a read of src/Command/Analyze.php, src/Analyzer/**, and the downstream consumers of the analyzer's data. (You confirmed both folders are non-customer data and may be read.)

1. TL;DR
   The CSV export is a raw dump of the Confluence DB tables, one *.csv.gz per table. The XML export is the Hibernate view of the same rows. For the 12 entity classes the Analyzer handles, every scalar property in the XML has a 1:1 CSV column. Equality was verified across all 78 pages, 13 attachments, 11 comments, 4 custom content, 1 space description.
   The XML also contains derived, inverse structures that do not exist as columns and must be rebuilt by joins: bodyContents, contentProperties, historicalVersions, labellings, childrens, attachments, comments, outgoingLinks, isFolder, isWhiteboard, originalVersionId, the class= attribute of reference properties.
   Four places where the CSV data is different and needs a decision or special handling (details in section 5):
   attachment files are stored by own attachment id, not by original id (path logic differs),
   user mentions in page bodies use ri:account-id, not ri:userkey (converter shows broken links),
   user data is thinner (no e-mail, username = account id, fewer users),
   deleted content is absent.
   Files named *.csv.gz are NOT gzipped (0 of 56 files have the gzip magic bytes 1f 8b). PHP's gzopen() / compress.zlib:// reads both plain and gzipped files transparently (verified), so one code path covers both.
   Recommended design: "Option A" in section 6, a source abstraction behind ConfluenceAnalyzer where a CsvExportSource re-creates per-entity XML fragments that the existing, unmodified processors read through XMLReader. It is the smallest change, it produces the same properties/collection JSON as today, and the existing processor tests act as the contract.
2. How analyze works today (relevant facts)
   Analyze::makeFileList() (inherited recursive dir scan, then filtered to getFilename() === 'entities.xml') yields one SplFileInfo per export unit (= directory). --workers N slices that list per worker.
   Analyze::processFile() -> ConfluenceAnalyzer::analyze( SplFileInfo ), which returns early unless the filename is entities.xml; then it
   parses exportDescriptor.properties (plain file(), key=value, first # line = date) -> addExportProperties(),
   builds 12 processors keyed by the XML class attribute (Space, SpaceDescription, Page, BlogPost, Attachment, Comment, Label, Labelling, ContentProperty, ConfluenceUserImpl, PageTemplate, BodyContent),
   streams entities.xml with XMLReader; for every <object class="X"> calls processor->execute( XMLReader ).
   Every processor extends ProcessorBase (reads <property>/<collection>/<id> from the XMLReader) and hands the decoded $properties and $collection arrays plus a few derived scalars to an IAnalyzeDataWriter (AnalyzerDirectDataWriter or AnalyzerPipeDataWriter for --workers). The writer stores the arrays as JSON in workspace.sqlite. Later stages read some of those keys (see section 4.3).
   XML classes in entities.xml that no processor handles are silently ignored today: Notification, SpacePermission, OutgoingLink, User2ContentRelationEntity, BucketPropertySetItem, ... Not reading their CSV equivalents is therefore not a regression.
   ProcessorBase::processPropertyNodes() returns early for empty elements (<property name="x"/>), i.e. an empty value is simply absent from $properties. This matches how a CSV empty cell must be treated.
   Attachments::makeAttachmentReference() builds <sourceDir>/attachments/<containerId>/<referenceAttachmentId>/<version>, where referenceAttachmentId = originalVersion id if set, else own id (XML layout).
   Only Attachments uses the source directory; the processors otherwise use xmlReader->baseURI just for log messages.
   Existing tests drive processors directly with an XMLReader over small fixtures (tests/phpunit/Analyzer/Processor/*/*.xml via ProcessorTestHelper) and ConfluenceAnalyzer with a temp dir (ExportDescriptorTest).
3. The two exports side by side
   3.1 Folder layout
   XML export	CSV export
   marker	entities.xml	content.csv.gz, spaces.csv.gz, ... (56 files)
   descriptor	exportDescriptor.properties	exportDescriptor.properties.gz (plain text); additionally has exportFormat=csv, organizationId, totalExportedId
   attachments	attachments/<containerId>/<attachmentId>/<version>	same pattern, but see 5.1
   other	AO_BAF3AA_AOINLINE_TASK.csv (plain CSV, inline tasks, not read by the tool)	same table as .csv.gz, plus whiteboards/data/whiteboardExport_1.csv (base64 gzip payload per whiteboard)
   Note: the XML export folder already contains one *.csv. The marker for the CSV flavor must therefore not be "any csv file". Use content.csv.gz (and/or exportFormat=csv in the descriptor).

3.2 File format of the CSV files
Header row with lower-/mixed-case column names; fields comma separated, double-quote quoting, "" as escape.
Row terminator is CRLF. Multi-line cell values (page bodies) are quoted and contain CRLF line breaks (the XML export has LF only; no CR anywhere in entities.xml). Use fgetcsv( $h, null, ',', '"', '' ) (empty escape char, as CSVParser already does); verified: 94/94 bodycontent rows parse with 4 fields each.
No BOM seen. Encoding UTF-8.
NULL and empty string are indistinguishable (both ,,). Treat empty as absent.
Timestamps lose trailing zeros: XML 2026-08-11 07:03:34.240, CSV 2026-08-11 07:03:34.24, and 1970-01-01 00:00:00.000 vs ...00.0. buildTimestamp() uses strtotime() and drops millis, so behavior is identical; for byte-faithful stored JSON pad the fraction to 3 digits.
Content type values seen in content.contenttype: PAGE, COMMENT, ATTACHMENT, CUSTOM, WHITEBOARD, FOLDER, SPACEDESCRIPTION. BLOGPOST is expected but not present in the sample (unverified). More types (databases, embeds, ...) may exist in other exports; unknown types must be logged, not dropped silently.
3.3 Table -> XML class mapping (all verified on the sample unless marked)
IDs are identical in both exports.

content.csv.gz (one row per content object; XML property name -> CSV column)

XML	CSV	note
<id name="id">	contentid	 
hibernateVersion	hibernateversion	 
title, lowerTitle	title, lowertitle	 
version	version	 
creator, lastModifier	creator, lastmodifier	user key (ref to ConfluenceUserImpl)
creationDate, lastModificationDate	creationdate, lastmoddate	pad fraction to 3 digits
versionComment	versioncomment	 
contentStatus	content_status	current, draft in CSV; XML also has deleted
navigationType	navigationtype	 
space	spaceid	empty for historical versions in both formats
position	child_position	 
parent (Page/Attachment)	parentid	 
parent (Comment)	parentcommentid	parentid is empty for comments
originalVersion and originalVersionId	prevver	the current row id for old versions and drafts
editorVersion	messageid	CSV column is misnamed, holds v2
containerContent	pageid	for Comment, Attachment, Custom
pluginModuleKey, pluginVersion	pluginkey, pluginver	Custom content
isFolder=true	contenttype = FOLDER	XML exports a folder as Page
isWhiteboard=true	contenttype = WHITEBOARD	XML exports it as Page; CSV also lists them in whiteboardContentIds
class	contenttype: PAGE/FOLDER/WHITEBOARD -> Page; COMMENT -> Comment; ATTACHMENT -> Attachment; CUSTOM -> CustomContentEntityObject; SPACEDESCRIPTION -> SpaceDescription; BLOGPOST -> BlogPost (unverified)	 
agentCreatorAaid, agentLastModifierAaid, entitySubType	none	always empty in XML sample; not needed
CSV-only columns without XML counterpart: parentccid, draftpageid, draftspacekey, drafttype (=live on two drafts), draftpageversion, username. Not used by the tool.

bodycontent.csv.gz -> BodyContent: bodycontentid->id, body->body, contentid->content, bodytypeid->bodyType. The class attribute on <property name="content" class="..."> (stored by BodyContents as $class) must be looked up from the content type of contentid.

contentproperties.csv.gz -> ContentProperty: propertyid, propertyname->name, stringval->stringValue, longval->longValue, dateval->dateValue. The owner (contentid) exists only here; in XML it is expressed through the owner's contentProperties collection.

label.csv.gz -> Label (name, namespace, creationdate, lastmoddate; also owner). 6/6 identical. content_label.csv.gz -> Labelling (labelid->label, contentid->content, owner->owningUser, dates, labelableid, labelabletype; pagetemplateid for template labels). 6/6 identical.

spaces.csv.gz -> Space (spacename->name, spacekey->key, lowerspacekey->lowerKey, spacedescid->description, homepage->homePage, creator, creationdate, lastmodifier, lastmoddate, spacetype, spacestatus).

pagetemplates.csv.gz -> PageTemplate: empty in the sample, mapping unverified. Columns: templateid, templatename->name, templatedesc, content, spaceid->space, version, lastmoddate->lastModificationDate, bodytypeid, pluginkey, ... Verify against a real export that contains templates before relying on it (keys the processor reads: name, space, content, lastModificationDate, version, contentStatus; see tests/phpunit/Analyzer/Processor/PageTemplates/page_template.xml).

user_mapping.csv.gz -> ConfluenceUserImpl: user_key->id/key, username->name, lower_username->lowerName, aaid->atlassianAccountId. No email. See 5.3.

3.4 Derived XML structures to rebuild from joins
XML structure on object	Rebuild from
bodyContents (Page, Comment, SpaceDescription, Custom)	bodycontent.contentid = owner id
contentProperties	contentproperties.contentid = owner id (verified: 0 diffs for pages)
historicalVersions	content.prevver = owner id with content_status = 'current' (drafts excluded, see below)
labellings	content_label.contentid = owner id
childrens	content.parentid = owner id (not read downstream)
attachments, comments, children(comments), outgoingLinks, customContent	content.pageid, parentcommentid, links.contentid, ... (not read downstream)
Downstream readers (grep over Extractor/Converter/Composer/Utility/Database) only use these keys: collections bodyContents, historicalVersions, labellings, contentProperties; properties isFolder, position, parent (Comment), content (Labelling), originalVersion, title, lowerTitle, version, creator and date keys, space, homePage, description, contentStatus. childrens, children, outgoingLinks, attachments, comments, customContent, adfContentBodies are not consumed. To keep the stored JSON equal to today's, still build the ones that are cheap (all except adfContentBodies, whose CSV origin is unknown), or document the decision to omit.

historicalVersions detail: in XML only 13 pages carry that collection; in the CSV the same relation is prevver with content_status = current (28 rows) while prevver with content_status = draft (26 rows) are drafts of the current page. In the XML, drafts have an originalVersion pointing to the current page too but are not listed in historicalVersions. The implementer must verify the exact rule (suggested: historical = prevver set and content_status = 'current'), for pages and attachments (attachments: 993034242 has historical 992739331, 993427458, 993820673).

3.5 Entity count reconciliation (the two exports are not identical)
XML	CSV	explanation
Page objects	78	83 PAGE + 1 FOLDER + 3 WHITEBOARD = 87	XML-only: the folder, 3 whiteboards (all exported as Page) and 2 deleted pages. CSV-only: 11 draft rows (e.g. 964624387, 970686467). 72 ids are Page in both. XML has 17 drafts, CSV 28; cause unexplained, see Q3
Attachment / Comment / Custom / Label / Labelling / SpaceDescription / Space / SpacePermission	13/11/4/6/6/1/1/223	13/11/4/6/6/1/1/223	identical
BodyContent	83	94	the 11 extra belong to the CSV-only draft rows
ContentProperty	443	474	CSV-only = properties of the extra draft rows; XML-only = 12 properties of the 2 deleted pages
attachment files	12	13	see 5.1
space_export_counts.csv.gz lists per-type counts (Page 55, Page draft 28, Attachment 13, Comment 11, Label 6, Task 3, ...). They match the content.csv data (Page 55 = 27 current + 28 historical; Page draft 28). This is a built-in checksum the analyzer can use to assert completeness (criterion C4).

CSV-only information not available in XML: content_permissions (page restrictions, 33 rows), content_restriction_states, likes, content_relation, usercontent_relation, whiteboard payloads, inline-task table, space_alias, space_owner, bandana, os_propertyentry, classification mapping. None is read today; page restrictions would be an interesting later enhancement. Out of scope for parity.

4. Where the CSV differs in a way that matters
   (Verified by diffing all 83 XML BodyContents against the CSV: 74 are byte-identical, 9 differ for the reasons below.)

4.1 Page-body text differences (CSV body vs. XML body)
difference	CSV	effect / handling
line breaks	\r\n in all multi-line bodies	normalize \r\n -> \n in the reader. postprocessWikiText() removes every \r anyway; matching the XML behavior avoids &#xD; noise. (Original CRLF cannot be distinguished from writer CRLF; document.)
named HTML entities	&auml; &ouml; &uuml; &szlig; &lsquo; &rsquo; instead of the literal char	harmless: preprocessHTMLSource() already replaces HTML entities with literals before loadXML. Keep body untouched.
]]> inside CDATA of code/plain-text macros	proper ...]]></ac:plain-text-body>	XML export has the corrupted ]] > (that is what CDATAClosingFixer repairs). CSV is the better source; check that the fixer is a no-op on correct input (add test).
user mentions	<ri:user ri:account-id="712020:..." ri:local-id="..." ri:user-type="DEFAULT"/>	XML: <ri:user ri:userkey="..."/>. UserLink, ProfileMacro, ProfilePictureMacro, TasksReportMacro read only ri:userkey -> every mention becomes a broken link (NULL, category "broken user_link"). Must be fixed (5.2).
4.2 Things the Analyzer relies on that are NOT in the CSV as columns
class= attributes of reference properties (BodyContents reads class of content; Comments reads class of containerContent; ContentProperty reads class of content), isFolder/isWhiteboard, all inverse collections. All derivable.

4.3 Downstream data users to keep in mind
ExtractPagesMetaData (collections labellings, Labelling content), CommentsHelper (Comment parent, collection contentProperties, ContentProperty properties), UpdateBodyContentIdsFallback (rebuilds body_content_ids from the body_contents table if the collection was empty, a useful safety net), WorkspaceDB::getPagesForSidebar (position), ConfluenceConverterBase (isFolder).

5. Open differences that need a decision / special handling
   5.1 Attachment file layout (will break attachment export if copied from the XML logic)
   XML: all versions of a file live under the original attachment id: attachments/993558529/993034242/{1,2,3,4}; the processor sets referenceAttachmentId = originalVersion.
   CSV: every version (= its own content row, version column) lives under its own id: attachments/993558529/{992739331/3, 993034242/4, 993427458/2, 993820673/1}.
   Rule for CSV: reference = <container>/<own id>/<own version>; never remap to originalVersion. Attachments::makeAttachmentReference() therefore needs a "layout" input (own-id vs original-id), or the CSV source must supply a pre-resolved path. __LATEST__ fallback and the alt-dir scan stay valid.
   Cross-check: the same file dummy_landscape_large.jpg (1007943681 v2) is identical byte-for-byte in both exports (cmp).
   5.2 ri:account-id instead of ri:userkey in bodies
   Options (decide with the owner):

(a) Converter resolves account ids (recommended, content untouched): extend UserLink, ProfileMacro, ProfilePictureMacro, TasksReportMacro and DBConversionDataLookup with a lookup aaid -> username (users table already stores atlassianAccountId in its properties JSON). Fallback to the account id when unknown, like getUsernameFromUserKey() ?? $userKey does now.
(b) Rewrite ri:account-id -> ri:userkey at analyze time in the body. Simple but modifies source content and needs the complete aaid->key mapping, which the CSV does not provide (user_mapping has 5 of the 7 users; the mentioned 712020:ff718bc8-... is missing).
Option (a) is also needed because modern Cloud keys equal the account id anyway.

5.3 User data is thinner in the CSV export
XML ConfluenceUserImpl	CSV user_mapping
users	7	5 (missing 8a7f80897594b8cc0175ac15be9f0f6f, 712020:ff718bc8-...)
name/lowerName	e.g. manuel.strehl@hallowelt.com	the account id 712020:e317db36-...
email	not in sample either	none
Effect: Users::makeMWUserName( lowerName ) would yield names like 712020:e317.... This is a limit of the export itself, not fixable in code. Mitigation: --usermap already exists; document that CSV exports effectively require a usermap for readable names, and make sure users referenced in content but absent in user_mapping (as creator, ri:account-id) are handled gracefully (log, keep id). PrintUsers (searches entities.xml) should get a CSV counterpart or at least the doc should say how. Per project rules: never silently map several users into one.

5.4 deleted content is missing in the CSV
The XML has 2 pages with contentStatus=deleted (last modified 2026-10-01; this is not a timing issue). No code under src refers to 'deleted'. The downstream queries use content_status = 'current', so they are likely already ignored; confirm with the owner that dropping them is acceptable (rule: no silent loss). Recommend: log one info line "CSV export contains no deleted content".

5.5 Smaller points
Whiteboards: XML has them as empty Page objects (isWhiteboard=true) without payload. CSV has the payload under whiteboards/data/*.csv. Parity = ignore payload; a later enhancement.
export_properties.entities_xml_path column name is XML specific. Do not alter the schema (project rule); store <dir>/content.csv.gz for CSV units.
Descriptor: file() cannot read .gz; use the same sniffing opener for exportDescriptor.properties.gz. Also accept a plain exportDescriptor.properties next to CSV files.
The file-extension-whitelist config key feeds makeFileList(); a whitelist of [ 'xml' ] would hide the CSV marker. Mention in docs or bypass for markers.
Mixed folders: a folder with entities.xml takes precedence (requirement). Log which format was chosen.
Source = cloud only. Server/DC CSV exports (if they exist) are untested; table names above are Cloud-sample facts.
6. Implementation options considered
   Option A (recommended): "CSV reader synthesizes the XML objects"
   A new source layer behind ConfluenceAnalyzer; CSV rows are joined and serialized per entity into the same XML shape that Confluence writes; each fragment is fed into the existing processors through XMLReader::XML( $fragment ).

src/Analyzer/Source/
IExportSource.php         // getDescriptorProperties(): array, getBasePath(): string, getMarkerPath(): string,
// iterateObjects(): iterable<array{class:string,reader:XMLReader}>
ExportSourceFactory.php   // from the marker file: entities.xml -> XmlExportSource, content.csv.gz -> CsvExportSource
XmlExportSource.php       // the current XMLReader loop, moved
CsvExportSource.php       // orchestrates passes + joins
Csv/CsvTableReader.php    // open (gzip sniff), header-keyed rows via generator, CRLF/empty-cell handling
Csv/EntityXmlBuilder.php  // (class, id, props, refs, collections) -> XML string; CDATA-safe
src/Utility/ (or Analyzer/Source) PropertiesFileReader   // .properties(.gz)
Changes elsewhere: Analyze::makeFileList() filter (marker detection incl. precedence XML over CSV, worker slicing is unchanged since the unit is still one file per directory); ConfluenceAnalyzer::analyze()/processFile() delegate to the source; Attachments gets a layout flag (5.1); converter user lookup (5.2). Processors stay unchanged.

Pros: no duplicate business logic (history filter, empty-title checks, warnings, duplicate-ID logging); the stored JSON has identical shape; the ~12 existing processor tests plus fixtures remain valid and become the contract for EntityXmlBuilder; transparent to Analyze/workers/pipe writer; lowest regression risk for the XML path. Cons: serialization round trip (CPU cost per entity, small); XML-specific pitfalls move into the builder:

XMLWriter::writeCdata() does not split ]]> (verified: yields x]]>y]]>) and passes control chars like \x01 through (invalid XML). The builder needs ]]> splitting (]]]]><![CDATA[>) and an invalid-char policy (strip + log with ids, never silent).
Per-fragment XMLReader::XML() objects: positioned on the object element after one read() (processors do read() first).
Option B: neutral record DTO, processors refactored
Introduce EntityRecord { class, id, properties[], collections[], refClasses[] }. Both XmlEntityReader (reusing ProcessorBase parsing) and CsvEntityReader yield records; the 12 processors take a record instead of XMLReader. Pros: cleanest long-term, no XML round trip, easy unit tests. Cons: touches all processors and all their tests, changes IAnalyzerProcessor::execute(), higher regression risk for the working XML flavor, larger review. Could be a second step after A: A's CsvExportSource already has the data as arrays before serializing, so a later migration to B is a mechanical change.

Option C: separate CSV processors writing to IAnalyzeDataWriter
Pros: isolation, no XML quirks. Cons: duplicates all business rules (12 processors) with drift risk; two things to fix for every bug. Not recommended.

Option D: convert CSV -> entities.xml file in a pre-step, then run unchanged
Pros: trivial to wire (also usable as stand-alone converter command). Cons: needs disk space for a multi-GB intermediate, a second user-facing step (violates "transparent"), temp-file cleanup. Option A with in-memory fragments gives the same effect without the file. Keep as fallback if XMLReader-per-fragment proves too slow (the builder can be reused).

Option E: load CSVs into scratch SQLite and join in SQL
Not an alternative to A/B, but a sub-choice for how joins are done (see 7.2).

7. Design details for the recommended option
   7.1 Detection and discovery
   makeFileList() keeps one entry per export unit: a file named entities.xml, or (if the same directory has no entities.xml) content.csv.gz. Note AO_* tables etc. must not count as units.
   ConfluenceAnalyzer::analyze() stops hard-coding entities.xml; it asks ExportSourceFactory.
   Log "Using XML export" / "Using CSV export" per unit.
   CSV opener: read the first 2 bytes; if 1f 8b open with compress.zlib:///gzopen, else open plainly. Do not rely on the extension. gzopen would also read plain files, but an explicit sniff avoids a hard dependency on ext-zlib for the plain case. If gzipped files appear and ext-zlib is missing, fail with a clear error. ext-zlib is not in composer.json; adding it would be a manifest change: ask the owner first (project rule).
   7.2 Memory and joins
   Streams: content.csv (rows are small), bodycontent.csv (large cells; must be streamed, never held in memory). Pass 1 (cheap, int-only maps): id -> contenttype, owner -> [bodycontent ids], owner -> [contentproperty ids], original -> [historical ids], owner -> [labelling ids], parent -> [child ids]. Pass 2: emit objects in the order that mirrors the XML export as closely as needed; order matters only for the duplicate-id logging and for UpdateBodyContentIdsFallback; keep Spaces/Users first so WikisConfig etc. are present, but no processor requires prior objects (verify when implementing). Risk: on very large spaces the int maps cost memory (~tens of bytes per entry in PHP arrays; a few million rows -> hundreds of MB). Mitigation if needed: a scratch SQLite (:memory: or file under --dest) for the join maps. Never ALTER TABLE; only create-if-not-exists in the scratch DB, separate from workspace.sqlite.

7.3 Value normalization (in CsvExportSource, not in the processors)
empty cell -> property omitted; \r\n -> \n in every text cell; fractional seconds padded to 3 digits; FOLDER/WHITEBOARD -> Page + isFolder/isWhiteboard; class= of references from the id->type map; Comment parent from parentcommentid; reference properties emitted as <property name="space" class="Space"><id name="id">..</id></property>; user refs as <id name="key"><![CDATA[..]]></id>; contentStatus/name etc. in CDATA like the XML.

7.4 Processor seam changes (minimal)
Attachments: constructor/flag useOwnIdReference (CSV), see 5.1.
Log messages using $this->xmlReader->baseURI produce an empty path for fragments; replace by a small helper that the source can configure, or leave and accept the cosmetic loss (decide).
Converter user lookup (5.2).
7.5 Completeness checks (no silent loss)
After a CSV unit is processed, compare counts to space_export_counts.csv.gz (types Page, Page draft, BlogPost, BlogPost draft, Attachment, Comment, Label, PageTemplate, ...) and log differences as warning/serious-error. Log every row that was skipped (unknown content type, invalid XML character removed, empty title, dangling reference). Unknown contenttype -> log with type and id.

7.6 Docs to update
doc/ANALYZER_RULES.md (new layer; rule "register in ConfluenceAnalyzer::processXML()" becomes "register in the source layer"), doc/how_to_export_confluence_spaces.md (how to detect/export CSV, ".csv.gz may be plain text"), doc/usage.md, doc/index.md, README mention; user-map caveats (5.3). PrintUsers doc if extended.

8. Evaluation criteria for an implementation
   Rate each 0-3 (0 = fails, 3 = fully met). All "must" items must be at least 2.

#	Criterion	Must	How to check
C1	Semantic parity. Running analyze on personal_xml and personal_csv produces equal DB content for all tables the analyzer fills, except the documented differences (5.1-5.4 and CSV-only/XML-only rows).	yes	scripted parity diff of the two workspace.sqlite (ids, titles, status, parent, version, original version, body_content_ids, labels, content properties, attachment refs)
C2	No silent loss / no silent merge. Every skipped row, invalid character, unknown content type, dangling reference or unmappable user is logged via addLogEntry.	yes	tests with bad input; log assertions
C3	Completeness check against space_export_counts.csv.gz is implemented and warns on mismatch.	yes	test with a tampered fixture
C4	Transparent to Analyze. Same options, same --workers (+ pipe writer), multi-space folders mixing both flavors work; entities.xml wins when both exist. No CSV logic in Command/Analyze.php beyond marker discovery.	yes	tests with temp dirs; a run with --workers 2
C5	XML path regression-free. Existing unit and FullMigration*Test suites unchanged and green; processor code unchanged or only additive.	yes	composer run unittest
C6	Single downstream path. Extract/Convert/Compose need no knowledge of the source flavor, except the documented user-mention lookup (5.2).	yes	code review
C7	Robust CSV reading. Plain and real-gzip files, CRLF inside cells, "" escapes, multi-line cells, empty files (header only), missing optional tables (pagetemplates, AO_*), BOM tolerance, unterminated or wrong-width rows.	yes	tests per case
C8	Valid output text. Valid UTF-8 and valid XML only; ]]> split correctly; control characters handled and logged; no substr() on multibyte data.	yes	tests with ]]>, \x01, ü, CJK, emoji
C9	Memory/time. Bodies streamed; peak memory documented for a large synthetic export; no full-file reads of bodycontent.	should	measure with generated 100k-row fixture
C10	Attachment correctness. All versions resolve to existing files (own-id layout); __LATEST__ and alt-dir fallback still work.	yes	fixture with 3 versions
C11	User handling. ri:account-id mentions resolve; unknown users keep the id; missing e-mail does not crash; --usermap works.	yes	converter tests (input markup -> wikitext)
C12	Project conventions. composer run test passes (parallel-lint, minus-x, phpcs per .phpcs.xml); doc comments per AGENTS/rules; no schema migrations; no composer dependency change without approval; temp files under .tmp/; ANALYZER_RULES.md updated.	yes	tooling
C13	Testability/fixtures. New code covered by tests with synthetic fixtures committed under tests/phpunit/data/ (the _data folder is not versioned). New converter behavior has input markup + expected wikitext.	yes	review
C14	Small seam / diff size. Fewest touched files; processors and WorkspaceDB untouched where possible; one clear place per concern.	should	diff stats
C15	Extensibility. Adding another CSV table (e.g. content_permissions) needs only a mapping entry, not new plumbing; path to Option B stays open.	should	design review
C16	Diagnosability. Logs show chosen flavor, unit path, row counts per table, and reasons for skips; export_properties row is written for CSV units.	should	run output
Scoring sketch of the options:

 	C1	C2	C4	C5	C9	C14	C15	verdict
A	3	3	3	3	2	3	2	recommended
B	3	3	3	2	3	1	3	good second step
C	2	2	3	3	3	1	1	drift risk
D	3	3	1	3	1	3	1	fallback only
9. Suggested work breakdown
   CsvTableReader + PropertiesFileReader (gzip sniff, header-keyed rows) + tests (C7).
   EntityXmlBuilder (CDATA split, invalid chars) + tests (C8).
   IExportSource, XmlExportSource (move current loop; no behavior change), ExportSourceFactory; wire ConfluenceAnalyzer and Analyze::makeFileList(); run existing tests (C4, C5).
   CsvExportSource: Spaces, SpaceDescription, Pages (+folder/whiteboard), Attachments, Comments, Labels, Labellings, BodyContents, ContentProperties, Users, PageTemplates; join maps; value normalization (7.3).
   Attachments own-id layout flag (5.1) + tests (C10).
   Completeness check (7.5) and logging.
   Converter user lookup by account id (5.2) + converter tests with markup (C11).
   Synthetic CSV fixture set derived from the structure of personal_csv (anonymized; no copying of real content) and a parity test XML vs CSV (C1) using small matching fixtures (hand-written pair).
   Docs (7.6); PrintUsers decision.
   composer run test, composer run unittest.
10. Open questions for the owner
    Q1. Is dropping deleted content for CSV exports acceptable (5.4)?
    Q2. Resolve user mentions in the converter (5.2a, recommended) or rewrite in the analyzer (5.2b)?
    Q3. Draft rows: CSV has 28 draft page rows and XML 17 in this sample. Please confirm the exports were meant to be equal at the time and whether drafts matter (the pipeline's behavior toward drafts is the same for both flavors, so this is about the sample, not the code). Also confirm that historical = prevver + content_status = current.
    Q4. May ext-zlib be added to composer.json (require) for real gzip handling? (Needs approval; no change made.)
    Q5. Can a CSV export containing BLOGPOST, page templates, and a space with labels in the my/team namespaces be provided as anonymized snippets, to verify the unverified mappings (3.2, 3.3 pagetemplates, BlogPost)?
    Q6. Replace xmlReader->baseURI in log messages with a source-neutral description, accept empty value, or keep?
    Q7. Should whiteboard payloads and page restrictions (content_permissions) be part of a later enhancement ticket?
11. Method notes / reproducibility
    Compared via throwaway scripts (since removed) parsing entities.xml with an XML parser and the CSVs with a CSV parser, matching by content id and property. Scalar mapping in 3.3: 0 mismatches except trailing-zero timestamps and the parent of comments (parentcommentid). Property presence also matched (no CSV value without XML property and vice versa).
    Body comparison: 83 XML BodyContents vs CSV; 9 differences, all explained in 4.1.
    Facts verified in PHP 8.4: fgetcsv with empty escape parses all 94 bodycontent rows; gzopen reads the plain .csv.gz; XMLWriter::writeCdata does not split ]]> and does not reject control characters.
