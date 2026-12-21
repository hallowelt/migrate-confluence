# Behavior of the Tool in Face of Decisions

BlueSpice/MediaWiki and Confluence share a lot of commonalities. However, there are
fundamental architectural differences between the two platforms. The migration tool
needs to make decisions sometimes how to migrate a specific set of data between these
two.

## Abbreviating Overly Long Page Titles

MediaWiki has a [hard limit](https://www.mediawiki.org/wiki/Manual:Page_title_size_limitations)
of 255 bytes per page title. This includes any namespace and parent page as well.

Nesting pages deeply in Confluence runs quickly into this limitation. The tool works
around it by abbreviating the segments of the page title (the parts between `/`) as
necessary:

* Every level of the page hierarchy gets an equal share of the 255 bytes.
* A segment that is longer than its share is cut down to fit. Shorter segments stay
  untouched.
* Because the share depends on the number of levels, a very long segment can be cut
  even if the complete title would still fit into 255 bytes.

Abbreviated segments receive a marker `~1` at the end. If several abbreviations collide,
the second one gets a `~2` and so on. An abbreviated title might then look like this:

```
My_Root_Pa~1/My_First_Ch~1/My_Second_Child
```

In order to keep the page title itself readable to visitors, the migration tool amends
the page content with a
[`DISPLAYTITLE`](https://www.mediawiki.org/wiki/Help:Magic_words#DISPLAYTITLE)
set to the original page title.

## Modification Date of the Main Page

If you set up a new wiki from scratch, it contains but a single page: the main page, with
a time stamp of the wiki creation.

This is all good, until it comes to importing your migration result. Chances are that the
main page of your Confluence export was edited last _before_ the new wiki was created. In
this case the import faces a problem: the main page of the import is _older_ than the main
page of the wiki, even though the latter is most probably only a placeholder.

The tool therefore suppresses the modification date of the most recent version of the main
page. This way the import will pick this version with a modification time of the time of
import and update the main page to the migrated main page.

The old main page is still there. If you find that you needed the old version, check the
history of the main page and restore the appropriate version.

## Author Information

The migration tool can [add author info](./how_to_add_author_info.md) to the export data.
However, there are still some things to consider.

### Page Authors

Page author information is only added if the tool is asked to do so. However, you need to
create user accounts _before_ importing data. Otherwise the revision will be assigned to
the non-functional user account `imported>[Username]`. There is no re-assignment,
if the `Username` account is created later.

Check the helper file `_config/users.xml` in the migration result. It lists all user accounts that
were encountered in the export data.

### Comment Authors

Comment author names are always migrated. However, a similar restriction applies: if the
account was not created before the import, the wiki will show the comment author as
“Anonymous”. Under the hood, the original user is still stored in the DB, though.

As soon as the user account is created, the display of the comment author is updated as well.

## Links to Deleted Pages

Confluence provides several records for the same page title within a space: historical
revisions, drafts, trashed/deleted content, and the one current, live page.

When another page links to a page title, the tool resolves that link only against the
*current* version of the target. If the target page was moved to the Confluence trash
or to another space, and no current version with that title exists anymore, the link is **not**
resolved, even though a historical/trashed row with a matching title is technically still
present in the export.

This is intentional: a link to a deleted page should surface as a broken link (category
`Broken_page_link`, see [how to evaluate the result](./how_to_evaluate_the_result.md)) so
you can notice and fix it, instead of silently pointing to an arbitrary non-current record
that was never actually migrated.

## Deleted and Historical Attachments

Attachments in the Confluence trash are not migrated, including all their older versions.
The extract step logs a notice for each skipped deleted attachment (`Attachment <id> is deleted;
skipping its <n> history versions.`) in the `logging` table.

Older versions of a current attachment are not migrated as separate files. With
`include-history` enabled they are uploaded as revisions of the one wiki file page.

A current attachment that is referenced only in an older version of its page (not in the
current content) is still migrated as a file, but is not listed in the page's attachments list.

If several current attachments of the same wiki would get the same file title, every one of
them, including the first, gets the suffix `_(<id>)` before the file extension, where `<id>`
is the Confluence attachment ID.

File titles longer than 255 characters are shortened. If shortening makes two titles
identical, the `extract` step stops with the error `Title compression caused an attachment
filename collision`. Titles that are still too long are listed as invalid.

## Links to Confluence URLs

Links to Confluence pages, blog posts, attachments, spaces and user profiles are turned into
wiki links if the tool can find the target in the export. These URL forms are recognized:
`/display/<space>/<title>`, `/display/~<user>`, `/pages/viewpage.action`,
`/download/attachments/<id>/<file>`, `/spaces/<key>/pages/<id>`, `/spaces/<key>/blog/<id>`,
`/spaces/<key>/overview` and `/users/viewuserprofile.action`.

Relative URLs are converted if they start with one of these paths. Absolute URLs are converted
only if they start with one of the [`confluence-base-urls`](./configuration.md#confluence-base-urls);
include a context path such as `/confluence` there.

If the target is not in the export, the link is not converted. It gets the category
`Broken_link` (URLs) or `Broken_page_link` (page links), see
[how to evaluate the result](./how_to_evaluate_the_result.md).

Page links created with the Confluence link dialog are matched by the page ID first and by
the page title second.

## Page Restrictions

Page restrictions are migrated by default, see [Apply page restrictions](./how_to_apply_page_constraints.md)
for usage. The design decisions:

* Restrictions are written without inheritance. The tool computes the effective restrictions of each page
  from the page and its parents, because the target format has no inheritance.
* Whenever access cannot be determined with certainty, the page is locked rather than opened.
* Someone who may edit but not view a page in the export gets no access, as in Confluence.
* Comment pages follow their page; file pages follow the page or blog post they are attached to.
* The restrictions are computed in the `extract` step, so that problems can be logged there. The
  `compose` step only writes them, which is why `add-page-constraints` affects only that step.
* Space permissions, anonymous access and the "share" restriction are not migrated.

## Category “Pages with syntax highlighting errors”

You might notice this category when checking migration results. This is a feature of the
[SyntaxHighlight extension](https://www.mediawiki.org/wiki/Extension:SyntaxHighlight).
If a `<syntaxhighlight>` element has no programming language set the extension automatically
places the page in this category.

This will happen in migrations, because the language parameter is not required by Confluence.
Therefore the migration tool will create the `<syntaxhighlight>` element, but without
telling the extension, _how_ to highlight the code.

Use this category, if you want to fine-tune your code display. If you used the `code`
macro only as `<pre>` on steroids, you can ignore this feature completely.

## Parameters of HTML-style macros that are not migrated

The macros `ul`, `ol`, `li`, `strike`, `clickable`, `thead`, `tbody` and `colgroup` are converted
to plain wikitext lists, links and tables. Wikitext has no place for their styling parameters, so
the following information is dropped on purpose, to keep the pages editable in the visual editor:

- `ul`: all parameters (e.g. `style`, `class`, `type`)
- `ol`: all parameters except `start` and `type`
- `li`: all parameters except `id`
- `strike`: all parameters; `clickable`: all parameters except the link target
- `thead`, `tbody`: all parameters; `colgroup`: the column definitions

Table attributes `cellpadding` and `summary` are kept in the output, but with newer Pandoc
versions they have no visible effect. The other legacy table attributes (`align`, `valign`,
`bgcolor`, `border`, `cellspacing`, `nowrap`) are converted to CSS and keep working.

The `p` (paragraph) macro is migrated as `<div role="paragraph">` and not as `<p>`, because
Pandoc removes all attributes (`class`, `style`, `title`, ...) from `<p>`. The visible result is
a block like any other paragraph, but the page source contains a `div`.

The `img` macro is migrated like any external HTML image, i.e. as an `{{ExternalImage}}` template
with all parameters. Image maps (`usemap`, `ismap`) and long descriptions have no effect in the wiki.

The `change-history` macro becomes a link to the page history. The Confluence version comments are
not migrated, so the table of versions, authors, dates and comments cannot be recreated, and the
`limit` parameter has no effect.

The `iframe`, `search-box` and `pagetreesearch` macros need Extension:Widgets on the wiki
(the widget pages are imported into the `Widget:` namespace). The `iframe` macro embeds only URLs with
protocols allowed by the wiki; any host is allowed (no allow-list, by decision).
`search-box` and `pagetreesearch` become a plain form for the wiki search: space restrictions,
grouping, filters and live results of Confluence are lost, and a page-tree restriction depends on the
search backend. The `fancy-bullets` macro keeps its list, but the bullet styling is not migrated.

The `style` macro becomes a `{{Style}}` template (widget `Widget:Style`) with the CSS, `media` and
`import` parameters. In the CSS, `|` and `=` are written as `{{!}}` and `{{=}}`, and a `<` is dropped
by the widget. Be aware that every editor can restyle a page with this widget. The `viewfile` macro
is migrated like `view-file`, as a link to the attachment; the `page`, `space` and `date` parameters
(attachments of other pages), as well as `width` and `height`, are only kept as template parameters.

## Overly Large Pages

The MediaWiki visual editor is not built for arbitrarily long content. It will stall the
browser for very large pages. To prevent this with imported pages the tool makes a judgement
call and moves pages *over 512 kB* size into the file `invalid-contents.xml`. This file
can then be edited by hand or with other tools (or altogether ignored).

There are several possible solutions that can be applied during import for this kind of
pages, that depend on your use case.

1.  simply import the content and live with the consequences. The `invalid-contents.xml` file
    has the same structure as `pages.xml` and can be imported with the same maintenance scripts.

2.  move all long pages into a separate namespace, where the visual editor is switched off. This
    allows you to import the data and edit it in the wiki, although not with the comfort of a
    wysiwyg editor.

3.  split the pages and transclude the content. Split the pages manually, e.g. by heading, into
    subpages of the overly long page and then [transclude](https://www.mediawiki.org/wiki/Transclusion)
    the parts in the original page:

    ```
    {{Overly_long_page/Part_1}}
    {{Overly_long_page/Part_2}}
    {{Overly_long_page/Part_3}}
    ```

4. split the pages editorially. That is, split them actually into several new
    pages, and if needed, link back and forth between them.

Since these solutions depend highly on what your content is used for, the tool cannot automate
one of these options.
