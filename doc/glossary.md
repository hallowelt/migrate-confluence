# Glossary

The documentation uses the following terms with exactly these meanings.

## Confluence side

**Space**
: A Confluence space. Pages, blog posts and attachments belong to a space.

**Space key**
: The short identifier of a space, e.g. `PROD`.

**Export**
: The XML export you download from Confluence, one ZIP file per space.

**Input folder**
: The folder with the unpacked exports. You pass it to the first two steps.

## Tool side

**Step**
: One of the four commands `analyze`, `extract`, `convert` and `compose`.
  They run in this order.

**Workspace**
: The folder where the tool keeps its working data between the steps. It
  contains the database `workspace.sqlite`.

**Result**
: The folder `workspace/result`. It contains everything you import into your
  wiki.

**Profile**
: The kind of target wiki the result is made for, either `bluespice-galaxy` or
  `mediawiki`. See [Output profiles](./output_profiles.md).

**Configuration file**
: The optional YAML file you pass with `--config` to change how the tool
  works. See [Configuration](./configuration.md).

**Hook**
: A place where you can plug in your own PHP code to change what the tool does.
  See [Fine-tuning the output with hooks](./how_to_use_hooks.md).

**Hook file**
: The PHP file with your hook code, referenced in the configuration file.

## Wiki side

**Wiki**
: One wiki instance with its own content, users and settings. A single
  MediaWiki installation can serve several wikis (as BlueSpice Galaxy does).
  In the wikis CSV file, a wiki is identified by its wiki name.

**Wiki name**
: A label you choose for a wiki. It names the folder in the result and is part
  of the interwiki prefix. It is not necessarily the name shown in the wiki.

**Namespace**
: A MediaWiki namespace inside a wiki. Pages of a space are placed in one
  namespace. The main namespace (`NS_MAIN`) has an empty name.

**Root page**
: An optional page under which all pages of a space are nested as subpages.

**Import file**
: An XML file in the result that MediaWiki can import with `importDump.php`.

**Wikis CSV file**
: The optional file that assigns each space to a wiki, a namespace and a root
  page. See [Configuration](./configuration.md#wikis-config-csv-file---wikis).
