# Output Profiles

The migration tool allows to specify which kind of wiki the content will be migrated
into. This is useful, if the wikis contain different sets of features, e.g.,
whether Semantic MediaWiki is available or not.

You can configure the output profile in `config.yaml` with the key `profile`:

```yaml
config:
    profile: mediawiki
```

Currently the tool supports two output profiles:

* `bluespice-galaxy` (default): migrate into a BlueSpice Galaxy instance
* `mediawiki`: migrate into a stock MediaWiki instance with the set of
    extensions listed in [Importing the result](./how_to_import_the_result.md)

## Profile-specific default pages

Default pages (e.g. `Template:Folder`) live in `src/Composer/_defaultpages`
and use Semantic MediaWiki (`{{#ask:`). A file at the same relative path below
`src/Composer/_bluespice-galaxypages/` (`_<profile>pages`) replaces the base file for that
profile. The `bluespice-galaxy` profile replaces the SMW-based `Folder`
page with a StandardTags (`<recentchanges>`) equivalent.

The macros `children`, `space-details` and `recently-updated` do not use a
wrapping template in the `bluespice-galaxy` profile. The converter writes the
StandardTags tag (`<pagelist>`, `<wikistats>`, `<recentchanges>`) directly into
the page (`Converter/Processor/BlueSpiceGalaxy`), so options can be edited per
page. Fixing a tag later requires a search and replace over the pages.
Macro parameters that cannot be mapped are kept in an HTML comment next to the
tag.

Known differences to the SMW version on Galaxy:

* `Folder`: "Recent changes" and "Newest pages" show the latest 5 pages
    without the 30 day window; the "more..." link is gone.
* `space-details`: the "Description" row is omitted (the description is part of
    the space home page).
* `children`: `sort=creation|modified` uses DPL, sorting by title uses SubPageList.
    `depth`, `all`, `style` and `excerpt` are not supported.

The `tasks-report-macro` becomes the `<galaxy_tasks>` tag of the
BlueSpiceGalaxyDistributionConnector (requires SimpleTasks). Supported
parameters are `spaces`, `pages`, `labels`, `assignees`, `creators`, `status`,
`pageSize` and the created, completed and due date limits (`YYYY-MM-DD`). For
`spaces`, only `@self` (the namespace of the page's space) and `@all` are
supported. Other parameters and space keys are kept in an HTML comment next to the tag.
