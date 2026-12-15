<?php

namespace HalloWelt\MigrateConfluence\Converter;

use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;
use SplFileInfo;

class ProcessorFactory {

	private const AC_PROCESSOR_ORDER = [
		'Layout',
		'LayoutSection',
		'LayoutCell',
		'Placeholder',
		'Emoticon',
		'Image',
		'AttachmentLink',
		'AnchorLink',
		'PageLink',
		'UserLink',
	];

	/**
	 * Discovers common macro processors and merges profile-specific overrides.
	 *
	 * @return array<string, IProcessor>
	 */
	public function getProcessorsForMacro( ConversionContext $context ): array {
		$processors = [];
		foreach ( $this->getProcessorClasses( 'Macro' ) as $processorClass ) {
			if (
				$processorClass->implementsInterface( ISkipAutoloadProcessor::class )
				|| !$processorClass->hasConstant( 'MACRO_NAME' )
			) {
				continue;
			}

			$macroName = $processorClass->getConstant( 'MACRO_NAME' );
			if ( !is_string( $macroName ) || $macroName === '' ) {
				continue;
			}
			if ( isset( $processors[$macroName] ) ) {
				throw new LogicException(
					"Multiple common processors found for macro '$macroName': "
					. get_class( $processors[$macroName] ) . " and {$processorClass->getName()}."
				);
			}

			$processors[$macroName] = $this->createProcessor( $processorClass, $context );
		}

		$profileProcessors = [];
		foreach ( $this->getProfileMacroProcessors( $context ) as $processor ) {
			$macroName = $this->getMacroNameForProfileProcessor( $processor );
			if ( isset( $profileProcessors[$macroName] ) ) {
				throw new LogicException(
					"Multiple profile processors found for macro '$macroName': "
					. get_class( $profileProcessors[$macroName] ) . ' and ' . get_class( $processor ) . '.'
				);
			}

			$profileProcessors[$macroName] = $processor;
			$processors[$macroName] = $processor;
		}

		return $processors;
	}

	/**
	 * Returns macro processors specific to a converter profile.
	 *
	 * @return IProcessor[]
	 */
	protected function getProfileMacroProcessors( ConversionContext $context ): array {
		$processors = [];
		$processorClasses = $this->getProfileProcessorClasses( $this->getProfileMacroProcessorDirectory() );
		foreach ( $processorClasses as $processorClass ) {
			if (
				$processorClass->implementsInterface( ISkipAutoloadProcessor::class )
				|| !$processorClass->hasConstant( 'MACRO_NAME' )
			) {
				continue;
			}

			$macroName = $processorClass->getConstant( 'MACRO_NAME' );
			if ( !is_string( $macroName ) || $macroName === '' ) {
				continue;
			}

			$processors[] = $this->createProcessor( $processorClass, $context );
		}

		return $processors;
	}

	/**
	 * Returns the profile processor directory relative to Converter/Processor.
	 */
	protected function getProfileMacroProcessorDirectory(): ?string {
		return null;
	}

	/** Returns the profile AC processor directory relative to Converter/Processor. */
	protected function getProfileAcProcessorDirectory(): ?string {
		return null;
	}

	/** Returns the profile HTML processor directory relative to Converter/Processor. */
	protected function getProfileHtmlProcessorDirectory(): ?string {
		return null;
	}

	/**
	 * Discovers common AC processors in their established processing order.
	 *
	 * @return IProcessor[]
	 */
	public function getProcessorsForAC( ConversionContext $context ): array {
		$processorClasses = $this->mergeProcessorClasses(
			$this->getProcessorClasses( 'AC' ),
			$this->getProfileProcessorClasses( $this->getProfileAcProcessorDirectory() ),
			'AC'
		);
		$processorOrder = array_flip( self::AC_PROCESSOR_ORDER );
		usort(
			$processorClasses,
			static function ( ReflectionClass $first, ReflectionClass $second ) use ( $processorOrder ): int {
				$firstOrder = $processorOrder[$first->getShortName()] ?? PHP_INT_MAX;
				$secondOrder = $processorOrder[$second->getShortName()] ?? PHP_INT_MAX;

				return $firstOrder <=> $secondOrder ?: strcmp( $first->getName(), $second->getName() );
			}
		);

		$processors = [];
		foreach ( $processorClasses as $processorClass ) {
			$processors[] = $this->createProcessor( $processorClass, $context );
		}

		return $processors;
	}

	/**
	 * Discovers processors that preserve HTML for Pandoc.
	 *
	 * @return IProcessor[]
	 */
	public function getProcessorsForHTML( ConversionContext $context ): array {
		$processorClasses = $this->mergeProcessorClasses(
			$this->getProcessorClasses( 'HTML' ),
			$this->getProfileProcessorClasses( $this->getProfileHtmlProcessorDirectory() ),
			'HTML'
		);
		$processors = [];
		foreach ( $processorClasses as $processorClass ) {
			$processors[] = $this->createProcessor( $processorClass, $context );
		}

		return $processors;
	}

	/**
	 * Finds instantiable processors in a common processor directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProcessorClasses( string $type ): array {
		$processorDirectory = __DIR__ . "/Processor/Common/$type";
		$namespace = "HalloWelt\\MigrateConfluence\\Converter\\Processor\\Common\\$type\\";

		return $this->getProcessorClassesFromDirectory( $processorDirectory, $namespace );
	}

	/**
	 * Discovers profile processors from an optional directory.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProfileProcessorClasses( ?string $profileDirectory ): array {
		if ( $profileDirectory === null ) {
			return [];
		}

		$profileNamespace = str_replace( '/', '\\', $profileDirectory );
		$processorDirectory = __DIR__ . '/Processor/'
			. str_replace( '/', DIRECTORY_SEPARATOR, $profileDirectory );
		if ( !is_dir( $processorDirectory ) ) {
			return [];
		}

		$namespace = "HalloWelt\\MigrateConfluence\\Converter\\Processor\\$profileNamespace\\";
		return $this->getProcessorClassesFromDirectory( $processorDirectory, $namespace );
	}

	/**
	 * Merges profile processors into common processors by their short class names.
	 *
	 * @param ReflectionClass[] $commonProcessorClasses
	 * @param ReflectionClass[] $profileProcessorClasses
	 * @return ReflectionClass[]
	 */
	private function mergeProcessorClasses(
		array $commonProcessorClasses,
		array $profileProcessorClasses,
		string $processorType
	): array {
		$commonProcessors = $this->indexProcessorClasses( $commonProcessorClasses, 'common', $processorType );
		$profileProcessors = $this->indexProcessorClasses( $profileProcessorClasses, 'profile', $processorType );

		return array_values( array_replace( $commonProcessors, $profileProcessors ) );
	}

	/**
	 * Indexes autoloadable processor classes by short class name.
	 *
	 * @param ReflectionClass[] $processorClasses
	 * @return ReflectionClass[]
	 */
	private function indexProcessorClasses( array $processorClasses, string $source, string $processorType ): array {
		$processors = [];
		foreach ( $processorClasses as $processorClass ) {
			if ( $processorClass->implementsInterface( ISkipAutoloadProcessor::class ) ) {
				continue;
			}

			$shortName = $processorClass->getShortName();
			if ( isset( $processors[$shortName] ) ) {
				throw new LogicException(
					"Multiple $source $processorType processors found for class '$shortName': "
					. $processors[$shortName]->getName() . ' and ' . $processorClass->getName() . '.'
				);
			}

			$processors[$shortName] = $processorClass;
		}

		return $processors;
	}

	/**
	 * Finds instantiable processors in a directory and its subdirectories.
	 *
	 * @return ReflectionClass[]
	 */
	private function getProcessorClassesFromDirectory( string $processorDirectory, string $namespace ): array {
		$processorFiles = [];
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $processorDirectory, RecursiveDirectoryIterator::SKIP_DOTS )
		);
		foreach ( $files as $file ) {
			if ( $file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php' ) {
				$processorFiles[] = $file->getPathname();
			}
		}
		sort( $processorFiles, SORT_STRING );

		$processorClasses = [];
		foreach ( $processorFiles as $processorFile ) {
			$className = $namespace . substr(
				str_replace( DIRECTORY_SEPARATOR, '\\', substr( $processorFile, strlen( $processorDirectory ) + 1 ) ),
				0,
				-4
			);
			if ( !class_exists( $className ) ) {
				continue;
			}

			$processorClass = new ReflectionClass( $className );
			if ( $processorClass->isInstantiable() && $processorClass->implementsInterface( IProcessor::class ) ) {
				$processorClasses[] = $processorClass;
			}
		}

		return $processorClasses;
	}

	/**
	 * Constructs processors that accept no arguments or a conversion context.
	 */
	private function createProcessor( ReflectionClass $processorClass, ConversionContext $context ): IProcessor {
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
			"Cannot construct processor {$processorClass->getName()} from a ConversionContext."
		);
	}

	/**
	 * Returns the macro name declared by a profile processor.
	 *
	 * @throws LogicException If the processor does not declare a valid macro name.
	 */
	private function getMacroNameForProfileProcessor( IProcessor $processor ): string {
		$processorClass = new ReflectionClass( $processor );
		$macroName = $processorClass->getConstant( 'MACRO_NAME' );
		if ( !is_string( $macroName ) || $macroName === '' ) {
			throw new LogicException(
				"Profile processor {$processorClass->getName()} must declare a non-empty MACRO_NAME."
			);
		}

		return $macroName;
	}
}
