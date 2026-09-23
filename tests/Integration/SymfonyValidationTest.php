<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Config\TypeConfig;
use Shredio\TypeSchema\Issue\CustomIssue;
use Shredio\TypeSchema\Issue\ErrorCategory;
use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchema\Symfony\SymfonySchemaValidator;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;

final class SymfonyValidationTest extends IntegrationTestCase
{

	public function testValidValuesPassConstraints(): void
	{
		$trip = $this->parseValid(
			['name' => 'Alps', 'stops' => [['city' => 'Innsbruck'], ['city' => 'Bolzano']]],
			$this->createMapper(ValidatedTrip::class),
			$this->createValidatorConfig(),
		);

		$this->assertSame('Alps', $trip->name);
		$this->assertCount(2, $trip->stops);
		$this->assertInstanceOf(ValidatedStop::class, $trip->stops[1]);
	}

	public function testConstraintViolationIsCustomIssue(): void
	{
		$failure = $this->assertFailure($this->parse(
			['name' => 'Al'],
			$this->createMapper(ValidatedTrip::class),
			config: $this->createValidatorConfig(),
		));

		$reports = $failure->getReports();
		$this->assertSame(['name' => CustomIssue::class], $this->issuesByPath($reports));
		$this->assertSame('This value is too short. It should have 3 characters or more.', (string) $reports[0]->message);
		$this->assertSame(ErrorCategory::Validation, $failure->getCategory());
	}

	public function testConstraintsAreNotEvaluatedForInvalidType(): void
	{
		$failure = $this->assertFailure($this->parse(
			['name' => 42],
			$this->createMapper(ValidatedTrip::class),
			config: $this->createValidatorConfig(),
		));

		$this->assertSame(['name' => InvalidType::class], $this->issuesByPath($failure->getReports()));
	}

	public function testConstraintViolationIsKeptTogetherWithNoticesOfValidatedValue(): void
	{
		$failure = $this->assertFailure($this->parse([
			'name' => 'Alps',
			'stops' => [['city' => 'Innsbruck', 'country' => 'AT'], ['city' => 'Bolzano'], ['city' => 'Verona']],
		], $this->createMapper(ValidatedTrip::class), config: $this->createValidatorConfig()));

		$this->assertSame(['stops' => CustomIssue::class], $this->issuesByPath($failure->getReports()));
		$this->assertSame(['stops.[0].country' => ExtraKey::class], $this->issuesByPath($failure->getNoticeReports()));
		$this->assertSame(ErrorCategory::Validation, $failure->getCategory());

		$failure = $failure->withNoticesAsErrors();
		$this->assertEquals([
			'stops' => CustomIssue::class,
			'stops.[0].country' => ExtraKey::class,
		], $this->issuesByPath($failure->getReports()));
		$this->assertSame(ErrorCategory::Structural, $failure->getCategory());
	}

	public function testConstraintViolationsAreCollectedWithNotices(): void
	{
		$failure = $this->assertFailure($this->parse(
			['name' => 'Al', 'stops' => [['city' => 'Innsbruck', 'country' => 'AT']], 'season' => 'winter'],
			$this->createMapper(ValidatedTrip::class),
			collectErrors: true,
			config: $this->createValidatorConfig(),
		));

		$this->assertSame(['name' => CustomIssue::class], $this->issuesByPath($failure->getReports()));
		$this->assertEquals([
			'stops.[0].country' => ExtraKey::class,
			'season' => ExtraKey::class,
		], $this->issuesByPath($failure->getNoticeReports()));
	}

	private function createValidatorConfig(): TypeConfig
	{
		$validator = Validation::createValidatorBuilder()
			->enableAttributeMapping()
			->getValidator();

		return new TypeConfig(options: TypeConfig::buildOptions([
			new SymfonySchemaValidator($validator),
		]));
	}

}

final class ValidatedTrip
{

	/**
	 * @param list<ValidatedStop> $stops
	 */
	public function __construct(
		#[Assert\Length(min: 3)]
		public readonly string $name,
		#[Assert\Count(max: 2)]
		public readonly array $stops = [],
	)
	{
	}

}

final class ValidatedStop
{

	public function __construct(
		public readonly string $city,
	)
	{
	}

}
