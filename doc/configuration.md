# Configuration

The migration tool is controlled by two separate optional input files:

* a **YAML config file** (`--config`), evaluated by `MigrationConfig`, that
  controls general migration behavior.
* a **CSV wikis-config file** (`--wikis`), evaluated by `WikisConfig`, that
  maps Confluence space keys to target wiki/namespace/root-page settings.

The `--wikis` CSV is read once, during `analyze`, and persisted into the
workspace DB. Later steps read it back from there,
so `--wikis` does not need to be repeated. The `--config` YAML file is
**not** persisted: it must be passed again with `--config` on every
command (`analyze`, `extract`, `convert`, `compose`) that needs it.

## YAML config file (`--config`)

The file must contain a top-level `config` key holding a map of options. All
options are optional; omitted options fall back to their default.

```yaml
config:
    mainpage: My Main Page
    categories:
        - My Category 1
        - My Category 2
    ext-ns-file-repo-compat: true
    include-history: false
    composer-page-per-xml-limit: 100
    use-content-install-package: false
    composer-skip-namespace:
        - ABC
    composer-skip-titles:
        - ABC:DEF/GHI
    ns-talk-prefix: Talk
    create-sidebar: true
    profile: mediawiki
    csv-delimiter: ","
    add-userinfo: false
    add-page-constraints: true
```

### `mainpage`

* Type: string
* Default: `Main Page`

Wiki title to use for the target wiki’s main page. This option allows import
into internationalized MediaWiki installations, where the main page is not
called `Main Page`.

**Example:** To migrate into a German-language wiki set the option like this:

```yaml
config:
    mainpage: "Hauptseite"
```

### `categories`

* Type: list of strings
* Default: `[]`

Category names that are added to **every** current (i.e. non-historical)
page in addition to the categories derived from Confluence labels.

### `ext-ns-file-repo-compat`

* Type: bool
* Default: `false`

When `true`, restores the namespace prefix (e.g. `MyNamespace:`) on file
titles that would otherwise have it flattened to a dash by filesystem-safe
filename sanitization (`MyNamespace-file.png` -> `MyNamespace:file.png`).
Enable this if the target wiki uses the [`ExtendedNamespaceFileRepo`
extension](https://www.mediawiki.org/wiki/Extension:NSFileRepo) that expects
namespaced file titles.

### `hook-handler`

* Type: string
* Default: `null`

References a PHP file relative to the config file with instructions to load
custom code for a migration. See [Fine-Tuning the Output with
Hooks](./how_to_use_hooks.md) for details.

### `include-history`

* Type: bool
* Default: `false`

When `false`, only the current version of pages, blog posts, space
descriptions, and attachments is migrated; historical versions are
skipped. Set to `true` to migrate full page/attachment history.

### `composer-page-per-xml-limit`

* Type: int
* Default: `0` (no limit, single XML file per output unit)

Maximum number of pages to write into a single composed import XML file
before starting a new one. Use this to split very large migrations into
several smaller XML files.

**Example:** A config setting like this:

```yaml
config:
    composer-page-per-xml-limit: 100
```

for a migration of 300 pages will split the output into three files:

```
pages-000001.xml
pages-000002.xml
pages-000003.xml
```

With `use-content-install-package: true`, the namespace remains in the filename and
the number is added only when output is actually split, for example
```
pages-ABC-000001.xml
pages-ABC-000002.xml
pages-ABC-000003.xml
```

### `use-content-install-package`

* Type: bool
* Default: `false`

The per-wiki `namespaces.json` and `file_extensions.json` are generated in a
`_config` directory in both storage modes:

| Storage mode | Wiki metadata directory |
| --- | --- |
| Default | `workspace/result/<wiki-name>/_config/` |
| Content-install package | `workspace/result/wikis/<wiki-name>/_config/` |

`namespaces.json` is omitted when the wiki has no non-main namespaces.
The file-extension JSON is written even when the extension list is empty.
One `users.xml` containing all migrated users is written at
`workspace/result/_config/users.xml`, outside the per-wiki directories.

When `true`, compose writes a BlueSpice content import package to
`workspace/result/wikis/<wiki-name>/`. XML files are kept at each wiki's import
root, with the namespace included in each filename. Each namespace's file
binaries are stored in its own `images-<namespace>/` directory. Numbered
suffixes are used only when `composer-page-per-xml-limit` splits an XML file.
Deployment information is stored at the wiki root.
Skipped-page logs are kept below
`_log/<namespace>/` and invalid content reports below `_invalid/<namespace>/`;
the content importer ignores these metadata paths.

The composer also writes `workspace/result/import-content-install-package.sh`
to set up target namespaces, import the package once, and rebuild the target
wikis. Run it with `--wiki-root=/path/to/wiki-root` to specify the target
MediaWiki installation directory. The package is not generated unless this option
is enabled.

### `composer-skip-namespace`

* Type: list of strings
* Default: `[]`

Wiki namespaces to exclude entirely from the compose step. Use `NS_MAIN`
to skip the main namespace.

Use this to skip namespaces because they should not be part of the result.

### `composer-skip-titles`

* Type: list of strings
* Default: `[]`

Exact, fully-prefixed wiki titles to exclude from the compose step, e.g.
`ABC:DEF/GHI`.

### `ns-talk-prefix`

* Type: string
* Default: `Talk`

Namespace prefix used for the talk/comment pages generated from
Confluence page comments (e.g. `Talk:Page Title`, or
`NamespacePrefix_Talk:Page Title` for pages already in a custom
namespace).

**Deprecated.** This setting will be removed in future versions. We expect the `*_Talk`
namespaces to always be available as aliases, even in non-English wikis.

### `create-sidebar`

* Type: bool
* Default: `true`

Whether to generate a BlueSpice enhanced sidebar page from the migrated Confluence
spaces. Set to `false` to skip sidebar generation entirely. See
[the BlueSpice documentation](https://en.wiki.bluespice.com/wiki/Manual:Extension/MenuEditor#Enhanced_MediaWiki_sidebar) about this feature.

### `profile`

* Type: string
* Default: `bluespice-galaxy`

Selects the output profile, i.e. which converters/composers run,
depending on the feature set of the target wiki. Supported values:

* `bluespice-galaxy` - migrate into a BlueSpice Galaxy instance.
* `mediawiki` - migrate into a stock MediaWiki instance with the
  extension set documented in the project `README.md`.

See [`doc/output_profiles.md`](./output_profiles.md) for details.

Without a wikis CSV (or for spaces it omits), the profile also decides how spaces
are mapped to wikis: see [Defaults without a CSV](#defaults-without-a-csv).

### `csv-delimiter`

* Type: string
* Default: `,`

Change the CSV delimiter character for CSV files read by the tool. The default
is the comma as used as default by Excel.

### `add-userinfo`

* Type: bool
* Default: `false`

Add the author information to migrated data. There are some things to consider,
if you want to enable this feature.
See [Add Revision Author Info](./how_to_add_author_info.md) for details.

### `add-page-constraints`

* Type: bool
* Default: `true`

Write the Confluence page restrictions (who may read or edit a page) into the
import files as `<pageconstraints>` elements. If `false`, the `compose` step
writes no such elements. The restriction data is still collected by the
`analyze` and `extract` steps. See [Apply page restrictions](./how_to_apply_page_constraints.md).

### `source-timezone`

* Type: string (PHP/IANA timezone identifier, e.g. `Europe/Berlin`)
* Default: empty

The timezone in which the exported Confluence dates (page revisions, attachments,
comments) are written. Dates in `entities.xml` carry no offset, and MediaWiki
import timestamps are UTC, so the dates are converted from this zone to UTC
during the `analyze` step.

If empty, the `timezoneId` from `exportDescriptor.properties` is used (Cloud
exports). If that is missing as well (Server/Data Center exports), `UTC` is
assumed. For Server/Data Center exports, the header comment of
`exportDescriptor.properties` (e.g. `CEST`) shows the server's zone; set this
option if it is not UTC. An invalid value aborts the analysis.

## Wikis-config CSV file (`--wikis`)

The wikis-config CSV maps each Confluence space key to the target wiki's
namespace and root page. It is used to determine, per Confluence
space, the wiki namespace prefix, the root page other pages get nested under, and
the interwiki prefix used when a space is split into a separate wiki
(`wiki-<wiki-name>`).

Format rules:

* Fields are separated by `,` (comma).
* One row per Confluence space.
* An optional header row starting with `confluence-space-key` is ignored.
* Lines starting with `#`, and empty lines, are ignored (comments).
* A trailing `,` at the end of a line is ignored.
* Columns, in order: `confluence-space-key`, `wiki-name`, `wiki-namespace`,
  `wiki-root-page`.

Example:

```csv
confluence-space-key,wiki-name,wiki-namespace,wiki-root-page,
PROD,production,,,
MAR,marketing,,Marketing,
ADV,marketing,,Advertising,
EVENT,marketing,Events,,
```

### Defaults without a CSV

Without `--wikis`, no space has a row. With a partial CSV, spaces missing
from it fall back to the same defaults. They depend on the
[`profile`](#profile):

* `bluespice-galaxy`: each space gets its own wiki, with the lower-cased
  space key as `wiki-name` (`FOO` becomes `foo`). Its pages go into the main
  namespace, i.e. without a prefix (`Page`, not `FOO:Page`).
* `mediawiki`: all spaces share one wiki (`wiki-name` `w`), and each space
  gets a namespace named after its space key (`FOO:Page`).

Use a CSV row to override the default for a space.

### `confluence-space-key`

Required. The Confluence space key as it appears in the export (e.g.
`PROD`). Must not be empty.

### `wiki-name`

Required. Logical name of the target wiki this space belongs to. Multiple
space keys can share the same `wiki-name` to merge several Confluence
spaces into one target wiki (see `MAR`/`ADV` above, both mapped to
`marketing`). Also used to build the interwiki prefix `wiki-<wiki-name>`
(lower-cased) that is used for interwiki-style page references between
spaces mapped to different wikis.

### `wiki-namespace`

Optional. The MediaWiki namespace pages of this space are migrated into.
If empty, the pages are placed in the main namespace. Must not start with
a digit. Same character sanitization as `wiki-name` applies.

`analyze` fails with a `critical` message listing _all_ spaces whose
resulting namespace (also when derived from the space key because no row
matches) or wiki name is invalid, e.g. a space `1ST_PLACE` without a
`wiki-namespace`.

### `wiki-root-page`

Optional. A page title _all_ pages of this space are nested under as
subpages, e.g. `Marketing` turns `Page A` into
`Marketing/Page A` (within the resolved namespace). If empty, pages are
not nested.

Use this option additionally to `wiki-namespace`, if you want to migrate
several spaces into the same wiki and namespace.
