<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchema\Issue\MissingKey;
use Shredio\TypeSchemaCompiler\Attribute\CompilePropertyOptions;

final class ObjectConstructionTest extends IntegrationTestCase
{

	public function testConstructorOnlyClassPassesValuesAsNamedArguments(): void
	{
		$mapper = $this->createMapper(ConstructionMoney::class);

		$money = $this->parseValid(['note' => 'tip', 'currency' => 'usd', 'amount' => 5], $mapper);

		$this->assertSame(5, $money->amount);
		$this->assertSame('USD', $money->currency); // the constructor body was executed
		$this->assertSame('tip', $money->note);
	}

	public function testConstructorOnlyClassKeepsDefaultsOfAbsentOptionalParameters(): void
	{
		$money = $this->parseValid(['amount' => 100], $this->createMapper(ConstructionMoney::class));

		$this->assertSame(100, $money->amount);
		$this->assertSame('EUR', $money->currency);
		$this->assertNull($money->note);
	}

	public function testConstructorOnlyClassReportsMissingRequiredParameter(): void
	{
		$failure = $this->assertFailure($this->parse(['currency' => 'usd'], $this->createMapper(ConstructionMoney::class)));

		$this->assertSame(['amount' => MissingKey::class], $this->issuesByPath($failure->getReports()));
	}

	public function testPropertiesOnlyClassSetsProperties(): void
	{
		$profile = $this->parseValid([
			'id' => 7,
			'nickname' => null,
			'locale' => 'cs',
			'bio' => 'Hello',
			'tags' => ['a', 'b'],
		], $this->createMapper(ConstructionProfile::class));

		$this->assertSame(7, $profile->id);
		$this->assertNull($profile->nickname);
		$this->assertSame('cs', $profile->locale);
		$this->assertSame('Hello', $profile->bio);
		$this->assertSame(['a', 'b'], $profile->tags);
	}

	public function testPropertiesOnlyClassKeepsDefaultsOfAbsentProperties(): void
	{
		$profile = $this->parseValid(['id' => 7, 'nickname' => 'john'], $this->createMapper(ConstructionProfile::class));

		$this->assertSame('john', $profile->nickname);
		$this->assertSame('en', $profile->locale);
		$this->assertNull($profile->bio);
		$this->assertSame([], $profile->tags);
	}

	public function testPropertiesOnlyClassRequiresNullablePropertyWithoutDefault(): void
	{
		$failure = $this->assertFailure($this->parse(['id' => 7], $this->createMapper(ConstructionProfile::class)));

		$this->assertSame(['nickname' => MissingKey::class], $this->issuesByPath($failure->getReports()));
	}

	public function testPrivatePropertyIsNotMapped(): void
	{
		$result = $this->assertSuccess($this->parse(
			['id' => 7, 'nickname' => null, 'secret' => 'overwritten'],
			$this->createMapper(ConstructionProfile::class),
		));

		$this->assertSame('hidden', $result->value->getSecret());
		$this->assertSame(['secret' => ExtraKey::class], $this->issuesByPath($result->getNoticeReports()));
	}

	public function testMixedClassUsesConstructorAndSetsProperties(): void
	{
		$article = $this->parseValid([
			'readingMinutes' => 4,
			'title' => 'Hello',
			'summary' => 'Short',
			'published' => true,
		], $this->createMapper(ConstructionArticle::class));

		$this->assertSame('Hello', $article->title);
		$this->assertTrue($article->published);
		$this->assertSame('Short', $article->summary);
		$this->assertSame(4, $article->readingMinutes);
	}

	public function testMixedClassKeepsDefaultsOfAbsentParametersAndProperties(): void
	{
		$article = $this->parseValid(['title' => 'Hello', 'readingMinutes' => null], $this->createMapper(ConstructionArticle::class));

		$this->assertSame('Hello', $article->title);
		$this->assertFalse($article->published);
		$this->assertSame('', $article->summary);
		$this->assertNull($article->readingMinutes);
	}

	public function testMixedClassReportsMissingRequiredProperty(): void
	{
		$failure = $this->assertFailure($this->parse(['title' => 'Hello'], $this->createMapper(ConstructionArticle::class)));

		$this->assertSame(['readingMinutes' => MissingKey::class], $this->issuesByPath($failure->getReports()));
	}

	public function testReindexedValuesLandInTheRightProperties(): void
	{
		$invoice = $this->parseValid([
			'invoice_number' => 'INV-1',
			'total_cents' => 1500,
			'due_date' => '2024-01-31',
			'billing_address' => ['zip_code' => '110 00'],
		], $this->createMapper(ReindexedInvoice::class));

		$this->assertSame('INV-1', $invoice->invoiceNumber);
		$this->assertSame(1500, $invoice->totalCents);
		$this->assertSame('2024-01-31', $invoice->dueDate);
		$this->assertSame('110 00', $invoice->billingAddress->zipCode);
	}

	public function testReindexedOptionalValuesKeepDefaults(): void
	{
		$invoice = $this->parseValid([
			'invoice_number' => 'INV-1',
			'billing_address' => ['zip_code' => '110 00'],
		], $this->createMapper(ReindexedInvoice::class));

		$this->assertSame(0, $invoice->totalCents);
		$this->assertNull($invoice->dueDate);
	}

	public function testReindexedErrorsUseSourceKeyNames(): void
	{
		$failure = $this->assertFailure($this->parse([
			'total_cents' => 'many',
			'billing_address' => ['zip_code' => 11000],
		], $this->createMapper(ReindexedInvoice::class), collectErrors: true));

		$this->assertEquals([
			'invoice_number' => MissingKey::class,
			'total_cents' => InvalidType::class,
			'billing_address.zip_code' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
	}

	public function testPropertyNamesAreExtraKeysWhenReindexed(): void
	{
		$result = $this->assertSuccess($this->parse([
			'invoiceNumber' => 'INV-ignored',
			'invoice_number' => 'INV-1',
			'billing_address' => ['zipCode' => 'ignored', 'zip_code' => '110 00'],
		], $this->createMapper(ReindexedInvoice::class)));

		$this->assertSame('INV-1', $result->value->invoiceNumber);
		$this->assertSame('110 00', $result->value->billingAddress->zipCode);
		$this->assertEquals([
			'invoiceNumber' => ExtraKey::class,
			'billing_address.zipCode' => ExtraKey::class,
		], $this->issuesByPath($result->getNoticeReports()));
	}

	public function testReindexingDoesNotOverwriteSourceKeyOfAnotherProperty(): void
	{
		$data = ['internal_id' => 1, 'id' => 'EXT-1'];

		$properties = $this->parseValid($data, $this->createMapper(SwappedKeysProperties::class));
		$this->assertSame(1, $properties->id);
		$this->assertSame('EXT-1', $properties->externalId);

		$reversed = $this->parseValid($data, $this->createMapper(SwappedKeysReversedProperties::class));
		$this->assertSame(1, $reversed->id);
		$this->assertSame('EXT-1', $reversed->externalId);

		$constructor = $this->parseValid($data, $this->createMapper(SwappedKeysConstructor::class));
		$this->assertSame(1, $constructor->id);
		$this->assertSame('EXT-1', $constructor->externalId);
	}

	public function testStaticPropertiesAreNotMapped(): void
	{
		$mapper = $this->createMapper(ConstructionCounter::class);

		$counter = $this->parseValid(['id' => 1], $mapper);
		$this->assertSame(1, $counter->id);

		$result = $this->assertSuccess($this->parse(['id' => 2, 'instances' => 5], $mapper));
		$this->assertEquals(['instances' => ExtraKey::class], $this->issuesByPath($result->getNoticeReports()));
		$this->assertSame(0, ConstructionCounter::$instances);
	}

	public function testInlineVarOfReadonlyPromotedParameterIsUsed(): void
	{
		$mapper = $this->createMapper(ConstructionRoute::class);

		$route = $this->parseValid(['stops' => [['city' => 'Prague'], ['city' => 'Brno']], 'distances' => [205]], $mapper);
		$this->assertSame(['Prague', 'Brno'], array_map(static fn (ConstructionStop $stop): string => $stop->city, $route->stops));
		$this->assertSame([205], $route->distances);

		$failure = $this->assertFailure($this->parse(['stops' => [['city' => 'Prague'], ['city' => 1]]], $mapper));
		$this->assertEquals(['stops.[1].city' => InvalidType::class], $this->issuesByPath($failure->getReports()));
	}

}

final class ConstructionMoney
{

	public readonly string $currency;

	public function __construct(
		public readonly int $amount,
		string $currency = 'eur',
		public readonly ?string $note = null,
	)
	{
		$this->currency = strtoupper($currency);
	}

}

final class ConstructionProfile
{

	public int $id;

	public ?string $nickname;

	public string $locale = 'en';

	public ?string $bio = null;

	/** @var list<string> */
	public array $tags = [];

	private string $secret = 'hidden';

	public function getSecret(): string
	{
		return $this->secret;
	}

}

final class ConstructionArticle
{

	public string $summary = '';

	public ?int $readingMinutes;

	public function __construct(
		public readonly string $title,
		public readonly bool $published = false,
	)
	{
	}

}

final class ReindexedInvoice
{

	#[CompilePropertyOptions(name: 'due_date')]
	public ?string $dueDate = null;

	#[CompilePropertyOptions(name: 'billing_address')]
	public ReindexedAddress $billingAddress;

	public function __construct(
		#[CompilePropertyOptions(name: 'invoice_number')]
		public readonly string $invoiceNumber,
		#[CompilePropertyOptions(name: 'total_cents')]
		public readonly int $totalCents = 0,
	)
	{
	}

}

final class ReindexedAddress
{

	public function __construct(
		#[CompilePropertyOptions(name: 'zip_code')]
		public readonly string $zipCode,
	)
	{
	}

}

final class SwappedKeysProperties
{

	#[CompilePropertyOptions(name: 'internal_id')]
	public int $id;

	#[CompilePropertyOptions(name: 'id')]
	public string $externalId;

}

final class SwappedKeysReversedProperties
{

	#[CompilePropertyOptions(name: 'id')]
	public string $externalId;

	#[CompilePropertyOptions(name: 'internal_id')]
	public int $id;

}

final class SwappedKeysConstructor
{

	public function __construct(
		#[CompilePropertyOptions(name: 'internal_id')]
		public readonly int $id,
		#[CompilePropertyOptions(name: 'id')]
		public readonly string $externalId,
	)
	{
	}

}

final class ConstructionCounter
{

	public static int $instances = 0;

	public static int $registry;

	public int $id;

}

final class ConstructionRoute
{

	public function __construct(
		/** @var list<ConstructionStop> */
		public readonly array $stops,
		/** @var list<int> */
		public readonly array $distances = [],
	)
	{
	}

}

final class ConstructionStop
{

	public function __construct(
		public readonly string $city,
	)
	{
	}

}
