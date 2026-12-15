# Importing the Migrated Data

You converted your data by [running the migration tool](./usage.md). Now it’s time to reap
the harvest and import the content into your MediaWiki instance.

The migration tool adds a helper script for the import. You can choose to use it or issue the
commands yourself for maximum control. We describe both processes below.

> **Note:** For the file import you need the extension [BlueSpiceDistributionConnector](https://www.mediawiki.org/wiki/Extension:DistributionConnector) with minimum version 5.1.9 or 5.2.5 installed. See your wiki’s [Special:Version](https://en.wiki5.bluespice.com/wiki/Special:Version) page to check the requirement.

## Manual Import

1. Copy the directory `workspace/result` directory (e.g. `/tmp/confluence/workspace/result/`) to your target wiki server (e.g. `/tmp/result`)
2. Go to your MediaWiki installation directory. This is the folder that contains the `index.php` file and the folders `maintenance` and `extensions`.
3. Make sure you have the target namespaces set up properly. See the files `result/*/deployment.txt` for a list of required namespaces.
4. Make sure [`$wgFileExtensions`](https://www.mediawiki.org/wiki/Manual:$wgFileExtensions) is set up properly. Again, see `result/*/deployment.txt` for reference.
5. Use `php extensions/BlueSpiceDistributionConnector/maintenance/importFiles.php --src=/tmp/result/files.xml` to first import all attachment files and images
6. Use `php maintenance/importDump.php /tmp/result/pages.xml` to import the actual pages. Use the same command to import `blogs.xml`, `page-talk.xml`, `blog-talk.xml`, `templates.xml`, and all other `*.xml` files **apart from** `user.xml`. This file can not be imported and is just for making user data available.

## Import with helper scripts

> **Note:** For a detailed description of the composer modes and their output directory
> layout, see [Composer Output Structure](./composer_output_structure.md).

A helper script in `result/*/` automates the import steps from above:

* `wikiimport.sh` imports all namespace directories of one wiki.

It handles split output as well, e.g. `pages-00000001.xml`,
`pages-00000002.xml`, ...

If `use-content-install-package` is enabled, use the generated
`result/import-content-install-package.sh` instead. Pass the MediaWiki installation
root, for example:

```sh
./result/import-content-install-package.sh --wiki-root=/path/to/wiki-root
```

The directory must contain `maintenance/rebuildall.php`. The script locates the package
files relative to itself, applies namespace configurations, runs `import-contents` once
for the complete package, and rebuilds each target wiki. For multi-wiki
packages, it requires a farm-enabled image and creates any missing farm instances
before applying namespace configuration.

To preview the planned actions without creating wikis, configuring namespaces, importing
content, or rebuilding indexes, add `--dry-run`:

```sh
./result/import-content-install-package.sh --wiki-root=/path/to/wiki-root --dry-run
```

The script prints the planned actions and exits without making wiki changes.

**Options:**

| Option | Description |
| --- | --- |
| `--wiki-root=PATH` | Required. Path to the MediaWiki root directory. |
| `--src=PATH` | Wiki directory to import. Defaults to the directory the script is located in. |
| `--add-default` | Also import `default-files*.xml` and `default-pages*.xml` from `_shared`. |
| `--no-categories` | Do not import the category pages from `categories*.xml` in the wiki directory. |
| `--dry-run` | Package helper only. Print planned actions without changing the wiki. |
| `--dry` | Dry run. Only print the import commands so you can verify the paths. |
| `--sfr=NAME` | MediaWiki wiki instance, forwarded to both import maintenance scripts. Omit it for the default wiki. |

Import order per namespace directory:

1. `default-files*.xml` (only with `--add-default`)
2. `default-pages*.xml` (only with `--add-default`)
3. `files*.xml`
4. `templates*.xml`
5. `pages*.xml`
6. `page-talk*.xml`
7. `blogs*.xml`
8. `blog-talk*.xml`
9. `enhanced-sidebar*.xml`, containing the `MediaWiki:Sidebar.json` page for a sidebar that reflects the Confluence space navigation

After all namespace directories, the wiki-wide `categories*.xml` is imported (one
`Category:` page per category in use, unless `--no-categories` is given or the mode is `files-only`).
The text of these pages can be changed with the `compose-category-content` hook.

Only `pages*.xml` is mandatory, all other groups are skipped with a note when
they are missing. `user.xml` is intentionally ignored.

### wikiimport.sh

Expects the wiki based composer output:

```bash
result/<wiki-name>/<namespace>/{files,templates,pages,page-talk,blogs,blog-talk}.xml
result/<wiki-name>/_shared/{default-files,default-pages}.xml
result/<wiki-name>/_shared/default-images/*
```

`--src` points to the wiki directory, every namespace directory inside it is
imported and the `_shared` data is imported once per wiki:

```bash
wikiimport.sh --wiki-root=/tmp/mediawiki --src=/tmp/result/MyWiki --sfr=MyWiki --add-default
```

`wikiimport.sh` additionally supports `--mode=all|no-files|files-only` (default: `all`),
to choose which XML groups are imported:

| Mode | Description |
| --- | --- |
| `all` (default) | Import everything, including file/media attachments. |
| `no-files` | Import everything **except** file/media attachments: skips `files*.xml` and `_shared/default-files*.xml`. |
| `files-only` | Import **only** file/media attachments: `files*.xml` and `_shared/default-files*.xml`. |

`--no-files` and `--files-only` are shortcuts for `--mode=no-files` and `--mode=files-only`.

```bash
wikiimport.sh --wiki-root=/tmp/mediawiki --src=/tmp/result/MyWiki --sfr=MyWiki --add-default --files-only
```

If `--add-default` is used but no `_shared` directory exists, the script prints
a warning and continues.

## Final Touches after the Import

Whether you use the manual or the script method, you should now run
`php maintenance/rebuildall.php` and update your MediaWiki search index afterwards.

You can now [evaluate the migration result](./how_to_evaluate_the_result.md).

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
The output generated by the tool contains certain elements that need additonal extensions to be enabled.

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
10. [SimpleCharts](https://www.mediawiki.org/wiki/Extension:SimpleCharts)
11. [PageConstraints](https://github.com/BlueSpice-Wiki/mediawiki-extensions-PageConstraints): applies the Confluence page restrictions, see [Apply page restrictions](./how_to_apply_page_constraints.md). Without it, every page is open to everyone.

### Recommended MediaWiki extensions
These extensions are not strictly required but are recommended for full compatibility with the migrated content.

1. [WikiMarkdown](https://www.mediawiki.org/wiki/Extension:WikiMarkdown) - Renders `<markdown>` tags produced from Confluence markdown macros
1. [PageLayouts](https://github.com/BlueSpice-Wiki/mediawiki-extensions-PageLayouts/) - Allows multi-column layouts in the visual editor
1. the [BlueSpice Discovery](https://www.mediawiki.org/wiki/Skin:BlueSpiceDiscovery) skin – Allows a customized nested sidebar
