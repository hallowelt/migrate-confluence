<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Composer\OutputPaths;

/**
 * Generates the package-level script for importing content-install output.
 *
 * ConfluenceComposer uses this after wiki output is finalized, when content-install
 * package mode is enabled and at least one target wiki has output. The generated script
 * requires --wiki-root to locate the target MediaWiki installation.
 */
trait ContentInstallPackageImportTrait {

	/**
	 * Writes a script that configures namespaces, imports the package, and rebuilds target wikis.
	 *
	 * @param string[] $wikiNames
	 */
	private function writeContentInstallPackageImportScript( array $wikiNames ): void {
		$commands = [ '#!/usr/bin/env bash', 'set -euo pipefail', '' ];
		$isSingleMainWiki = count( $wikiNames ) === 1 && $wikiNames[0] === 'w';
		$namespaceConfigPath = '$script_dir/' . OutputPaths::WIKIS_DIRECTORY . '/${wiki_name}/'
			. OutputPaths::CONFIG_DIRECTORY . '/' . OutputPaths::NAMESPACES_FILE;

		$commands[] = 'wiki_root=';
		$commands[] = 'dry_run=false';
		$commands[] = 'while [ "$#" -gt 0 ]; do';
		$commands[] = "\tcase \"\$1\" in";
		$commands[] = "\t\t--wiki-root=*) wiki_root=\"\${1#*=}\" ;;";
		$commands[] = "\t\t--dry-run) dry_run=true ;;";
		$commands[] = "\t\t--wiki-root)";
		$commands[] = "\t\t\tif [ \"\$#\" -lt 2 ]; then";
		$commands[] = "\t\t\t\techo 'Missing value for --wiki-root' >&2";
		$commands[] = "\t\t\t\texit 2";
		$commands[] = "\t\t\tfi";
		$commands[] = "\t\t\tshift";
		$commands[] = "\t\t\twiki_root=\"\$1\"";
		$commands[] = "\t\t\t;;";
		$commands[] = "\t\t*) echo \"Unknown option: \$1\" >&2; exit 2 ;;";
		$commands[] = "\tesac";
		$commands[] = "\tshift";
		$commands[] = 'done';
		$commands[] = 'if [ -z "$wiki_root" ] || [ ! -f "$wiki_root/maintenance/rebuildall.php" ]; then';
		$commands[] = "\techo 'Usage: $0 --wiki-root=PATH [--dry-run] (MediaWiki installation root)' >&2";
		$commands[] = "\texit 2";
		$commands[] = 'fi';
		$commands[] = 'wiki_root="$(cd -- "$wiki_root" && pwd)"';
		$commands[] = 'script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"';
		$commands[] = 'cd -- "$wiki_root"';
		$commands[] = '';
		$commands[] = '# Encode wiki names so they remain data rather than shell syntax.';
		$commands[] = 'wiki_names_base64=(';
		foreach ( $wikiNames as $wikiName ) {
			$commands[] = "\t'" . base64_encode( $wikiName ) . "'";
		}
		$commands[] = ')';
		$commands[] = 'decode_wiki_name() {';
		$commands[] = "\tlocal decoded";
		$commands[] = "\tdecoded=\"\$(printf '%s' \"\$1\" | base64 -d; printf '.')\"";
		$commands[] = "\tREPLY=\"\${decoded%.}\"";
		$commands[] = '}';
		$commands[] = '';

		$commands[] = 'if [ "$dry_run" = true ]; then';
		$commands[] = "\techo 'Dry run: no changes will be made.'";
		if ( !$isSingleMainWiki ) {
			$commands[] = "\tif [ \"\${INTERNAL_ENABLE_FARM:-false}\" != \"true\" ]; then";
			$commands[] = "\t\techo 'This package requires a farm-enabled image.' >&2";
			$commands[] = "\t\texit 1";
			$commands[] = "\tfi";
		}
		$commands[] = "\tfor wiki_name_base64 in \"\${wiki_names_base64[@]}\"; do";
		$commands[] = "\t\tdecode_wiki_name \"\$wiki_name_base64\"";
		$commands[] = "\t\twiki_name=\$REPLY";
		if ( !$isSingleMainWiki ) {
			$commands[] = "\t\tprintf 'Would create the farm wiki if missing: %s\\n' \"\$wiki_name\"";
		}
		$commands[] = "\t\tif [ -f \"$namespaceConfigPath\" ]; then";
		$commands[] = "\t\t\tprintf 'Would configure namespaces for wiki: %s\\n' \"\$wiki_name\"";
		$commands[] = "\t\tfi";
		$commands[] = "\tdone";
		$importPath = $isSingleMainWiki ? '$script_dir/' . OutputPaths::WIKIS_DIRECTORY . '/w' : '$script_dir';
		$commands[] = "\tprintf 'Would import contents from: %s\\n' \"$importPath\"";
		$commands[] = "\tfor wiki_name_base64 in \"\${wiki_names_base64[@]}\"; do";
		$commands[] = "\t\tdecode_wiki_name \"\$wiki_name_base64\"";
		$commands[] = "\t\tprintf 'Would rebuild wiki: %s\\n' \"\$REPLY\"";
		$commands[] = "\tdone";
		$commands[] = "\texit 0";
		$commands[] = 'fi';
		$commands[] = '';

		if ( !$isSingleMainWiki ) {
			$commands[] = 'if [ "${INTERNAL_ENABLE_FARM:-false}" != "true" ]; then';
			$commands[] = "\techo 'A farm is required to import this multi-wiki package.' >&2";
			$commands[] = "\texit 1";
			$commands[] = 'fi';
			$commands[] = '';
			$commands[] = 'wiki_exists() {';
			$commands[] = "\tlocal instances";
			$commands[] = "\tif ! instances=\"\$(run-maintenance BlueSpiceWikiFarm:ListInstances)\"; then";
			$commands[] = "\t\techo 'Failed to list farm wikis.' >&2";
			$commands[] = "\t\texit 1";
			$commands[] = "\tfi";
			$commands[] = "\tgrep -qxF \"> \$1\" <<<\"\$instances\"";
			$commands[] = '}';
			$commands[] = 'for wiki_name_base64 in "${wiki_names_base64[@]}"; do';
			$commands[] = "\tdecode_wiki_name \"\$wiki_name_base64\"";
			$commands[] = "\twiki_name=\$REPLY";
			$commands[] = "\tif ! wiki_exists \"\$wiki_name\"; then";
			$commands[] = "\t\trun-maintenance BlueSpiceWikiFarm:CreateInstance --sync"
				. ' --path="$wiki_name" --display-name="$wiki_name"'
				. ' --user="${WIKI_INITIAL_ADMIN_USER:-Admin}"';
			$commands[] = "\tfi";
			$commands[] = 'done';
			$commands[] = '';
		}

		$commands[] = 'for wiki_name_base64 in "${wiki_names_base64[@]}"; do';
		$commands[] = "\tdecode_wiki_name \"\$wiki_name_base64\"";
		$commands[] = "\twiki_name=\$REPLY";
		$commands[] = "\tif [ -f \"$namespaceConfigPath\" ]; then";
		$commands[] = "\t\tphp \"\$wiki_root/extensions/BlueSpiceNamespaceManager/maintenance/"
			. 'ImportNamespaces.php" --json "' . $namespaceConfigPath . '"'
			. ( $isSingleMainWiki ? '' : ' --sfr="$wiki_name"' );
		$commands[] = "\tfi";
		$commands[] = 'done';

		$commands[] = 'import-contents "' . $importPath . '"';
		$commands[] = 'for wiki_name_base64 in "${wiki_names_base64[@]}"; do';
		$commands[] = "\tdecode_wiki_name \"\$wiki_name_base64\"";
		$commands[] = "\twiki_name=\$REPLY";
		$command = "\tphp \"\$wiki_root/maintenance/rebuildall.php\"";
		if ( !$isSingleMainWiki ) {
			$command .= ' --sfr="$wiki_name"';
		}
		$commands[] = $command;
		$commands[] = 'done';

		$scriptPath = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY . '/' . OutputPaths::PACKAGE_IMPORT_SCRIPT;
		$script = implode( "\n", $commands ) . "\n";
		if ( file_put_contents( $scriptPath, $script ) === false ) {
			throw new \RuntimeException( "Failed to write content-install package script: $scriptPath" );
		}
		if ( !chmod( $scriptPath, 0755 ) ) {
			throw new \RuntimeException( "Failed to make content-install package script executable: $scriptPath" );
		}
	}
}
