<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchema\Issue\MissingKey;
use Shredio\TypeSchemaCompiler\Attribute\CompileObjectMapper;
use Shredio\TypeSchemaCompiler\Attribute\CompilePropertyOptions;

final class NestedObjectTest extends IntegrationTestCase
{

	private const array ValidAddress = ['street' => 'Main 1', 'city' => 'Prague'];

	public function testNestedObjectsListsAndArraysOfObjectsAreBuilt(): void
	{
		$customer = $this->parseValid([
			'billingAddress' => [...self::ValidAddress, 'location' => ['lat' => 50.08, 'lng' => 14.42]],
			'id' => 1,
			'shippingAddress' => null,
			'previousAddresses' => [self::ValidAddress, ['street' => 'Side 2', 'city' => 'Brno']],
			'addressesByLabel' => ['home' => self::ValidAddress],
		], $this->createMapper(NestedCustomer::class));

		$this->assertSame(1, $customer->id);
		$this->assertInstanceOf(NestedAddress::class, $customer->billingAddress);
		$this->assertInstanceOf(NestedGeoPoint::class, $customer->billingAddress->location);
		$this->assertSame(50.08, $customer->billingAddress->location->lat);
		$this->assertNull($customer->shippingAddress);
		$this->assertCount(2, $customer->previousAddresses);
		$this->assertContainsOnlyInstancesOf(NestedAddress::class, $customer->previousAddresses);
		$this->assertSame('Brno', $customer->previousAddresses[1]->city);
		$this->assertSame(['home'], array_keys($customer->addressesByLabel));
		$this->assertInstanceOf(NestedAddress::class, $customer->addressesByLabel['home']);
	}

	public function testNullableNestedObject(): void
	{
		$mapper = $this->createMapper(NestedCustomer::class);
		$data = ['billingAddress' => self::ValidAddress, 'id' => 1];

		$customer = $this->parseValid([...$data, 'shippingAddress' => self::ValidAddress], $mapper);
		$this->assertInstanceOf(NestedAddress::class, $customer->shippingAddress);

		$failure = $this->assertFailure($this->parse([...$data, 'shippingAddress' => 'Main 1'], $mapper));
		$this->assertSame(['shippingAddress' => InvalidType::class], $this->issuesByPath($failure->getReports()));

		$failure = $this->assertFailure($this->parse([...$data, 'shippingAddress' => ['street' => 'Main 1']], $mapper));
		$this->assertSame(['shippingAddress.city' => MissingKey::class], $this->issuesByPath($failure->getReports()));
	}

	public function testNoticesCarryFullPathsThroughNestedMappers(): void
	{
		$result = $this->assertSuccess($this->parse([
			'billingAddress' => [...self::ValidAddress, 'location' => ['lat' => 50.08, 'lng' => 14.42, 'alt' => 200]],
			'id' => 1,
			'shippingAddress' => [...self::ValidAddress, 'note' => 'ring twice'],
			'previousAddresses' => [self::ValidAddress, [...self::ValidAddress, 'zip' => '110 00']],
			'addressesByLabel' => ['home' => self::ValidAddress, 'work' => [...self::ValidAddress, 'floor' => 3]],
			'vip' => true,
		], $this->createMapper(NestedCustomer::class)));

		$this->assertSame('Main 1', $result->value->previousAddresses[1]->street);
		$this->assertEquals([
			'billingAddress.location.alt' => ExtraKey::class,
			'shippingAddress.note' => ExtraKey::class,
			'previousAddresses.[1].zip' => ExtraKey::class,
			'addressesByLabel.work.floor' => ExtraKey::class,
			'vip' => ExtraKey::class,
		], $this->issuesByPath($result->getNoticeReports()));
	}

	public function testErrorsCarryFullPathsThroughNestedMappers(): void
	{
		$failure = $this->assertFailure($this->parse([
			'billingAddress' => [...self::ValidAddress, 'location' => ['lat' => 'north', 'lng' => 14.42]],
			'id' => '1',
			'shippingAddress' => ['street' => 'Main 1'],
			'previousAddresses' => [self::ValidAddress, ['street' => 'Side 2']],
			'addressesByLabel' => ['home' => ['street' => 5, 'city' => 'Prague']],
		], $this->createMapper(NestedCustomer::class), collectErrors: true));

		$this->assertEquals([
			'billingAddress.location.lat' => InvalidType::class,
			'id' => InvalidType::class,
			'shippingAddress.city' => MissingKey::class,
			'previousAddresses.[1].city' => MissingKey::class,
			'addressesByLabel.home.street' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
	}

	public function testFailFastReturnsFirstErrorWithNoticesCollectedBeforeIt(): void
	{
		$failure = $this->assertFailure($this->parse(
			$this->createDataWithErrorsAndNotices(),
			$this->createMapper(NestedCustomer::class),
		));

		$this->assertSame(['id' => InvalidType::class], $this->issuesByPath($failure->getReports()));
		$this->assertSame(['billingAddress.country' => ExtraKey::class], $this->issuesByPath($failure->getNoticeReports()));
	}

	public function testCollectErrorsReturnsAllErrorsAndNotices(): void
	{
		$failure = $this->assertFailure($this->parse(
			$this->createDataWithErrorsAndNotices(),
			$this->createMapper(NestedCustomer::class),
			collectErrors: true,
		));

		$this->assertEquals([
			'id' => InvalidType::class,
			'shippingAddress.city' => MissingKey::class,
			'previousAddresses.[0].street' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
		$this->assertEquals([
			'billingAddress.country' => ExtraKey::class,
			'previousAddresses.[1].zip' => ExtraKey::class,
			'vip' => ExtraKey::class,
		], $this->issuesByPath($failure->getNoticeReports()));
	}

	public function testProcessMethodsReportNoticesAsErrors(): void
	{
		$mapper = $this->createMapper(NestedCustomer::class);
		$processor = $this->createProcessor();

		$exception = $this->catchAssertException(fn (): mixed => $processor->processFast($this->createDataWithErrorsAndNotices(), $mapper));
		$this->assertEquals([
			'id' => InvalidType::class,
			'billingAddress.country' => ExtraKey::class,
		], $this->issuesByPath($exception->getErrors()));

		$exception = $this->catchAssertException(fn (): mixed => $processor->process($this->createDataWithErrorsAndNotices(), $mapper));
		$this->assertEquals([
			'id' => InvalidType::class,
			'shippingAddress.city' => MissingKey::class,
			'previousAddresses.[0].street' => InvalidType::class,
			'billingAddress.country' => ExtraKey::class,
			'previousAddresses.[1].zip' => ExtraKey::class,
			'vip' => ExtraKey::class,
		], $this->issuesByPath($exception->getErrors()));
	}

	public function testIdentifierIsReportedForTopLevelErrors(): void
	{
		$mapper = $this->createMapper(IdentifiedOrderLine::class);

		$failure = $this->assertFailure($this->parse(['sku' => 'A-1', 'quantity' => 'many'], $mapper));

		$report = $failure->getReports()[0];
		$this->assertSame('quantity', $report->toDebugPathString());
		$this->assertSame('"A-1"', $report->toIdentifiedPath());

		$exception = $this->catchAssertException(fn (): mixed => $this->createProcessor()->process(['sku' => 'A-1', 'quantity' => 'many'], $mapper));
		$this->assertStringContainsString('for value "A-1"', $exception->toPrettyString());

		// the identifier itself is not parsed yet
		$failure = $this->assertFailure($this->parse(['sku' => 1, 'quantity' => 1], $mapper));
		$this->assertNull($failure->getReports()[0]->toIdentifiedPath());
	}

	public function testIdentifierIsReportedForItemsOfLists(): void
	{
		$failure = $this->assertFailure($this->parse([
			'lines' => [
				['sku' => 'A-1', 'quantity' => 1],
				['sku' => 'B-2', 'quantity' => 'many', 'gift' => true],
			],
		], $this->createMapper(IdentifiedOrder::class), collectErrors: true));

		$errors = $failure->getReports();
		$this->assertCount(1, $errors);
		$this->assertSame('lines.[1].quantity', $errors[0]->toDebugPathString());
		$this->assertNull($errors[0]->path[1]->identified); // list index is not identified
		$this->assertSame('B-2', $errors[0]->path[2]->identified?->value);
		$this->assertNull($errors[0]->toIdentifiedPath());

		$notices = $failure->getNoticeReports();
		$this->assertCount(1, $notices);
		$this->assertSame('lines.[1].gift', $notices[0]->toDebugPathString());
		$this->assertSame('B-2', $notices[0]->path[2]->identified?->value);
	}

	public function testIdentifierUsesSourceKeyOfRenamedProperty(): void
	{
		$failure = $this->assertFailure($this->parse(
			['item_sku' => 'A-1', 'quantity' => 'many', 'gift' => true],
			$this->createMapper(RenamedIdentifiedOrderLine::class),
			collectErrors: true,
		));

		$report = $failure->getReports()[0];
		$this->assertSame('quantity', $report->toDebugPathString());
		$this->assertSame('"A-1"', $report->toIdentifiedPath());
		$this->assertSame('"A-1"', $failure->getNoticeReports()[0]->toIdentifiedPath());
	}

	public function testInvalidTypeOfNestedObjectReportsItsClassRegardlessOfNullability(): void
	{
		$failure = $this->assertFailure($this->parse([
			'billingAddress' => 'Main 1, Prague',
			'id' => 1,
			'shippingAddress' => 'Main 1, Prague',
			'previousAddresses' => ['Main 1, Prague'],
		], $this->createMapper(NestedCustomer::class), collectErrors: true));

		$expectedTypes = [];
		$userMessages = [];
		foreach ($failure->getReports() as $report) {
			$this->assertInstanceOf(InvalidType::class, $report->issue);
			$expectedTypes[(string) $report->toDebugPathString()] = $report->issue->definition->getStringType();
			$userMessages[] = (string) $report->message;
		}

		$this->assertSame([
			'billingAddress' => NestedAddress::class,
			'shippingAddress' => sprintf('?%s', NestedAddress::class),
			'previousAddresses.[0]' => NestedAddress::class,
		], $expectedTypes);
		$this->assertSame(['The provided value is not valid.'], array_values(array_unique($userMessages)));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function createDataWithErrorsAndNotices(): array
	{
		return [
			'billingAddress' => [...self::ValidAddress, 'country' => 'CZ'], // notice before the first error
			'id' => 'first',
			'shippingAddress' => ['street' => 'Main 1'],
			'previousAddresses' => [['street' => null, 'city' => 'Prague'], [...self::ValidAddress, 'zip' => '110 00']],
			'vip' => true,
		];
	}

}

final class NestedCustomer
{

	/**
	 * @param list<NestedAddress> $previousAddresses
	 * @param array<string, NestedAddress> $addressesByLabel
	 */
	public function __construct(
		public readonly NestedAddress $billingAddress,
		public readonly int $id,
		public readonly ?NestedAddress $shippingAddress,
		public readonly array $previousAddresses = [],
		public readonly array $addressesByLabel = [],
	)
	{
	}

}

final class NestedAddress
{

	public function __construct(
		public readonly string $street,
		public readonly string $city,
		public readonly ?NestedGeoPoint $location = null,
	)
	{
	}

}

final class NestedGeoPoint
{

	public float $lat;

	public float $lng;

}

#[CompileObjectMapper(identifier: 'sku')]
final class IdentifiedOrderLine
{

	public function __construct(
		public readonly string $sku,
		public readonly int $quantity,
	)
	{
	}

}

final class IdentifiedOrder
{

	/**
	 * @param list<IdentifiedOrderLine> $lines
	 */
	public function __construct(
		public readonly array $lines,
	)
	{
	}

}

#[CompileObjectMapper(identifier: 'sku')]
final class RenamedIdentifiedOrderLine
{

	public function __construct(
		#[CompilePropertyOptions(name: 'item_sku')]
		public readonly string $sku,
		public readonly int $quantity,
	)
	{
	}

}
