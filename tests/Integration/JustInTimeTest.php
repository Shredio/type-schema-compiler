<?php declare(strict_types = 1);

namespace Tests\Integration;

use Shredio\TypeSchema\Config\TypeConfig;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Issue\ErrorCategory;
use Shredio\TypeSchema\Issue\ExtraKey;
use Shredio\TypeSchema\Issue\InvalidType;
use Shredio\TypeSchema\Issue\MissingKey;
use Shredio\TypeSchema\Issue\NotAllowedValue;
use Shredio\TypeSchema\TypeSchema;
use Shredio\TypeSchema\TypeSchemaProcessor;

final class JustInTimeTest extends IntegrationTestCase
{

	public function testJitMapperParsesNestedObjectsWithNotices(): void
	{
		$result = $this->assertSuccess($this->parse(
			[
				'id' => 1,
				'status' => 'open',
				'reporter' => ['name' => 'John', 'email' => 'john@example.com'],
				'comments' => [['text' => 'First'], ['text' => 'Second', 'likes' => 3]],
			],
			TypeSchema::get()->mapper(JitTicket::class),
			config: new TypeConfig(classMapperProvider: $this->createObjectMapperProvider()),
		));

		$ticket = $result->value;
		$this->assertInstanceOf(JitTicket::class, $ticket);
		$this->assertSame(1, $ticket->id);
		$this->assertSame(JitStatus::Open, $ticket->status);
		$this->assertSame('John', $ticket->reporter->name);
		$this->assertCount(2, $ticket->comments);
		$this->assertSame('Second', $ticket->comments[1]->text);
		$this->assertEquals([
			'reporter.email' => ExtraKey::class,
			'comments.[1].likes' => ExtraKey::class,
		], $this->issuesByPath($result->getNoticeReports()));
	}

	public function testJitMapperReportsErrorsWithFullPaths(): void
	{
		$failure = $this->assertFailure($this->parse(
			[
				'id' => 1,
				'status' => 'pending',
				'reporter' => [],
				'comments' => [['text' => 'First', 'likes' => 3], ['text' => null]],
			],
			TypeSchema::get()->mapper(JitTicket::class),
			collectErrors: true,
			config: new TypeConfig(classMapperProvider: $this->createObjectMapperProvider()),
		));

		$this->assertEquals([
			'status' => NotAllowedValue::class,
			'reporter.name' => MissingKey::class,
			'comments.[1].text' => InvalidType::class,
		], $this->issuesByPath($failure->getReports()));
		$this->assertSame(['comments.[0].likes' => ExtraKey::class], $this->issuesByPath($failure->getNoticeReports()));
		$this->assertSame(ErrorCategory::Structural, $failure->getCategory());
	}

	public function testJitMapperTreatsNoticesAsErrorsInProcess(): void
	{
		$processor = TypeSchemaProcessor::createDefault(ConversionStrategyFactory::json(), $this->createObjectMapperProvider());
		$type = TypeSchema::get()->mapper(JitTicket::class);
		$data = ['id' => 1, 'status' => 'closed', 'reporter' => ['name' => 'John']];

		$ticket = $processor->process($data, $type);
		$this->assertSame(JitStatus::Closed, $ticket->status);
		$this->assertSame([], $ticket->comments);

		$exception = $this->catchAssertException(static fn (): mixed => $processor->process([...$data, 'priority' => 'high'], $type));
		$this->assertSame(['priority' => ExtraKey::class], $this->issuesByPath($exception->getErrors()));
		$this->assertFalse($processor->matches([...$data, 'priority' => 'high'], $type));
	}

}

enum JitStatus: string
{

	case Open = 'open';
	case Closed = 'closed';

}

final class JitTicket
{

	/**
	 * @param list<JitComment> $comments
	 */
	public function __construct(
		public readonly int $id,
		public readonly JitStatus $status,
		public readonly JitUser $reporter,
		public readonly array $comments = [],
	)
	{
	}

}

final class JitUser
{

	public string $name;

}

final class JitComment
{

	public function __construct(
		public readonly string $text,
	)
	{
	}

}
