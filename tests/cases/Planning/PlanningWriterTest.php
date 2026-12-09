<?php

declare(strict_types=1);

namespace FCToernooiTest\Planning;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use FCToernooi\CacheService;
use FCToernooi\Planning\PlanningWriter;
use FCToernooi\Tournament;
use FCToernooiTest\TestHelper\CompetitionCreator;
use Memcached;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sports\Round\Number as RoundNumber;

final class PlanningWriterTest extends TestCase
{
    use CompetitionCreator;

    public function testSuccessfulWriteInvalidatesStructureAfterCommit(): void
    {
        $competition = $this->createCompetition();
        $competition->setId(29939);
        $tournament = new Tournament('test', $competition);
        $tournament->setId(29936);

        $committed = false;
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('commit')->willReturnCallback(
            static function () use (&$committed): void {
                $committed = true;
            }
        );
        $connection->expects(self::never())->method('rollBack');
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('getClassMetadata')->willReturn(new ClassMetadata(RoundNumber::class));

        $memcached = $this->createMock(Memcached::class);
        $memcached->expects(self::once())->method('delete')
            ->with('test-' . CacheService::StructureCacheIdPrefix . '29936')
            ->willReturnCallback(static function () use (&$committed): bool {
                self::assertTrue($committed);
                return true;
            });
        $memcached->expects(self::once())->method('get')
            ->with('test-' . CacheService::RoundNumberWithoutPlanningCacheId)
            ->willReturn([29939 => 29939, 29943 => 29943]);
        $memcached->expects(self::once())->method('set')
            ->with('test-' . CacheService::RoundNumberWithoutPlanningCacheId, [29943 => 29943])
            ->willReturn(true);

        $writer = new PlanningWriter(
            new CacheService($memcached, 'test'),
            $entityManager,
            new NullLogger()
        );
        $writer->write($tournament, []);
    }
}
