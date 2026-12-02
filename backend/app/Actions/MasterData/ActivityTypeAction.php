<?php

namespace App\Actions\MasterData;

use App\Models\ActivityType;
use App\Support\SimrsBasicDataConnection;
use Illuminate\Validation\ValidationException;

final class ActivityTypeAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): ActivityType
    {
        return $this->executor->create(
            ActivityType::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_kegiatan', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(ActivityType $activityType, array $columns): ActivityType
    {
        return SimrsBasicDataConnection::transactionFor('ref_jenis_kegiatan', function () use ($activityType, $columns): ActivityType {
            $locked = ActivityType::query()
                ->whereKey($activityType->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $newParentId = $columns['parent_id'] ?? null;
            if ($newParentId !== null) {
                $parentInt = (int) $newParentId;
                if ($parentInt === (int) $locked->id) {
                    throw ValidationException::withMessages([
                        'parent_id' => ['Jenis kegiatan tidak boleh menjadi induk untuk dirinya sendiri.'],
                    ]);
                }

                if ($this->isDescendant($locked, $parentInt)) {
                    throw ValidationException::withMessages([
                        'parent_id' => ['Induk tidak boleh berupa turunan dari jenis kegiatan ini sendiri.'],
                    ]);
                }
            }

            $locked->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->fresh() ?? $locked;
        });
    }

    public function delete(ActivityType $activityType): void
    {
        $this->executor->delete(
            $activityType,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_jenis_kegiatan', $cb);
            },
            function (ActivityType $locked): void {
                if (
                    $locked->children()->lockForUpdate()->exists()
                    || $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'radiology_groups', 'column' => 'activity_type_id'],
                        ['table' => 'ref_grup_rad', 'column' => 'id_jenis_kegiatan', 'legacy' => true],
                        ['table' => 'ref_grup_rad', 'column' => 'id_jenis_kegiatan'],
                    ])
                ) {
                    throw ValidationException::withMessages([
                        'id' => ['Jenis kegiatan tidak dapat dihapus karena masih memiliki sub-kegiatan atau digunakan oleh grup radiologi.'],
                    ]);
                }
            },
        );
    }

    private function isDescendant(ActivityType $root, int $candidateParentId): bool
    {
        $visited = [(int) $root->id => true];
        $queue = $root->children()->pluck('id')->all();

        while ($queue !== []) {
            $currentId = (int) array_shift($queue);
            if ($currentId === $candidateParentId) {
                return true;
            }
            if (isset($visited[$currentId])) {
                continue;
            }
            $visited[$currentId] = true;

            foreach (ActivityType::query()->where('parent_id', $currentId)->pluck('id') as $childId) {
                $queue[] = $childId;
            }
        }

        return false;
    }
}
