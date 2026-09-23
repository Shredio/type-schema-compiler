<?php declare(strict_types = 1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Shredio\TypeSchema\Issue\EmptyValue;
use Shredio\TypeSchema\Issue\ErrorCategory;
use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchema\Issue\Issue;
use Shredio\TypeSchema\Issue\MissingKey;
use Shredio\TypeSchema\Issue\NotAllowedValue;
use Shredio\TypeSchema\Issue\NumberOutOfRange;
use Shredio\TypeSchema\Result\Failure;

final class ErrorCategoryTest extends IntegrationTestCase
{

	private const array ValidTask = ['effort' => 5, 'title' => 'Write tests', 'priority' => 2];

	/**
	 * @return iterable<string, array{array<string, mixed>, string, class-string<Issue>, ErrorCategory}>
	 */
	public static function provideInvalidTasks(): iterable
	{
		$withoutTitle = self::ValidTask;
		unset($withoutTitle['title']);

		yield 'wrong type' => [[...self::ValidTask, 'effort' => '5'], 'effort', InvalidType::class, ErrorCategory::Structural];
		yield 'missing key' => [$withoutTitle, 'title', MissingKey::class, ErrorCategory::Structural];
		yield 'int range' => [[...self::ValidTask, 'effort' => 11], 'effort', NumberOutOfRange::class, ErrorCategory::Validation];
		yield 'non-empty-string' => [[...self::ValidTask, 'title' => ''], 'title', EmptyValue::class, ErrorCategory::Validation];
		yield 'enum invalid value' => [[...self::ValidTask, 'priority' => 3], 'priority', NotAllowedValue::class, ErrorCategory::Validation];
		yield 'enum wrong type' => [[...self::ValidTask, 'priority' => 'high'], 'priority', InvalidType::class, ErrorCategory::Structural];
	}

	/**
	 * @param array<string, mixed> $data
	 * @param class-string<Issue> $expectedIssue
	 */
	#[DataProvider('provideInvalidTasks')]
	public function testErrorCategory(array $data, string $expectedPath, string $expectedIssue, ErrorCategory $expectedCategory): void
	{
		$failure = $this->assertFailure($this->parse($data, $this->createMapper(CategorizedTask::class)));

		$this->assertSame([$expectedPath => $expectedIssue], $this->issuesByPath($failure->getReports()));
		$this->assertSame($expectedCategory, $failure->getReports()[0]->category);
		$this->assertSame($expectedCategory, $failure->getCategory());
	}

	public function testValidTaskIsParsed(): void
	{
		$task = $this->parseValid(self::ValidTask, $this->createMapper(CategorizedTask::class));

		$this->assertSame(5, $task->effort);
		$this->assertSame('Write tests', $task->title);
		$this->assertSame(CategorizedPriority::High, $task->priority);
	}

	public function testCategoryIsKeptThroughNestedMappers(): void
	{
		$failure = $this->assertFailure($this->parse(
			['task' => [...self::ValidTask, 'effort' => 0]],
			$this->createMapper(CategorizedProject::class),
		));

		$this->assertSame(['task.effort' => NumberOutOfRange::class], $this->issuesByPath($failure->getReports()));
		$this->assertSame(ErrorCategory::Validation, $failure->getCategory());
	}

	public function testStructuralErrorTakesPrecedenceOverValidationErrors(): void
	{
		$mapper = $this->createMapper(CategorizedTask::class);

		$failure = $this->assertFailure($this->parse(['effort' => 11, 'title' => '', 'priority' => 3], $mapper, collectErrors: true));
		$this->assertCount(3, $failure->getReports());
		$this->assertSame(ErrorCategory::Validation, $failure->getCategory());

		$failure = $this->assertFailure($this->parse(['effort' => 11, 'title' => '', 'priority' => 'high'], $mapper, collectErrors: true));
		$this->assertCount(3, $failure->getReports());
		$this->assertSame(ErrorCategory::Structural, $failure->getCategory());
	}

	public function testNoticesDoNotAffectCategoryUntilTreatedAsErrors(): void
	{
		$failure = $this->assertFailure($this->parse(
			[...self::ValidTask, 'effort' => 11, 'labels' => ['urgent']],
			$this->createMapper(CategorizedTask::class),
			collectErrors: true,
		));

		$this->assertSame(['labels' => ExtraKey::class], $this->issuesByPath($failure->getNoticeReports()));
		$this->assertSame(ErrorCategory::Validation, $failure->getCategory());

		$failure = $failure->withNoticesAsErrors();
		$this->assertInstanceOf(Failure::class, $failure);
		$this->assertEquals([
			'effort' => NumberOutOfRange::class,
			'labels' => ExtraKey::class,
		], $this->issuesByPath($failure->getReports()));
		$this->assertSame(ErrorCategory::Structural, $failure->getCategory());
	}

}

enum CategorizedPriority: int
{

	case Low = 1;
	case High = 2;

}

final class CategorizedTask
{

	/**
	 * @param int<1, 10> $effort
	 * @param non-empty-string $title
	 */
	public function __construct(
		public readonly int $effort,
		public readonly string $title,
		public readonly CategorizedPriority $priority,
	)
	{
	}

}

final class CategorizedProject
{

	public CategorizedTask $task;

}
