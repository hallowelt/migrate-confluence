# Structure of the Result

The compose step turns converted workspace data into MediaWiki import XML files. By
default, `ConfluenceComposer` creates one output directory per target wiki below
`workspace/result`. Each wiki directory contains namespace directories and one
`_shared` directory. A single user export is written at `result/_config/users.xml`.

If no `--wikis` CSV is supplied to `analyze`, extraction assigns all spaces to the
single default target wiki named `w`. The output is therefore equivalent to a migration
with one configured target wiki.

The composer groups Confluence spaces by their target namespace. A namespace group can
contain one or more Confluence space IDs. Default pages and default files are filtered by
those space IDs, so only defaults that were actually registered during conversion are
written.

Example:

```text
workspace/result/
	manifest.json
	_config/
		users.xml
	full-migration-wiki/
		_config/
			file_extensions.json
			namespaces.json
		_shared/
			default-images/
			default-files.xml
			default-pages.xml
		CON/
			images/
			blog-talk.xml
			blogs.xml
			files.xml
			enhanced-sidebar.xml
			invalid-contents.xml
			log/
				invalid_attachments.log
				invalid_blog_posts.log
				invalid_page_templates.log
				invalid_pages.log
				skipped_pages.log
			page-talk.xml
			pages.xml
			templates.xml
		DEVOPS/
			images/
			blog-talk.xml
			blogs.xml
			files.xml
			enhanced-sidebar.xml
			invalid-contents.xml
			log/
				invalid_attachments.log
				invalid_blog_posts.log
				invalid_page_templates.log
				invalid_pages.log
				skipped_pages.log
			page-talk.xml
			pages.xml
			templates.xml
		categories.xml
		deployment.txt
		enhanced-sidebar.xml
		wikiimport.sh
```

The first-level directory is the wiki name from the wikis CSV file.
Inside it, each namespace used by that wiki gets its own namespace directory.

Composer output names are defined in [OutputPaths.php](../src/Composer/OutputPaths.php).
Some are also part of the fixed contract of
[wikiimport.sh](../src/Composer/_shell/wikiimport.sh) and external
importers; changing a constant alone does not update those consumers.

## BlueSpice content-install package

Set `config.use-content-install-package: true` to write importable content in a
BlueSpice content-import layout. This is an alternative to the default
per-wiki/per-namespace layout above; it does not change the default.

The package is written to `workspace/result/wikis/<wiki-name>/`. Each target wiki
has its own import directory, including a single target wiki named `w`.

Each wiki import directory contains XML files directly, not namespace subdirectories.
Namespace-specific filenames keep parallel workers' output distinct. For example:

```text
workspace/result/
	manifest.json
	_config/
		users.xml
	wikis/
		w/
			_config/
				file_extensions.json
			pages-NS_MAIN.xml
			files-NS_MAIN.xml
			images-NS_MAIN/<uploaded-file>
			pages-default.xml
			files-default.xml
			default-images/<default-file>
			_log/NS_MAIN/skipped_pages.log
			_invalid/NS_MAIN/invalid_pages.log
			_invalid/NS_MAIN/invalid-contents-NS_MAIN.xml
		marketing/
			_config/
				file_extensions.json
				namespaces.json
			pages-Marketing.xml
			templates-Marketing.xml
			files-Marketing.xml
			images-Marketing/<uploaded-file>
			pages-default.xml
			files-default.xml
			default-images/<default-file>
			_log/Marketing/skipped_pages.log
			_invalid/Marketing/invalid_attachments.log
			_invalid/Marketing/invalid-contents-Marketing.xml
```

Default content is emitted once per wiki. File XML references binaries using paths
relative to the XML file. XML files use no numeric suffix unless the configured
`composer-page-per-xml-limit` actually splits that processor's output, in which
case the split files receive ordered numeric suffixes.

Namespace configuration (`_config/namespaces.json`) is stored under
`workspace/result/wikis/<wiki-name>/`; deployment information (`deployment.txt`)
is stored directly in that wiki directory. One `_config/file_extensions.json`
is written per target wiki. It contains the `file_extensions` array also listed in
the manifest and is JSON metadata, not an XML import file. Per-namespace
skipped-page logs are stored below `_log/<namespace>/`, and invalid content reports and
`invalid-contents-<namespace>.xml` are stored below `_invalid/<namespace>/`.

The content importer (`import-contents`) imports each top-level `files*.xml` as files and
every other top-level `*.xml` as pages. It does not recurse, so `_config/`, `_log/` and
`_invalid/` are never imported.

`manifest.json` provides the single `package_import_script` entry, pointing to
`workspace/result/import-content-install-package.sh`. The regular `wikiimport.sh`
helper is not generated in this mode. How to run the script, and when it needs a wiki
farm, is described in [Importing the result](./how_to_import_the_result.md#import-a-content-install-package).

## Categories

In the default layout, `<wiki-name>/categories.xml` contains one `Category:` page for
every category that the pages, blog posts and attachments of the wiki's spaces use.
Package mode writes this as `categories-wiki.xml` in the wiki import directory. Labels
that sanitize to the same category name result in one page. The page text can be
changed with the `compose-category-content` hook.

## Wiki-scoped Defaults

In the default layout, default content is written once per wiki into the wiki-local
`_shared` directory:

```text
workspace/result/<wiki-name>/_shared/default-pages.xml
workspace/result/<wiki-name>/_shared/default-files.xml
workspace/result/<wiki-name>/_shared/default-images/
```

The `_shared` directory contains defaults registered by all spaces assigned to that wiki,
across all namespaces of that wiki. Default file binaries are stored in `default-images`,
next to `default-files.xml`.

For example, if wiki `full-migration-wiki` contains namespace `CON` with space `10` and
namespace `DEVOPS` with spaces `20` and `30`, then
`full-migration-wiki/_shared/default-pages.xml` contains the union of registered default
pages for spaces `10`, `20`, and `30`.

Defaults are not copied from a global shared directory. They are generated for the target
wiki from the relevant space IDs.

## Namespace Content Inside a Wiki

In the default layout, each namespace directory below the wiki contains only
namespace-local migration output. `invalid-contents.xml` holds pages that are too large
(see [Behavior](./behavior.md#overly-large-pages)) and `log/` holds the logs of the
compose step:

```text
workspace/result/<wiki-name>/<namespace>/pages.xml
workspace/result/<wiki-name>/<namespace>/files.xml
workspace/result/<wiki-name>/<namespace>/images/
workspace/result/<wiki-name>/<namespace>/blogs.xml
workspace/result/<wiki-name>/<namespace>/templates.xml
workspace/result/<wiki-name>/<namespace>/enhanced-sidebar.xml
workspace/result/<wiki-name>/<namespace>/invalid-contents.xml
workspace/result/<wiki-name>/<namespace>/log/
workspace/result/<wiki-name>/<namespace>/page-talk.xml
workspace/result/<wiki-name>/<namespace>/blog-talk.xml
```

Every page, blog post, comment page and file entry has a `<pageconstraints>` element
directly after `<title>`. It lists who may read or edit the page. If a page is split over several
output files, the element is repeated in each of them.

Default pages and default files are not written to these namespace directories in
wiki-based composition. They belong to `<wiki-name>/_shared`.

## Page Hierarchy Metadata

With `hierarchy-method: page-hierarchies`, `pages.xml` contains a `<pagehierarchy>`
block after `<title>` of each page, before the first `<revision>`:

```xml
<pagehierarchy version="1" order="1"><parent title="CON:Parent"/></pagehierarchy>
```

Root pages have no `<parent>`. The block is written once per page, even if its
revisions are split across files. See `configuration.md` for the option.

## Default Pages and Default Files

Default pages and default files are registered during conversion by converter processors
that emit templates or helper files. The composer writes only registered defaults.

### Default Pages

Default page source files live below:

```text
src/Composer/_defaultpages/
```

The first directory below `_defaultpages` is the target namespace. For example:

```text
src/Composer/_defaultpages/Template/TagSearch
```

is written as:

```text
Template:TagSearch
```

A directory can define a default page body with a `wikitext` file:

```text
src/Composer/_defaultpages/Template/Folder/wikitext
```

This is written as:

```text
Template:Folder
```

Additional sibling files are written as subpages of the same registered default page:

```text
src/Composer/_defaultpages/Template/Folder/style.css
```

is written as:

```text
Template:Folder/Style.css
```

The sibling file is included when the parent default page (`Folder`) was registered.

### Default Files

Default file source files live below:

```text
src/Composer/_defaultfiles/
```

A default file is written only when it was registered for one of the relevant space IDs.
The file itself is stored below the `default-images/` directory placed next to
`default-files.xml` and referenced from that XML file.

Example:

```text
workspace/result/<wiki-name>/_shared/default-files.xml
workspace/result/<wiki-name>/_shared/default-images/<filename>
```

## Manifest

`workspace/result/manifest.json` is written once per migration (not once per wiki). It
lists every wiki produced by the migration, the file extensions encountered in it,
and the deployment scripts to run for that wiki, for example (the namespace import script is
only present if the wiki has namespaces besides `NS_MAIN`, see below):

```json
{
    "source_system": "confluence",
    "package_id": "customer-x-2026-08-10",
    "target": {
        "wikis": [
            {
                "sfr": "full-migration-wiki",
                "file_extensions": ["pdf", "png"],
                "scripts": [
                    "php /app/bluespice/w/extensions/BlueSpiceNamespaceManager/maintenance/ImportNamespaces.php --json ./result/full-migration-wiki/_config/namespaces.json",
                    "./result/full-migration-wiki/wikiimport.sh --sfr=full-migration-wiki --add-default",
                    "php /app/bluespice/w/maintenance/rebuildall.php --sfr=full-migration-wiki"
                ]
            }
        ]
    }
}
```

When `use-content-install-package` is enabled, the per-wiki `scripts` lists are
replaced by one top-level `package_import_script` pointing to
`./result/import-content-install-package.sh`. The script creates any missing farm
instances, applies namespace configuration, imports the package once, then rebuilds
all target wikis.

## Namespace Import Config

The namespace import configuration is written once per wiki and lists the MediaWiki
namespace IDs to create for that wiki's import. It is stored at
`workspace/result/<wiki-name>/_config/namespaces.json` in the default layout and
`workspace/result/wikis/<wiki-name>/_config/namespaces.json` in package mode.
Every namespace gets two entries: the namespace itself and its talk namespace
(`<name>_talk`) with the next ID. IDs start at `3000` and increase in steps of `2`
(`3000`/`3001`, `3002`/`3003`, ...),
assigned in the order namespaces were first encountered for that wiki.

```json
{
    "3000": {
        "name": "CON",
        "subpages": true,
        "content": true,
        "pagetemplates": true,
        "visualeditor": true,
        "smw": true,
        "commentstreams": true
    },
    "3001": {
        "name": "CON_talk",
        "subpages": true,
        "content": false,
        "pagetemplates": false,
        "visualeditor": false,
        "smw": false,
        "commentstreams": false
    },
    "3002": {
        "name": "DEVOPS",
        "subpages": true,
        "content": true,
        "pagetemplates": true,
        "visualeditor": true,
        "smw": true,
        "commentstreams": true
    },
    "3003": {
        "name": "DEVOPS_talk",
        "subpages": true,
        "content": false,
        "pagetemplates": false,
        "visualeditor": false,
        "smw": false,
        "commentstreams": false
    }
}
```

The target main namespace (`NS_MAIN`, i.e. a space mapped to an empty wiki namespace) does
not need an import configuration entry and is always excluded. If a wiki ends up with no
namespace left after excluding `NS_MAIN` (for example a single-space migration mapped
entirely to the main namespace), `_config/namespaces.json` is not written at all for
that wiki.

## Import Helpers

The composer also writes a shell helper script for importing generated output.

- In the default layout, `wikiimport.sh` is written into wiki directories.
- In content-install package mode, `import-content-install-package.sh` is written
  into the result root and referenced from the manifest.
- `deployment.txt` lists the namespaces and file extensions a wiki needs before the import.

Run the wiki import helper from a wiki directory; it knows about the wiki-local `_shared`
directory and can import default pages and files before namespace-local content when
requested. Default file XML references binaries from the `default-images` directory
placed next to that XML file.
