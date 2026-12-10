# Tutorial: Your First Migration

In this tutorial you migrate one small Confluence space and look at the
result. You will not import anything into a wiki yet. At the end you know what
the tool does and what its result looks like.

This takes about 20 minutes. If you want to know more about a step, the
[glossary](./glossary.md) explains the terms and the [usage guide](./usage.md)
has the details.

## What you need

* [Docker](https://docs.docker.com/get-docker/) on your computer.
* Access to a Confluence space. Choose a **small** one with only a handful of
  pages, so that everything runs in seconds.

## 1. Export the space

Export your space as XML and unpack it to `/tmp/confluence/input`:

```bash
mkdir -p /tmp/confluence/input
cd /tmp/confluence
unzip Confluence-export.zip -d input
```

If you are unsure how to get the export, follow
[Exporting spaces from Confluence](./how_to_export_confluence_spaces.md).

Check that the input folder contains the file `entities.xml`:

```bash
ls /tmp/confluence/input
```

## 2. Run the four steps

Create the workspace and run the four steps one after the other. Always start
them from `/tmp/confluence`:

```bash
cd /tmp/confluence
mkdir workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v $(pwd):/data \
  bluespice/migrate-confluence:latest \
  analyze \
  --src=/data/input \
  --dest=/data/workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v $(pwd):/data \
  bluespice/migrate-confluence:latest \
  extract \
  --src=/data/input \
  --dest=/data/workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v $(pwd):/data \
  bluespice/migrate-confluence:latest \
  convert \
  --src=/data/workspace \
  --dest=/data/workspace

docker run --rm \
  --user "$(id -u):$(id -g)" \
  -v $(pwd):/data \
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

You see one folder per wiki. Open it and look around:

* One folder per namespace. Its file `pages.xml` contains your pages as an
  import file.
* `categories.xml` contains the category pages.
* `wikiimport.sh` is the script that imports all of this into a wiki.

Open one import file in a text editor. You find your page titles and the
converted wikitext. See [Structure of the result](./composer_output_structure.md)
for a description of every file.

## 4. Check what went wrong

Open the folder `log/` inside the namespace folder. The file `skipped_pages.log`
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
