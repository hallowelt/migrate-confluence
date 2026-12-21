# Coding Rules for Converter Component

The Converter transforms Confluence Storage XML content into MediaWiki WikiText format. It processes DOM documents through processors, preprocessors, and postprocessors.

## 1. Processor Pattern

Converter processors handle transformation of specific Confluence elements or macros.

### File Naming & Location
- **Macro Processors**: `src/Converter/Processor/{MacroName}Macro.php`
  - Examples: `CodeMacro.php`, `TocMacro.php`, `Panel.php`
- **Content Processors**: `src/Converter/Processor/{ElementType}.php`
  - Examples: `Image.php`, `PageLink.php`, `UserLink.php`, `Emoticon.php`
- **Base Classes**: `src/Converter/Processor/{BaseType}Base.php`
  - Examples: `MacroProcessorBase.php`, `StructuredMacroProcessorBase.php`, `LinkProcessorBase.php`

### Class Convention
- Implements: `IProcessor`
- Extends: One of the base classes (`MacroProcessorBase`, `StructuredMacroProcessorBase`, `LinkProcessorBase`)
- Namespace: `HalloWelt\MigrateConfluence\Converter\Processor`
- Method to implement: `process( DOMDocument $dom ): void`
  - Searches for target elements/macros in the DOM
  - Transforms them using DOM manipulation

### Pattern Specifics
- For macro processors: set the constant `MACRO_NAME` to specify target macro name
- Use DOM manipulation to locate elements via `getElementsByTagName()`, `getElementsByClassName()`, etc.
- Replace or modify DOM nodes in place
- Handle parameters from `ac:parameter` attributes (Confluence format)

Recursive macro conversion handles both `ac:macro` and `ac:structured-macro`, processing
children before their parents. Individual processors may support only one element type.

### Excerpt Naming

In the BlueSpice Galaxy profile, unnamed excerpts and table excerpts receive unique
`excerpt-N` names per page, avoiding explicitly named excerpts. Names are assigned
before recursive conversion so unnamed excerpt-includes can resolve the same names.

## 2. Preprocessor Pattern

Preprocessors prepare the HTML/DOM **before** macro conversion to fix structural issues.

### File Naming & Location
- HTML Preprocessors: `src/Converter/Preprocessor/html/{Name}.php`
  - Example: `CDATAClosingFixer.php`
- DOM Preprocessors: `src/Converter/Preprocessor/dom/{Name}.php`
  - Examples: `HoistMacroFromHeading.php`, `SanitizeLinkContent.php`, `Table.php`

### Class Convention
- Implements: `IHtmlPreprocessor` or `IDomPreprocessor`
- Namespace: `HalloWelt\MigrateConfluence\Converter\Preprocessor\{html|dom}`
- Method to implement:
  - `IHtmlPreprocessor`: `process( string $html ): string`
  - `IDomPreprocessor`: `process( DOMDocument $dom ): void`

## 3. Postprocessor Pattern

Postprocessors fix content **after** macro conversion and PANDOC HTML-to-WikiText transformation.

### File Naming & Location
- Location: `src/Converter/Postprocessor/{Fix|Operation}.php`
- Examples: `FixLineBreakInHeadings.php`, `FixMultilineTable.php`, `NestedHeadings.php`
- Use `Fix` prefix for bug fixes, descriptive name for enhancements

### Class Convention
- Implements: `IPostprocessor`
- Namespace: `HalloWelt\MigrateConfluence\Converter\Postprocessor`
- Method to implement: `process( string $output ): string`
  - Takes WikiText string as input
  - Returns modified WikiText string
  - Use regex or string manipulation for text-level changes

### Usage Pattern
- Applied in sequence after HTML-to-WikiText conversion
- Each postprocessor should handle one specific concern
- Can be disabled/reordered via configuration

## 4. Processor Factories

Common macro processors are discovered by `ProcessorFactory`. Each converter profile supplies its own
factory, which adds profile-specific macro processors to the discovered map by `MACRO_NAME`. A profile
processor with an existing name overrides the common processor; a new name adds a handler.
Profile macro processors are discovered under `Processor/{Profile}/Macro`; processors implementing
`ISkipAutoloadProcessor` or lacking a valid `MACRO_NAME` are excluded. Discovered processors must accept
either no constructor arguments or a single `ConversionContext`.
Profile AC and HTML processors are discovered under `Processor/{Profile}/AC` and
`Processor/{Profile}/HTML`. They override common processors with the same short class name; skipped
processors are excluded, and new profile processors are added to the relevant stage.

Common AC and HTML processors are discovered separately and continue to run in their established stages.
Preprocessors and postprocessors are discovered by their profile factories. Preprocessors under
`Preprocessor/{HTML|DOM}` and postprocessors under `Postprocessor` are common; profile processors are
discovered in the matching profile directories and override common classes with the same short name.
Factories preserve the established execution order, then run additional discovered processors in
alphabetical order. Preprocessors accept no arguments or a `ConversionContext`; postprocessors accept no
arguments, a `ConversionContext`, or a `DBConversionDataLookup`. Processors that must only be invoked
manually implement `ISkipAutoloadPostprocessor`.

HTML preprocessing runs before DOM preprocessing, and postprocessors remain ordered so earlier fixes enable
later ones.

### HTML Preservation Processors

Processors in `Processor/Common/AC` are discovered separately and run in their established order after `InlineCommentMarker`, which must remain the first processor. `AdfExtensionGeneric` is excluded from discovery and runs last in `ConfluenceConverterBase::runMacroProcessors()`, after macro conversion.

`ImgHtml` is in `Processor/Common/HTML` but implements `ISkipAutoloadProcessor`; it runs manually after recursive macro conversion because macros such as `Img` produce the raw `<img>` nodes it handles. `PreserveTimeTag` and `PreservePStyleTag` are discovered separately and run after `runMacroProcessors()` but before Pandoc. This lets them protect markup produced by macro processors and `AdfExtensionGeneric` as well as markup from the input.

## 5. DOM Processing Best Practices

- Use `DOMXPath` for complex queries instead of `getElementsByTagName()`
- Always iterate over a copy of the NodeList before modifying:
  ```php
  $nodes = [];
  foreach ($dom->getElementsByTagName('macro') as $node) {
      $nodes[] = $node;
  }
  foreach ($nodes as $node) {
      // Safe to modify DOM here
  }
  ```
- Replace nodes using `appendChild()` and `removeChild()`
- Set attributes with `setAttribute()`, get with `getAttribute()`
- Create new elements with `createElement()`

## 6. Naming Conventions Summary

| Type | Location | Pattern | Example |
|------|----------|---------|---------|
| Macro Processor | `Processor/` | `{MacroName}Macro.php` | `CodeMacro.php` |
| Content Processor | `Processor/` | `{ElementType}.php` | `Image.php` |
| Processor Base | `Processor/` | `{Type}ProcessorBase.php` | `MacroProcessorBase.php` |
| HTML Preprocessor | `Preprocessor/html/` | `{Name}.php` | `CDATAClosingFixer.php` |
| DOM Preprocessor | `Preprocessor/dom/` | `{Name}.php` | `Table.php` |
| Postprocessor | `Postprocessor/` | `{Fix\|Operation}.php` | `FixLineBreakInHeadings.php` |

## 6. Using default pages and default files (e.g. wiki templates)

Only registered default pages and default files will be added to the output data.

- register the default pages for the space `registerDefaultPage( int $spaceId, string $defaultPageName, string $defaultPageNamespace = 'Template' )`
- register the default files for the space `registerDefaultFile( int $spaceId, string $defaultFileName )`
