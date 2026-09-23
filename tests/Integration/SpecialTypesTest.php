<?php declare(strict_types = 1);

namespace Tests\Integration;

use DateTimeImmutable;
use Shredio\TypeSchema\Issue\ErrorCategory;
use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidDate;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchema\Issue\NotAllowedValue;
use Shredio\TypeSchema\Issue\NumberOutOfRange;

final class SpecialTypesTest extends IntegrationTestCase
{

	private const array ValidDocument = [
		'status' => 'draft',
		'createdAt' => '2024-01-15 10:30:00',
		'reference' => 42,
	];

	public function testEnumsAndDatesAreMappedByDefaultClassMappers(): void
	{
		$document = $this->parseValid([
			...self::ValidDocument,
			'levels' => [1, 2],
			'previousStatus' => 'published',
			'publishedAt' => '2024-02-01',
		], $this->createMapper(SpecialDocument::class));

		$this->assertSame(SpecialStatus::Draft, $document->status);
		$this->assertInstanceOf(DateTimeImmutable::class, $document->createdAt);
		$this->assertSame('2024-01-15 10:30:00', $document->createdAt->format('Y-m-d H:i:s'));
		$this->assertSame([SpecialLevel::One, SpecialLevel::Two], $document->levels);
		$this->assertSame(SpecialStatus::Published, $document->previousStatus);
		$this->assertSame('2024-02-01', $document->publishedAt?->format('Y-m-d'));
	}

	public function testNullableEnumAndDateKeepDefaults(): void
	{
		$document = $this->parseValid(self::ValidDocument, $this->createMapper(SpecialDocument::class));

		$this->assertSame([], $document->levels);
		$this->assertNull($document->previousStatus);
		$this->assertNull($document->publishedAt);
	}

	public function testEnumAndDateErrorsHavePaths(): void
	{
		$failure = $this->assertFailure($this->parse([
			'status' => 'archived',
			'createdAt' => 'yesterday',
			'reference' => 42,
			'levels' => [1, 5],
			'publishedAt' => 20240201,
		], $this->createMapper(SpecialDocument::class), collectErrors: true));

		$this->assertEquals([
			'status' => NotAllowedValue::class,
			'createdAt' => InvalidDate::class,
			'levels.[1]' => NotAllowedValue::class,
			'publishedAt' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
	}

	public function testScalarUnion(): void
	{
		$mapper = $this->createMapper(SpecialDocument::class);

		$this->assertSame(42, $this->parseValid(self::ValidDocument, $mapper)->reference);
		$this->assertSame('REF-42', $this->parseValid([...self::ValidDocument, 'reference' => 'REF-42'], $mapper)->reference);

		$failure = $this->assertFailure($this->parse([...self::ValidDocument, 'reference' => 4.2], $mapper));
		$this->assertSame(['reference' => InvalidType::class], $this->issuesByPath($failure->getReports()));
	}

	public function testUnionOfCompiledObjectsPrefersCleanMatch(): void
	{
		$owner = $this->parseValid(['pet' => ['name' => 'Rex', 'barks' => true]], $this->createMapper(SpecialOwner::class));

		$this->assertInstanceOf(SpecialDog::class, $owner->pet);
		$this->assertSame('Rex', $owner->pet->name);
	}

	public function testUnionOfCompiledObjectsKeepsNoticesOfMatchedMember(): void
	{
		$result = $this->assertSuccess($this->parse(
			['pet' => ['name' => 'Tom', 'lives' => 9, 'color' => 'black']],
			$this->createMapper(SpecialOwner::class),
		));

		$this->assertInstanceOf(SpecialCat::class, $result->value->pet);
		$this->assertSame(9, $result->value->pet->lives);
		$this->assertSame(['pet.color' => ExtraKey::class], $this->issuesByPath($result->getNoticeReports()));
	}

	public function testUnionOfCompiledObjectsReportsErrors(): void
	{
		$mapper = $this->createMapper(SpecialOwner::class);

		// no member matches the structure
		$failure = $this->assertFailure($this->parse(['pet' => ['name' => 'Tom']], $mapper));
		$this->assertSame(['pet' => InvalidType::class], $this->issuesByPath($failure->getReports()));
		$this->assertSame(ErrorCategory::Structural, $failure->getCategory());

		// the structure of a member matches, but its value is not valid
		$failure = $this->assertFailure($this->parse(['pet' => ['name' => 'Tom', 'lives' => 20]], $mapper));
		$this->assertSame(['pet.lives' => NumberOutOfRange::class], $this->issuesByPath($failure->getReports()));
		$this->assertSame(ErrorCategory::Validation, $failure->getCategory());
	}

	public function testPlainArrayAcceptsAnyArray(): void
	{
		$mapper = $this->createMapper(SpecialPayload::class);

		$payload = $this->parseValid(['data' => ['a' => 1, 0 => [true]]], $mapper);
		$this->assertSame(['a' => 1, 0 => [true]], $payload->data);

		$failure = $this->assertFailure($this->parse(['data' => 'not-an-array'], $mapper));
		$this->assertEquals(['data' => InvalidType::class], $this->issuesByPath($failure->getReports()));
	}

}

enum SpecialStatus: string
{

	case Draft = 'draft';
	case Published = 'published';

}

enum SpecialLevel: int
{

	case One = 1;
	case Two = 2;

}

final class SpecialDocument
{

	/**
	 * @param list<SpecialLevel> $levels
	 */
	public function __construct(
		public readonly SpecialStatus $status,
		public readonly DateTimeImmutable $createdAt,
		public readonly int|string $reference,
		public readonly array $levels = [],
		public readonly ?SpecialStatus $previousStatus = null,
		public readonly ?DateTimeImmutable $publishedAt = null,
	)
	{
	}

}

final class SpecialOwner
{

	public function __construct(
		public readonly SpecialCat|SpecialDog $pet,
	)
	{
	}

}

final class SpecialCat
{

	/**
	 * @param int<0, 9> $lives
	 */
	public function __construct(
		public readonly string $name,
		public readonly int $lives,
	)
	{
	}

}

final class SpecialDog
{

	public function __construct(
		public readonly string $name,
		public readonly bool $barks,
	)
	{
	}

}

final class SpecialPayload
{

	/** @phpstan-ignore missingType.iterableValue (a plain array is intentional) */
	public array $data;

}
