<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup;

/**
 * Grandfather-father-son rotation.
 *
 * For the last N days, ISO weeks and months that have at least one backup,
 * the newest backup of each is kept. The newest backup overall is always
 * kept. Everything else can be deleted.
 */
final class RotationPolicy
{
    public function __construct(
        public readonly int $daily = 7,
        public readonly int $weekly = 4,
        public readonly int $monthly = 6,
    ) {}

    /**
     * @param  array<string, mixed>  $keep  ['daily' => 7, 'weekly' => 4, 'monthly' => 6]
     */
    public static function fromConfig(array $keep): self
    {
        return new self(
            max(0, (int) ($keep['daily'] ?? 7)),
            max(0, (int) ($keep['weekly'] ?? 4)),
            max(0, (int) ($keep['monthly'] ?? 6)),
        );
    }

    /**
     * Split backups into the ones to keep and the ones to delete.
     *
     * @param  iterable<int, Backup>  $backups
     * @return array{keep: list<Backup>, delete: list<Backup>}
     */
    public function apply(iterable $backups): array
    {
        $sorted = [...$backups];
        usort($sorted, static fn (Backup $a, Backup $b): int => [$b->createdAt->getTimestamp(), $b->path] <=> [$a->createdAt->getTimestamp(), $a->path]);

        if ($sorted === []) {
            return ['keep' => [], 'delete' => []];
        }

        $keep = [$sorted[0]->path => true];

        foreach (['Y-m-d' => $this->daily, 'o-W' => $this->weekly, 'Y-m' => $this->monthly] as $format => $limit) {
            $seen = [];

            foreach ($sorted as $backup) {
                if (count($seen) >= $limit) {
                    break;
                }

                $bucket = $backup->createdAt->format($format);

                if (! isset($seen[$bucket])) {
                    $seen[$bucket] = true;
                    $keep[$backup->path] = true;
                }
            }
        }

        $result = ['keep' => [], 'delete' => []];

        foreach ($sorted as $backup) {
            $result[isset($keep[$backup->path]) ? 'keep' : 'delete'][] = $backup;
        }

        return $result;
    }
}
