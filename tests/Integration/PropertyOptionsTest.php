<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Context\TypeContext;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Conversion\Converter\Bool\LenientBoolConverter;
use Shredio\TypeSchema\Conversion\Converter\Number\LenientNumberConverter;
use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchemaCompiler\Attribute\CompileObjectMapper;
use Shredio\TypeSchemaCompiler\Attribute\CompilePropertyOptions;
use Shredio\TypeSchemaCompiler\Attribute\TypeConverters;

final class PropertyOptionsTest extends IntegrationTestCase
{

	private const array ValidImport = [
		'quantity' => 1,
		'strictQuantity' => 1,
		'inStock' => true,
		'note' => null,
	];

	public function testBeforeCallbackPreparesValue(): void
	{
		$mapper = $this->createMapper(OptionsImport::class);

		$this->assertSame(['a', 'b'], $this->parseValid([...self::ValidImport, 'tags' => 'a,b'], $mapper)->tags);
		$this->assertSame(['c'], $this->parseValid([...self::ValidImport, 'tags' => ['c']], $mapper)->tags);

		$failure = $this->assertFailure($this->parse([...self::ValidImport, 'tags' => 5], $mapper));
		$this->assertSame(['tags' => InvalidType::class], $this->issuesByPath($failure->getReports()));
	}

	public function testBeforeCallbackKeepsNoticesOfNestedMapper(): void
	{
		$result = $this->assertSuccess($this->parse(
			['warehouse' => '{"code": "PRG-1", "capacity": 100}'],
			$this->createMapper(OptionsParcel::class),
		));

		$this->assertSame('PRG-1', $result->value->warehouse->code);
		$this->assertSame(['warehouse.capacity' => ExtraKey::class], $this->issuesByPath($result->getNoticeReports()));
	}

	public function testTypeConvertersApplyOnlyToTheirProperty(): void
	{
		$mapper = $this->createMapper(OptionsImport::class);

		$import = $this->parseValid([...self::ValidImport, 'quantity' => '42', 'inStock' => 'no'], $mapper);
		$this->assertSame(42, $import->quantity);
		$this->assertFalse($import->inStock);
		$this->assertTrue($this->parseValid([...self::ValidImport, 'inStock' => 'yes'], $mapper)->inStock);

		$failure = $this->assertFailure($this->parse([...self::ValidImport, 'strictQuantity' => '42', 'inStock' => 'true'], $mapper, collectErrors: true));
		$this->assertEquals([
			'strictQuantity' => InvalidType::class,
			'inStock' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
	}

	public function testNullValues(): void
	{
		$mapper = $this->createMapper(OptionsImport::class);

		$this->assertNull($this->parseValid([...self::ValidImport, 'note' => 'N/A'], $mapper)->note);
		$this->assertNull($this->parseValid([...self::ValidImport, 'note' => ''], $mapper)->note);
		$this->assertSame('fragile', $this->parseValid([...self::ValidImport, 'note' => 'fragile'], $mapper)->note);
	}

	public function testCompileAsObjectTypeAcceptsOnlyInstances(): void
	{
		$mapper = $this->createMapper(OptionsParcel::class);
		$origin = new OptionsWarehouse();

		$parcel = $this->parseValid(['warehouse' => '{"code": "PRG-1"}', 'origin' => $origin], $mapper);
		$this->assertSame($origin, $parcel->origin);

		$failure = $this->assertFailure($this->parse(['warehouse' => '{"code": "PRG-1"}', 'origin' => ['code' => 'BRQ-1']], $mapper));
		$this->assertSame(['origin' => InvalidType::class], $this->issuesByPath($failure->getReports()));
	}

	public function testContextFactoryContextIsUsedForNestedMappers(): void
	{
		$row = $this->parseValid(['count' => '42', 'cell' => ['value' => '1.5']], $this->createMapper(OptionsLenientRow::class));

		$this->assertSame(42, $row->count);
		$this->assertSame(1.5, $row->cell->value);
	}

	public function testContextFactoryKeepsCollectErrors(): void
	{
		$failure = $this->assertFailure($this->parse(
			['count' => 'many', 'cell' => ['value' => 'half']],
			$this->createMapper(OptionsLenientRow::class),
			collectErrors: true,
		));

		$this->assertEquals([
			'count' => InvalidType::class,
			'cell.value' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
	}

}

final class OptionsImport
{

	/** @var list<string> */
	#[CompilePropertyOptions(before: [OptionsImport::class, 'splitTags'])]
	public array $tags = [];

	#[CompilePropertyOptions(typeConverters: new TypeConverters(int: new LenientNumberConverter()))]
	public int $quantity;

	public int $strictQuantity;

	#[CompilePropertyOptions(typeConverters: new TypeConverters(bool: new LenientBoolConverter(['yes'], ['no'])))]
	public bool $inStock;

	#[CompilePropertyOptions(nullValues: ['', 'N/A'])]
	public ?string $note;

	public static function splitTags(mixed $valueToParse, TypeContext $context): mixed
	{
		if (is_string($valueToParse)) {
			return explode(',', $valueToParse);
		}

		return $valueToParse;
	}

}

final class OptionsParcel
{

	#[CompilePropertyOptions(before: [OptionsParcel::class, 'decodeJson'])]
	public OptionsWarehouse $warehouse;

	#[CompilePropertyOptions(compileAsObjectType: true)]
	public ?OptionsWarehouse $origin = null;

	public static function decodeJson(mixed $valueToParse, TypeContext $context): mixed
	{
		if (is_string($valueToParse)) {
			return json_decode($valueToParse, true, flags: JSON_THROW_ON_ERROR);
		}

		return $valueToParse;
	}

}

final class OptionsWarehouse
{

	public string $code;

}

#[CompileObjectMapper(contextFactory: 'createContext')]
final class OptionsLenientRow
{

	public int $count;

	public OptionsLenientCell $cell;

	public static function createContext(TypeContext $context): TypeContext
	{
		return $context->withConversionStrategy(ConversionStrategyFactory::lenient());
	}

}

final class OptionsLenientCell
{

	public float $value;

}
