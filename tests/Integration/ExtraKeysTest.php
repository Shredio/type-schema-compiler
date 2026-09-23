<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Issue\ErrorCategory;
use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\Report\ErrorReport;
use Shredio\TypeSchema\Result\Failure;
use Shredio\TypeSchemaCompiler\Attribute\CompileObjectMapper;

final class ExtraKeysTest extends IntegrationTestCase
{

	private const array DataWithExtraKeys = [
		'email' => 'john@example.com',
		'phone' => ['number' => '123456', 'country' => 'CZ'],
		'source' => 'import',
	];

	public function testExtraKeysAreRemovedAndReportedAsNoticesWithFullPaths(): void
	{
		$result = $this->assertSuccess($this->parse(self::DataWithExtraKeys, $this->createMapper(ExtraKeysContact::class)));

		$this->assertSame('john@example.com', $result->value->email);
		$this->assertSame('123456', $result->value->phone->number);
		$this->assertNull($result->value->phone->extension);
		$this->assertTrue($result->hasNotices());

		$notices = $result->getNoticeReports();
		$this->assertEquals([
			'phone.country' => ExtraKey::class,
			'source' => ExtraKey::class,
		], $this->issuesByPath($notices));

		foreach ($notices as $notice) {
			$this->assertSame(ErrorCategory::Structural, $notice->category);
			$this->assertSame('This field is not allowed.', (string) $notice->message);
		}

		$this->assertEqualsCanonicalizing([['phone', 'country'], ['source']], array_map(
			static fn (ErrorReport $notice): array => $notice->toArrayPath(),
			$notices,
		));
	}

	public function testNoticesAsErrorsHaveStructuralCategory(): void
	{
		$result = $this->assertSuccess($this->parse(self::DataWithExtraKeys, $this->createMapper(ExtraKeysContact::class)));

		$failure = $result->withNoticesAsErrors();

		$this->assertInstanceOf(Failure::class, $failure);
		$this->assertSame(ErrorCategory::Structural, $failure->getCategory());
		$this->assertEquals([
			'phone.country' => ExtraKey::class,
			'source' => ExtraKey::class,
		], $this->issuesByPath($failure->getReports()));
	}

	public function testProcessThrowsWithExtraKeyErrors(): void
	{
		$mapper = $this->createMapper(ExtraKeysContact::class);
		$processor = $this->createProcessor();

		foreach ([$processor->process(...), $processor->processFast(...)] as $process) {
			$exception = $this->catchAssertException(static fn (): mixed => $process(self::DataWithExtraKeys, $mapper));

			$this->assertSame(ErrorCategory::Structural, $exception->getCategory());
			$this->assertEquals([
				'phone.country' => ExtraKey::class,
				'source' => ExtraKey::class,
			], $this->issuesByPath($exception->getErrors()));
			$this->assertStringContainsString('at phone.country', $exception->toPrettyString());
		}
	}

	public function testMatchesIsFalseWithExtraKeys(): void
	{
		$mapper = $this->createMapper(ExtraKeysContact::class);
		$processor = $this->createProcessor();

		$this->assertFalse($processor->matches(self::DataWithExtraKeys, $mapper));
		$this->assertFalse($processor->matches(['email' => 'john@example.com', 'phone' => ['number' => '1', 'country' => 'CZ']], $mapper));
		$this->assertTrue($processor->matches(['email' => 'john@example.com', 'phone' => ['number' => '1']], $mapper));
	}

	public function testDeprecatedDiscardExtraItemsReportsExtraKeysAsNotices(): void
	{
		$mapper = $this->createMapper(ExtraKeysLegacyContact::class);

		$result = $this->assertSuccess($this->parse(self::DataWithExtraKeys, $mapper));

		$this->assertSame('john@example.com', $result->value->email);
		$this->assertSame('123456', $result->value->phone->number);
		$this->assertEquals([
			'phone.country' => ExtraKey::class,
			'source' => ExtraKey::class,
		], $this->issuesByPath($result->getNoticeReports()));

		$exception = $this->catchAssertException(fn (): mixed => $this->createProcessor()->process(self::DataWithExtraKeys, $mapper));
		$this->assertCount(2, $exception->getErrors());
	}

}

final class ExtraKeysContact
{

	public function __construct(
		public readonly string $email,
		public readonly ExtraKeysPhone $phone,
	)
	{
	}

}

final class ExtraKeysPhone
{

	public string $number;

	public ?string $extension = null;

}

#[CompileObjectMapper(discardExtraItems: true)]
final class ExtraKeysLegacyContact
{

	public function __construct(
		public readonly string $email,
		public readonly ExtraKeysPhone $phone,
	)
	{
	}

}
