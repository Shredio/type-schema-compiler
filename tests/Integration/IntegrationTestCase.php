<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Config\TypeConfig;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Exception\AssertException;
use Shredio\TypeSchema\Issue\Issue;
use Shredio\TypeSchema\Issue\Report\ErrorReport;
use Shredio\TypeSchema\Issue\Report\TypeSchemaErrorFormatter;
use Shredio\TypeSchema\Result\Failure;
use Shredio\TypeSchema\Result\Success;
use Shredio\TypeSchema\TypeSchemaProcessor;
use Shredio\TypeSchema\Types\Type;
use Shredio\TypeSchemaCompiler\StandaloneMapperCompiler;
use Tests\TestCase;

/**
 * Compiles real classes and parses data through the generated mappers.
 */
abstract class IntegrationTestCase extends TestCase
{

	/**
	 * Compiles the mapper of the class (and of its nested classes) and returns its instance.
	 *
	 * @template T of object
	 * @param class-string<T> $className
	 * @return Type<T>
	 */
	protected function createMapper(string $className): Type
	{
		$compiler = StandaloneMapperCompiler::create(
			sprintf('%s/Generated', dirname(__DIR__)),
			'Tests\\Generated\\%sMapper',
			true,
		);
		$mapperClassName = $compiler->compile($className);

		return new $mapperClassName();
	}

	/**
	 * Processor for decoded JSON: strict scalars, but enums and dates are created from their scalar representation.
	 */
	protected function createProcessor(): TypeSchemaProcessor
	{
		return TypeSchemaProcessor::createDefault(ConversionStrategyFactory::json());
	}

	/**
	 * @template T
	 * @param Type<T> $type
	 * @return Success<T>|Failure
	 */
	protected function parse(mixed $value, Type $type, bool $collectErrors = false, ?TypeConfig $config = null): Success|Failure
	{
		return $this->createProcessor()->parse($value, $type, $config, $collectErrors);
	}

	/**
	 * Parses the value and asserts that there are neither errors nor notices.
	 *
	 * @template T
	 * @param Type<T> $type
	 * @return T
	 */
	protected function parseValid(mixed $value, Type $type, ?TypeConfig $config = null): mixed
	{
		$result = $this->assertSuccess($this->parse($value, $type, config: $config));
		$this->assertSame([], $this->issuesByPath($result->getNoticeReports()), 'Expected no notices.');

		return $result->value;
	}

	/**
	 * @template T
	 * @param Success<T>|Failure $result
	 * @return Success<T>
	 */
	protected function assertSuccess(Success|Failure $result): Success
	{
		if ($result instanceof Failure) {
			$this->fail(sprintf("Expected success, got failure:\n%s", TypeSchemaErrorFormatter::prettyString($result)));
		}

		return $result;
	}

	/**
	 * @param Success<mixed>|Failure $result
	 */
	protected function assertFailure(Success|Failure $result): Failure
	{
		$this->assertInstanceOf(Failure::class, $result);

		return $result;
	}

	/**
	 * @param list<ErrorReport> $reports
	 * @return array<string, class-string<Issue>> issue class indexed by the debug path of the report
	 */
	protected function issuesByPath(array $reports): array
	{
		$issues = [];
		foreach ($reports as $report) {
			$path = $report->toDebugPathString() ?? '';
			$this->assertArrayNotHasKey($path, $issues, sprintf('Multiple reports for path "%s".', $path));
			$this->assertNotNull($report->issue);
			$issues[$path] = $report->issue::class;
		}

		return $issues;
	}

	/**
	 * @param callable(): mixed $callback
	 */
	protected function catchAssertException(callable $callback): AssertException
	{
		try {
			$callback();
		} catch (AssertException $exception) {
			return $exception;
		}

		$this->fail(sprintf('%s was not thrown.', AssertException::class));
	}

}
