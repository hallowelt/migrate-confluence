<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DirectoryIterator;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use SplFileInfo;

class PostprocessorFactory {

	private const POSTPROCESSOR_ORDER = [
		'RestoreExcerptIncludeMacro',
		'FixLineBreakInHeadings',
		'NestedHeadings',
		'FixEmptyListItemWrapper',
		'FixMultilineTemplate',
		'EscapePipesInTemplateBody',
		'FixTableCellValign',
		'FixMultilineTable',
		'RemoveEmptyTextFormatting',
		'RemoveMultipleLinebreaks',
		'AddDisplayTitle',
	];

	/**
	 * Discovers postprocessors for the active converter profile.
	 *
	 * @return IPostprocessor[]
	 */
	public function getPostprocessors(
		ConversionContext $context,
		DBConversionDataLookup $dataLookup
	): array {
		$classes = $this->mergeProcessorClasses(
			$this->getCommonProcessorClasses(),
			$this->getProfileProcessorClasses( $this->getProfilePostprocessorDirectory() )
		);
		$classes = $this->orderProcessorClasses( $classes );

		return array_map(
			fn ( ReflectionClass $processorClass ): IPostprocessor =>
				$this->createPostprocessor( $processorClass, $context, $dataLookup ),
			array_values( $classes )
		);
	}

	/** Returns the profile postprocessor directory relative to Converter/Postprocessor. */
	protected function getProfilePostprocessorDirectory(): ?string {
		return null;
	}

	/**
	 * Finds instantiable common postprocessors in the root Postprocessor directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getCommonProcessorClasses(): array {
		$directory = __DIR__ . '/Postprocessor';
		$namespace = 'HalloWelt\\MigrateConfluence\\Converter\\Postprocessor\\';
		return $this->getProcessorClassesFromDirectory( $directory, $namespace, false );
	}

	/**
	 * Discovers profile postprocessors from an optional directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProfileProcessorClasses( ?string $profileDirectory ): array {
		if ( $profileDirectory === null ) {
			return [];
		}

		$profileNamespace = str_replace( '/', '\\', $profileDirectory );
		$directory = __DIR__ . '/Postprocessor/' . str_replace( '/', DIRECTORY_SEPARATOR, $profileDirectory );
		$namespace = "HalloWelt\\MigrateConfluence\\Converter\\Postprocessor\\$profileNamespace\\";

		return $this->getProcessorClassesFromDirectory( $directory, $namespace, true );
	}

	/**
	 * Finds instantiable postprocessors in a directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProcessorClassesFromDirectory(
		string $directory,
		string $namespace,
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
			if (
				$processorClass->isInstantiable()
				&& $processorClass->implementsInterface( IPostprocessor::class )
				&& !$processorClass->implementsInterface( ISkipAutoloadPostprocessor::class )
			) {
				$processorClasses[] = $processorClass;
			}
		}

		return $processorClasses;
	}

	/**
	 * Merges profile postprocessors over common postprocessors by short class name.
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
	 * Indexes postprocessors by short class name.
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
					"Multiple $source postprocessors found for class '$shortName': "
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
	 * @return ReflectionClass[]
	 */
	private function orderProcessorClasses( array $processorClasses ): array {
		$ordered = [];
		foreach ( self::POSTPROCESSOR_ORDER as $shortName ) {
			if ( isset( $processorClasses[$shortName] ) ) {
				$ordered[$shortName] = $processorClasses[$shortName];
				unset( $processorClasses[$shortName] );
			}
		}
		ksort( $processorClasses, SORT_STRING );

		return $ordered + $processorClasses;
	}

	/** Constructs postprocessors that accept no arguments or one supported conversion dependency. */
	private function createPostprocessor(
		ReflectionClass $processorClass,
		ConversionContext $context,
		DBConversionDataLookup $dataLookup
	): IPostprocessor {
		$constructor = $processorClass->getConstructor();
		if ( $constructor === null || $constructor->getNumberOfRequiredParameters() === 0 ) {
			return $processorClass->newInstance();
		}

		$parameters = $constructor->getParameters();
		$type = $parameters[0]->getType() ?? null;
		if ( count( $parameters ) === 1 && $type instanceof ReflectionNamedType ) {
			if ( $type->getName() === ConversionContext::class ) {
				return $processorClass->newInstance( $context );
			}
			if ( $type->getName() === DBConversionDataLookup::class ) {
				return $processorClass->newInstance( $dataLookup );
			}
		}

		throw new LogicException(
			"Cannot construct postprocessor {$processorClass->getName()} from conversion dependencies."
		);
	}
}
