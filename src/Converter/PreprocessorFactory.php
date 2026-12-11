<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DirectoryIterator;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use SplFileInfo;

class PreprocessorFactory {

	private const HTML_PREPROCESSOR_ORDER = [
		'CDATAClosingFixer',
	];

	private const DOM_PREPROCESSOR_ORDER = [
		'EscapeWikiMarkup',
		'ProtectBareUrls',
		'SanitizeLinkContent',
		'HoistMacroFromHeading',
		'Table',
	];

	/**
	 * Discovers HTML preprocessors for the active converter profile.
	 *
	 * @return IHtmlPreprocessor[]
	 */
	public function getHtmlPreprocessors( ConversionContext $context ): array {
		$classes = $this->mergeProcessorClasses(
			$this->getCommonProcessorClasses( 'HTML', IHtmlPreprocessor::class ),
			$this->getProfileProcessorClasses( $this->getProfileHtmlPreprocessorDirectory(), IHtmlPreprocessor::class )
		);
		$classes = $this->orderProcessorClasses( $classes, self::HTML_PREPROCESSOR_ORDER );

		return array_map(
			fn ( ReflectionClass $processorClass ): IHtmlPreprocessor =>
				$this->createPreprocessor( $processorClass, $context ),
			array_values( $classes )
		);
	}

	/**
	 * Discovers DOM preprocessors for the active converter profile.
	 *
	 * @return IDomPreprocessor[]
	 */
	public function getDomPreprocessors( ConversionContext $context ): array {
		$classes = $this->mergeProcessorClasses(
			$this->getCommonProcessorClasses( 'DOM', IDomPreprocessor::class ),
			$this->getProfileProcessorClasses( $this->getProfileDomPreprocessorDirectory(), IDomPreprocessor::class )
		);
		$classes = $this->orderProcessorClasses( $classes, self::DOM_PREPROCESSOR_ORDER );

		return array_map(
			fn ( ReflectionClass $processorClass ): IDomPreprocessor =>
				$this->createPreprocessor( $processorClass, $context ),
			array_values( $classes )
		);
	}

	/** Returns the profile HTML preprocessor directory relative to Converter/Preprocessor. */
	protected function getProfileHtmlPreprocessorDirectory(): ?string {
		return null;
	}

	/** Returns the profile DOM preprocessor directory relative to Converter/Preprocessor. */
	protected function getProfileDomPreprocessorDirectory(): ?string {
		return null;
	}

	/**
	 * Finds instantiable preprocessors in a common stage directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getCommonProcessorClasses( string $stage, string $interface ): array {
		$directory = __DIR__ . "/Preprocessor/$stage";
		$namespace = "HalloWelt\\MigrateConfluence\\Converter\\Preprocessor\\$stage\\";
		return $this->getProcessorClassesFromDirectory( $directory, $namespace, $interface, false );
	}

	/**
	 * Discovers profile preprocessors from an optional directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProfileProcessorClasses( ?string $profileDirectory, string $interface ): array {
		if ( $profileDirectory === null ) {
			return [];
		}

		$profileNamespace = str_replace( '/', '\\', $profileDirectory );
		$directory = __DIR__ . '/Preprocessor/' . str_replace( '/', DIRECTORY_SEPARATOR, $profileDirectory );
		$namespace = "HalloWelt\\MigrateConfluence\\Converter\\Preprocessor\\$profileNamespace\\";

		return $this->getProcessorClassesFromDirectory( $directory, $namespace, $interface, true );
	}

	/**
	 * Finds instantiable preprocessors in a directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProcessorClassesFromDirectory(
		string $directory,
		string $namespace,
		string $interface,
		bool $recursive
	): array {
		if ( !is_dir( $directory ) ) {
			return [];
		}

		$processorFiles = [];
		$files = $recursive
			? new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS )
			)
			: new DirectoryIterator( $directory );
		foreach ( $files as $file ) {
			if ( $file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php' ) {
				$processorFiles[] = $file->getPathname();
			}
		}
		sort( $processorFiles, SORT_STRING );

		$processorClasses = [];
		foreach ( $processorFiles as $processorFile ) {
			$relativePath = substr( $processorFile, strlen( $directory ) + 1 );
			$className = $namespace . substr(
				str_replace( DIRECTORY_SEPARATOR, '\\', $relativePath ),
				0,
				-4
			);
			if ( !class_exists( $className ) ) {
				continue;
			}

			$processorClass = new ReflectionClass( $className );
			if ( $processorClass->isInstantiable() && $processorClass->implementsInterface( $interface ) ) {
				$processorClasses[] = $processorClass;
			}
		}

		return $processorClasses;
	}

	/**
	 * Merges profile preprocessors over common preprocessors by short class name.
	 *
	 * @param ReflectionClass[] $commonProcessorClasses
	 * @param ReflectionClass[] $profileProcessorClasses
	 * @return ReflectionClass[]
	 */
	private function mergeProcessorClasses( array $commonProcessorClasses, array $profileProcessorClasses ): array {
		$commonProcessors = $this->indexProcessorClasses( $commonProcessorClasses, 'common' );
		$profileProcessors = $this->indexProcessorClasses( $profileProcessorClasses, 'profile' );

		return array_replace( $commonProcessors, $profileProcessors );
	}

	/**
	 * Indexes preprocessors by short class name.
	 *
	 * @param ReflectionClass[] $processorClasses
	 * @return ReflectionClass[]
	 */
	private function indexProcessorClasses( array $processorClasses, string $source ): array {
		$processors = [];
		foreach ( $processorClasses as $processorClass ) {
			$shortName = $processorClass->getShortName();
			if ( isset( $processors[$shortName] ) ) {
				throw new LogicException(
					"Multiple $source preprocessors found for class '$shortName': "
					. $processors[$shortName]->getName() . ' and ' . $processorClass->getName() . '.'
				);
			}

			$processors[$shortName] = $processorClass;
		}

		return $processors;
	}

	/**
	 * Applies the established execution order, keeping additional processors in alphabetical order afterward.
	 *
	 * @param ReflectionClass[] $processorClasses
	 * @param string[] $processorOrder
	 * @return ReflectionClass[]
	 */
	private function orderProcessorClasses( array $processorClasses, array $processorOrder ): array {
		$ordered = [];
		foreach ( $processorOrder as $shortName ) {
			if ( isset( $processorClasses[$shortName] ) ) {
				$ordered[$shortName] = $processorClasses[$shortName];
				unset( $processorClasses[$shortName] );
			}
		}
		ksort( $processorClasses, SORT_STRING );

		return $ordered + $processorClasses;
	}

	/** Constructs preprocessors that accept no arguments or a conversion context. */
	private function createPreprocessor(
		ReflectionClass $processorClass,
		ConversionContext $context
	): IHtmlPreprocessor|IDomPreprocessor {
		$constructor = $processorClass->getConstructor();
		if ( $constructor === null || $constructor->getNumberOfRequiredParameters() === 0 ) {
			return $processorClass->newInstance();
		}

		$parameters = $constructor->getParameters();
		$type = $parameters[0]->getType() ?? null;
		if (
			count( $parameters ) === 1
			&& $type instanceof ReflectionNamedType
			&& $type->getName() === ConversionContext::class
		) {
			return $processorClass->newInstance( $context );
		}

		throw new LogicException(
			"Cannot construct preprocessor {$processorClass->getName()} from a ConversionContext."
		);
	}
}
