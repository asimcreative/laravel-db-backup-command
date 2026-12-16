<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Unit;

use AsimCreative\DbBackup\Backup;
use AsimCreative\DbBackup\RotationPolicy;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class RotationPolicyTest extends TestCase
{
    public function test_it_keeps_the_newest_backup_per_day(): void
    {
        $result = (new RotationPolicy(2, 0, 0))->apply($this->backups([
            '2026-12-16 02:00', '2026-12-16 14:00', '2026-12-15 02:00', '2026-12-15 14:00', '2026-12-14 02:00',
        ]));

        $this->assertSame(['2026-12-16 14:00', '2026-12-15 14:00'], $this->dates($result['keep']));
        $this->assertSame(['2026-12-16 02:00', '2026-12-15 02:00', '2026-12-14 02:00'], $this->dates($result['delete']));
    }

    public function test_daily_weekly_and_monthly_buckets_combine(): void
    {
        // One backup a day at 01:00 for 120 days.
        $dates = [];
        $day = CarbonImmutable::parse('2026-12-16 01:00');

        for ($i = 0; $i < 120; $i++) {
            $dates[] = $day->subDays($i)->format('Y-m-d H:i');
        }

        $result = (new RotationPolicy(7, 4, 3))->apply($this->backups($dates));
        $keep = $this->dates($result['keep']);

        // 7 days: Dec 10..16
        foreach (range(10, 16) as $d) {
            $this->assertContains(sprintf('2026-12-%02d 01:00', $d), $keep);
        }

        // 4 ISO weeks: newest of each is a Sunday, except the current week.
        $this->assertContains('2026-12-13 01:00', $keep);
        $this->assertContains('2026-12-06 01:00', $keep);
        $this->assertContains('2026-11-29 01:00', $keep);

        // 3 months: newest of Dec, Nov and Oct.
        $this->assertContains('2026-11-30 01:00', $keep);
        $this->assertContains('2026-10-31 01:00', $keep);
        $this->assertNotContains('2026-09-30 01:00', $keep);

        // 7 daily + Dec 6 and Nov 29 (weekly) + Nov 30 and Oct 31 (monthly).
        $this->assertCount(11, $keep);
        $this->assertCount(120, [...$result['keep'], ...$result['delete']]);
    }

    public function test_the_newest_backup_is_always_kept(): void
    {
        $result = (new RotationPolicy(0, 0, 0))->apply($this->backups(['2026-12-01 00:00', '2026-12-16 00:00']));

        $this->assertSame(['2026-12-16 00:00'], $this->dates($result['keep']));
        $this->assertSame(['2026-12-01 00:00'], $this->dates($result['delete']));
    }

    public function test_gaps_do_not_count_as_days(): void
    {
        $result = (new RotationPolicy(3, 0, 0))->apply($this->backups(['2026-12-16 00:00', '2026-12-01 00:00', '2026-11-01 00:00', '2026-10-01 00:00']));

        $this->assertSame(['2026-12-16 00:00', '2026-12-01 00:00', '2026-11-01 00:00'], $this->dates($result['keep']));
    }

    public function test_empty_input_and_config_defaults(): void
    {
        $this->assertSame(['keep' => [], 'delete' => []], (new RotationPolicy)->apply([]));

        $policy = RotationPolicy::fromConfig(['daily' => '3', 'weekly' => -2]);
        $this->assertSame([3, 0, 6], [$policy->daily, $policy->weekly, $policy->monthly]);
    }

    /**
     * @param  list<string>  $dates
     * @return list<Backup>
     */
    private function backups(array $dates): array
    {
        return array_map(
            static fn (string $date): Backup => new Backup('local', 'mysql-'.str_replace([' ', ':'], ['-', ''], $date).'00.sql.gz', 'mysql', CarbonImmutable::parse($date)),
            $dates,
        );
    }

    /**
     * @param  list<Backup>  $backups
     * @return list<string>
     */
    private function dates(array $backups): array
    {
        return array_map(static fn (Backup $backup): string => $backup->createdAt->format('Y-m-d H:i'), $backups);
    }
}
