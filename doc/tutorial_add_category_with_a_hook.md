# Tutorial: Add a Category to Every Page

In this tutorial you write a small hook that adds the category
`Migrated from Confluence` to every migrated page. Along the way you learn
how to write, register and test a hook.

You should have completed [Your first migration](./tutorial_first_migration.md)
and still have the folder `/tmp/confluence` with the input folder.

> **Note:** This tutorial replaces the configuration option `categories`.
> That option is deprecated and will be removed. If you use it today, follow
> this tutorial instead.

## 1. Write the hook file

Create the file `/tmp/confluence/hooks.php`:

```php
<?php

return [
    'filters' => [
        'convert-content-post' => function ( string $content, array $context ): string {
            if ( $context['contentType'] !== 'page' ) {
                return $content;
            }
            return $content . "\n\n[[Category:Migrated from Confluence]]";
        },
    ],
];
```

What this does:

* The hook `convert-content-post` runs in the `convert` step, after the tool
  has converted a page to wikitext. It receives the wikitext and must return
  it, changed or not.
* `$context['contentType']` tells what kind of content this is. We only
  change `page`. Blog posts, comments, templates and space descriptions stay as
  they are.
* We append the category link to the end of the wikitext.

## 2. Register the hook file

Create the file `/tmp/confluence/config.yaml`:

```yaml
config:
    hook-handler: hooks.php
```

The path is relative to the configuration file.

## 3. Run the migration with the configuration

Start with a clean workspace and run all four steps with
`--config=/data/config.yaml`. Every step needs the option, because every step
loads your hook file:

```bash
cd /tmp/confluence
rm -rf workspace
mkdir workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  analyze \
  --src=/data/input \
  --dest=/data/workspace \
  --config=/data/config.yaml

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  extract \
  --src=/data/input \
  --dest=/data/workspace \
  --config=/data/config.yaml

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  convert \
  --src=/data/workspace \
  --dest=/data/workspace \
  --config=/data/config.yaml

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  compose \
  --src=/data/workspace \
  --dest=/data/workspace \
  --config=/data/config.yaml
```

## 4. Check the result

Search the result for the category:

```bash
grep -rl "Category:Migrated from Confluence" workspace/result
```

The `pages.xml` files of your wiki are listed. Open one and look at the
end of a page: the category link is there.

## Add the category to some pages only

The `$context` parameter tells the hook which page it is working on. Use it to
choose. It contains:

| Key | Value |
|---|---|
| `contentType` | `page`, `blogPost`, `comment`, `pageTemplate` or `spaceDescription` |
| `confluencePageTitle` | The page title as it is in Confluence |
| `wikiPageTitle` | The full title the page gets in the wiki |
| `pageId` | The internal Confluence ID of the page |
| `currentSpace` | The internal numeric ID of the space (not the space key) |

For example, to mark only pages whose Confluence title starts with
`Handbook`, change the hook file like this:

```php
<?php

return [
    'filters' => [
        'convert-content-post' => function ( string $content, array $context ): string {
            if ( $context['contentType'] !== 'page' ) {
                return $content;
            }
            if ( !str_starts_with( $context['confluencePageTitle'], 'Handbook' ) ) {
                return $content;
            }
            return $content . "\n\n[[Category:Handbook]]";
        },
    ],
];
```

Run the four steps again as in step 3 (clean workspace first) and search the
result for the new category:

```bash
grep -rl "Category:Handbook" workspace/result
```

Only pages with a matching title are listed. You can combine such conditions,
and return different categories for different pages, e.g. by building a list
of categories in the hook and appending all of them.

## What to know

* **Pages with several versions:** If you set `include-history: true`, the hook
  runs for every version of a page, so every version gets the category.
* **Category page:** The tool does not create a page `Category:Migrated from
  Confluence`. In the wiki the category link is red until you create the page.
  You can add it to your wiki by hand after the import.
* **Other content:** To add the category to blog posts as well, change the test
  to `in_array( $context['contentType'], [ 'page', 'blogPost' ], true )`.

## Where to go from here

* All hooks and their context: [Available hooks](./hooks.md).
* How hooks work in general: [Fine-tuning the output with hooks](./how_to_use_hooks.md).
