<?php

namespace Database\Factories;

use App\Models\Logbook;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Logbook>
 */
class LogbookFactory extends Factory
{
    protected $model = Logbook::class;

    public function definition(): array
    {
        return [
            'student_id' => StudentProfile::factory(),
            'date' => now()->toDateString(),
            'status' => Logbook::STATUS_PENDING,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Logbook $logbook) {
            if ($logbook->activities()->doesntExist()) {
                $logbook->activities()->create([
                    'activity' => fake()->sentence(6),
                    'result' => fake()->sentence(4),
                    'sort_order' => 1,
                ]);
            }
        });
    }

    public function withActivities(array $activities): static
    {
        return $this->afterCreating(function (Logbook $logbook) use ($activities) {
            $logbook->activities()->delete();

            foreach (array_values($activities) as $index => $item) {
                $logbook->activities()->create([
                    'activity' => is_array($item) ? $item['activity'] : $item,
                    'result' => is_array($item) ? ($item['result'] ?? null) : null,
                    'sort_order' => $index + 1,
                ]);
            }
        });
    }

    public function onDate(string $date): static
    {
        return $this->state(fn (array $attributes) => ['date' => $date]);
    }

    public function approved(?int $reviewedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Logbook::STATUS_APPROVED,
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(?int $reviewedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Logbook::STATUS_REJECTED,
            'review_note' => 'Mohon lengkapi uraian kegiatan.',
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }
}
