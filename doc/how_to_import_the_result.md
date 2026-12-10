# Importing the Migrated Data

You converted your data by [running the migration tool](./usage.md). Now you import the
result into your MediaWiki instance. You can use the helper script `wikiimport.sh`, which
the tool puts into the result, or run the import commands yourself.

## Before you start

> **Warning:** Make a backup of your wiki first. The import overwrites existing pages
> with the same title, see the [notes](#additional-notes) at the end of this page.

1. Install the MediaWiki extensions listed under
   [Required MediaWiki extensions](#required-mediawiki-extensions) at the end of this page.
   For the import of files you need
   [BlueSpiceDistributionConnector](https://www.mediawiki.org/wiki/Extension:DistributionConnector)
   in version 5.1.9 or 5.2.5 (or newer). Check your wiki's `Special:Version` page.
2. Copy the result directory (`workspace/result` of your migration) to the server that runs
   your wiki. Pick a path with enough free space for the attachments, e.g. `/srv/result`. The
   examples below use `/srv/result/MyWiki`, where `MyWiki` is one of your wiki directories.
3. Open the file `deployment.txt` in your wiki directory. It lists the **namespaces** and
   **file extensions** that the migrated content needs. Create the namespaces and add the
   file extensions to
   [`$wgFileExtensions`](https://www.mediawiki.org/wiki/Manual:$wgFileExtensions).
4. Run the import on the server, as a user who may write to the wiki, with PHP on the
   command line available.

## What is in the result

```text
result/
    _config/users.xml         all migrated users, not importable
    <wiki-name>/              one directory per target wiki
        _config/              namespaces.json and file_extensions.json (machine-readable setup data)
        deployment.txt        namespaces and file extensions to set up
        wikiimport.sh         the import script
        categories.xml        the category pages of the wiki
        enhanced-sidebar.xml  the sidebar of the wiki
        _shared/              templates, pages and images that the content relies on (optional)
        <namespace>/          one directory per MediaWiki namespace, NS_MAIN for normal pages
            files.xml, templates.xml, pages.xml, page-talk.xml,
            blogs.xml, blog-talk.xml, enhanced-sidebar.xml, ...
```

If you migrated into several wikis, you get one `<wiki-name>` directory for each, and you
import each of them separately, with the matching `--wiki-root`/`--sfr` for its target wiki. Large exports are split into numbered files, e.g.
`pages-00000001.xml`. The import handles those as well.

The file `result/_config/users.xml` only makes user data available and cannot be imported.
The `_config` directories (`namespaces.json`, `file_extensions.json`) are not importable either.
See [Composer Output Structure](./composer_output_structure.md) for all details.

## Import with `wikiimport.sh`

Run the script once per wiki directory. Try it with `--dry` first. It only prints the
commands that it would run, so you can check the paths:

```bash
cd /srv/result/MyWiki
./wikiimport.sh --wiki-root=/var/www/mediawiki --add-default --dry
```

The script lives in the wiki directory, so `--src` is not needed. The output should be a list of
`php` commands with paths that exist. A clean dry run does not check your extensions and
namespaces, so do step 1 and 3 above anyway. Then run the same command without `--dry`.

| Option | Description |
| --- | --- |
| `--wiki-root=PATH` | Required. The MediaWiki directory, i.e. the one that contains `index.php`. |
| `--src=PATH` | The wiki directory to import. Default: the directory of the script. |
| `--add-default` | Also import the default pages and files from `_shared`. Recommended. |
| `--sfr=NAME` | Only for a wiki farm, i.e. one MediaWiki installation that serves several wikis: the name of the target wiki. Omit it if unsure. |
| `--no-categories` | Do not import the category pages. |
| `--mode=MODE` | What to import: `all` (default), `no-files` (everything except attachments) or `files-only` (only attachments). `--no-files` and `--files-only` are shortcuts. |
| `--dry` | Only print the commands. |

The script imports each namespace directory in this order and skips groups that do not
exist: default files, default pages (the two defaults only with `--add-default`), `files`,
`templates`, `pages`, `page-talk`, `blogs`, `blog-talk` and `enhanced-sidebar`
(the sidebar that reflects your Confluence space navigation). Afterwards it imports
`categories.xml` and the wiki-wide `enhanced-sidebar.xml`.

For a first test without the (large) attachments, use `--mode=no-files`. Import them later
with `--mode=files-only`.

## Import a content-install package

If you set `use-content-install-package: true`, the result has a different layout (see
[Composer Output Structure](./composer_output_structure.md)) and you do not use
`wikiimport.sh`. Use the generated `result/import-content-install-package.sh` instead. It
locates the package files relative to itself, so you can run it from anywhere. Pass the
MediaWiki directory, i.e. the one that contains `maintenance/rebuildall.php`:

```bash
/srv/result/import-content-install-package.sh --wiki-root=/var/www/mediawiki --dry-run
```

With `--dry-run` the script only prints the planned actions and changes nothing. Run it
again without `--dry-run` to apply them. The script creates missing farm wikis, configures
the namespaces from `wikis/<wiki-name>/_config/namespaces.json`, imports the package once
with `import-contents`, and rebuilds every target wiki. You still need the extensions and
file extensions from the [Before you start](#before-you-start) steps.

A package with several target wikis, or with a wiki other than `w`, needs a wiki farm
(`INTERNAL_ENABLE_FARM=true`). The script stops otherwise. Only the single default wiki `w` is
imported into the main wiki.

## Import manually

Go to your MediaWiki directory and run the commands below. Files are imported with
`importFiles.php`, everything else with `importDump.php`. The option `--no-updates` makes
the page import faster; the search and link tables are rebuilt at the end.

1. `_shared` (if present): `default-files.xml` with `importFiles.php`, then `default-pages.xml`
   with `importDump.php`.
2. Each namespace directory, in this order: `files.xml` with `importFiles.php`, then
   `templates.xml`, `pages.xml`, `page-talk.xml`, `blogs.xml`, `blog-talk.xml` and
   `enhanced-sidebar.xml` with `importDump.php`.
3. `categories.xml` and the wiki-wide `enhanced-sidebar.xml` with `importDump.php`.

```bash
php extensions/BlueSpiceDistributionConnector/maintenance/importFiles.php --src=/srv/result/MyWiki/NS_MAIN/files.xml
php maintenance/importDump.php --no-updates /srv/result/MyWiki/NS_MAIN/pages.xml
```

If a file is split (`pages-00000001.xml`, `pages-00000002.xml`, ...), import all parts in
numeric order. Keep the folder structure when you copy the result: the attachments are in
`images` folders next to the XML files. On a wiki farm, add `--sfr=NAME` to both commands.

## After the import

Run `php maintenance/rebuildall.php` (this can take hours on a large wiki) and update your
search index, e.g. the ElasticSearch index on BlueSpice. The import does not do this for you. Then [evaluate the migration result](./how_to_evaluate_the_result.md).

## Additional Notes

### Included MediaWiki wikitext templates

The import will create MediaWiki templates in the target wiki, e.g. pages named `Template:Note` etc.
Be aware that those pages **will be overwritten** during the import, if they already exist.

Templates are added to the import data set only if the migration tool comes across a feature (macro, layout, ...) in the export that needs them.

### Included upload files
The migrate-confluence tool may add default files if they are required (e.g. in wiki templates).
Be aware that existing files with this name will not be overwritten. This might influence the depiction on result pages.

If you want to update these and other images during the import, consider the `--overwrite` flag of the `importFiles.php` script.

### MediaWiki settings
In case your pages contain a lot of external images (`<img />` elements), be aware that MediaWiki does not show them by default. You'd need to configure `$wgAllowExternalImages`.
Read https://www.mediawiki.org/wiki/Manual:$wgAllowExternalImages for more information.

### Jira interwiki links
Confluence pages that contain Jira macros are converted to use MediaWiki [interwiki links](https://www.mediawiki.org/wiki/Manual:Interwiki). Two separate prefixes are used because Jira issue keys and JQL queries have different URL patterns:

| Interwiki prefix | Purpose | Example URL pattern |
|---|---|---|
| `jira` | Link to a specific Jira issue by key | `https://jira.example.com/browse/$1` |
| `jira-jql` | Link to a Jira issue list filtered by JQL | `https://jira.example.com/issues/?jql=$1` |

Add both entries to the `interwiki` table of your MediaWiki database, or configure them via [`$wgExtraInterlanguageLinkPrefixes`](https://www.mediawiki.org/wiki/Manual:$wgExtraInterlanguageLinkPrefixes) and the interwiki cache. Replace `https://jira.example.com` with the base URL of your Jira instance.

### Required MediaWiki extensions
The output generated by the tool contains certain elements that need additional extensions to be enabled.

1. [TemplateStyles](https://www.mediawiki.org/wiki/Extension:TemplateStyles)
2. [ParserFunctions](https://www.mediawiki.org/wiki/Extension:ParserFunctions)
3. [DateTimeTools](https://www.mediawiki.org/wiki/Extension:DateTimeTools)
4. [Checklists](https://www.mediawiki.org/wiki/Extension:Checklists)
5. [SimpleTasks](https://www.mediawiki.org/wiki/Extension:SimpleTasks)
6. [EnhancedUploads](https://www.mediawiki.org/wiki/Extension:EnhancedUploads)
7. [Semantic MediaWiki](https://www.semantic-mediawiki.org/wiki/Semantic_MediaWiki)
8. [HeaderTabs](https://www.mediawiki.org/wiki/Extension:HeaderTabs)
9. [SubPageList](https://www.mediawiki.org/wiki/Extension:SubPageList)
10. [TableTools](https://www.mediawiki.org/wiki/Extension:TableTools)
11. [SimpleCharts](https://www.mediawiki.org/wiki/Extension:SimpleCharts)
12. [PageConstraints](https://github.com/BlueSpice-Wiki/mediawiki-extensions-PageConstraints): applies the Confluence page restrictions, see [Apply page restrictions](./how_to_apply_page_constraints.md). Without it, every page is open to everyone.

### Recommended MediaWiki extensions
These extensions are not strictly required but are recommended for full compatibility with the migrated content.

1. [WikiMarkdown](https://www.mediawiki.org/wiki/Extension:WikiMarkdown) - Renders `<markdown>` tags produced from Confluence markdown macros
1. [PageLayouts](https://github.com/BlueSpice-Wiki/mediawiki-extensions-PageLayouts/) - Allows multi-column layouts in the visual editor
1. the [BlueSpice Discovery](https://www.mediawiki.org/wiki/Skin:BlueSpiceDiscovery) skin – Allows a customized nested sidebar
