<?php

declare(strict_types=1);

namespace FCToernooiTest;

use App\Exceptions\DomainRecordBeingCalculatedException;
use App\Exceptions\DomainRecordNotFoundException;
use App\GuzzleClient;
use FCToernooi\CacheService;
use FCToernooiTest\TestHelper\CompetitionCreator;
use FCToernooiTest\TestHelper\StructureEditorCreator;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use JMS\Serializer\SerializerInterface;
use Memcached;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Sports\Round\Number\InputConfigurationCreator;
use SportsHelpers\SportRange;
use SportsPlanning\Input;
use SportsPlanning\Planning;
use SportsPlanning\PlanningRefereeInfo;

final class GuzzleClientTest extends TestCase
{
    use CompetitionCreator;
    use StructureEditorCreator;

    /**
     * @return iterable<string, array{list<int>, bool, bool}>
     */
    public static function planningResponses(): iterable
    {
        yield 'calculating registers competition' => [[202], true, true];
        yield 'missing registers competition' => [[204], true, true];
        yield 'ready then calculating remains registered' => [[200, 202], true, true];
        yield 'ready then missing remains registered' => [[200, 204], true, true];
        yield 'all ready clears registration' => [[200, 200], true, false];
        yield 'listener calculating preserves registration' => [[202], false, true];
        yield 'listener missing preserves registration' => [[204], false, true];
        yield 'listener ready leaves removal to writer' => [[200, 200], false, true];
    }

    /**
     * @param list<int> $statuses
     */
    #[DataProvider('planningResponses')]
    public function testWaitingCompetitionTracking(array $statuses, bool $updateCache, bool $waiting): void
    {
        $competition = $this->createCompetition();
        $competition->setId(29939);
        $structure = $this->createStructureEditor()->create($competition, [4]);
        $roundNumber = $structure->getFirstRoundNumber();
        $configuration = (new InputConfigurationCreator())->create(
            $roundNumber,
            new PlanningRefereeInfo($roundNumber->getRefereeInfo())
        );
        $planning = new Planning(new Input($configuration), new SportRange(1, 1), 0);

        $cacheKey = 'test-' . CacheService::RoundNumberWithoutPlanningCacheId;
        $initiallyWaiting = !$updateCache || count($statuses) > 1;
        $competitionIds = $initiallyWaiting ? [29939 => 29939] : [];
        $memcached = $this->createMock(Memcached::class);
        $memcached->expects($updateCache ? self::once() : self::never())
            ->method('get')->with($cacheKey)->willReturnCallback(
            function () use (&$competitionIds): array {
                return $competitionIds;
            }
        );
        $memcached->expects($updateCache ? self::once() : self::never())
            ->method('set')->with($cacheKey, self::isArray())
            ->willReturnCallback(function (string $key, array $value) use (&$competitionIds): bool {
                $competitionIds = $value;
                return true;
            });

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('{}');
        $serializer->method('deserialize')->willReturn($planning);
        $client = new GuzzleClient(
            'https://scheduler.invalid/v1/',
            'test-key',
            new CacheService($memcached, 'test'),
            $serializer,
            new NullLogger()
        );
        $handler = new MockHandler(array_map(
            static fn (int $status): Response => new Response($status, [], '{}'),
            $statuses
        ));
        (new ReflectionProperty(GuzzleClient::class, 'client'))->setValue(
            $client,
            new Client(['handler' => HandlerStack::create($handler)])
        );

        $lastStatus = $statuses[count($statuses) - 1];
        try {
            $result = $client->getRoundNumbersWithPlanning(
                $competition,
                array_fill(0, count($statuses), $roundNumber),
                $updateCache
            );
            self::assertSame(200, $lastStatus);
            self::assertCount(count($statuses), $result);
        } catch (DomainRecordBeingCalculatedException $exception) {
            self::assertSame(202, $lastStatus);
        } catch (DomainRecordNotFoundException $exception) {
            self::assertSame(204, $lastStatus);
        }

        self::assertSame($waiting, array_key_exists(29939, $competitionIds));
        self::assertSame(0, $handler->count());
    }
}
