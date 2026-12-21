# Tutorial: Your First Migration

In this tutorial you migrate one small Confluence space and look at the
result. You will not import anything into a wiki yet. At the end you know what
the tool does and what its result looks like.

This takes about 20 minutes. If you want to know more about a step, the
[glossary](./glossary.md) explains the terms and the [usage guide](./usage.md)
has the details.

## What you need

* [Docker](https://docs.docker.com/get-docker/) on your computer.
* Access to a Confluence space. Use a **small** one with about five pages,
  so that everything runs in seconds.

## 1. Export the space

Export your space as XML (see below), copy the ZIP file to
`/tmp/confluence/` and unpack it to `/tmp/confluence/input`:

```bash
cd /tmp/confluence
mkdir -p input
unzip Confluence-export.zip -d input
```

How to get the export: [Exporting spaces from Confluence](./how_to_export_confluence_spaces.md).

Check the input folder:

```bash
ls /tmp/confluence/input
```

You see `attachments`, `entities.xml` and `exportDescriptor.properties`.

## 2. Run the four steps

Create the workspace and run the four steps one after the other. Run them in
`/tmp/confluence`, because `$(pwd)` is mounted into the container:

```bash
cd /tmp/confluence
mkdir -p workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  analyze \
  --src=/data/input \
  --dest=/data/workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  extract \
  --src=/data/input \
  --dest=/data/workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  convert \
  --src=/data/workspace \
  --dest=/data/workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v "$(pwd):/data" \
  bluespice/migrate-confluence:latest \
  compose \
  --src=/data/workspace \
  --dest=/data/workspace
```

Each step prints its progress. A step ends without an error message when it
worked. The `--src` of `convert` and `compose` is the workspace, not the input
folder.

What happened:

1. `analyze` read your export and stored what it found in the workspace.
2. `extract` worked out the future wiki titles for all pages and attachments.
3. `convert` turned the Confluence pages into wikitext.
4. `compose` packed the wikitext into XML files that MediaWiki can import.

## 3. Look at the result

The result is in `/tmp/confluence/workspace/result`:

```bash
ls /tmp/confluence/workspace/result
```

You see the file `manifest.json`, the folder `_config` (with the list of migrated
users) and one folder per target wiki. Without further configuration, all
spaces go into one wiki, and its folder is called `w`. Inside that folder:

* `<namespace>/pages.xml` is an import file with your pages.
* `categories.xml` is an import file with the category pages of the whole wiki.
* `wikiimport.sh` is the script that imports all of this into a wiki.

This is the default layout. If you set `use-content-install-package`, the files are
arranged differently, see [Configuration](./configuration.md#use-content-install-package).

Open one import file in a text editor. You find your page titles and the
converted wikitext. See [Structure of the result](./composer_output_structure.md)
for a description of every file.

## 4. Check what went wrong

Open `workspace/result/<wiki-name>/<namespace>/log/skipped_pages.log`. It
lists pages that the tool could not migrate. For a small, simple space this
file should be empty or missing.

## Start over

If you run the steps again, delete the workspace first, otherwise old and new
data mix:

```bash
rm -r /tmp/confluence/workspace
mkdir /tmp/confluence/workspace
```

## Where to go from here

* Put the result into a wiki: [Importing the result](./how_to_import_the_result.md).
* Change how the tool works, e.g. which wiki a space ends up in:
  [Configuration](./configuration.md).
* Check the quality of your migration:
  [Evaluating the migration](./how_to_evaluate_the_result.md).
* Add your own code: [Tutorial: Add a category to every page](./tutorial_add_category_with_a_hook.md).
