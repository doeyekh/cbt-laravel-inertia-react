<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['school_id', 'code', 'name', 'building', 'floor', 'capacity', 'pic_id', 'is_active'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'pic_id' => 'integer',
            'is_active' => 'boolean',
            'capacity' => 'integer',
        ];
    }

    /**
     * Get the school that owns this exam room.
     *
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Get the person in charge (PIC) of this room.
     *
     * @return BelongsTo<User, $this>
     */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    /**
     * Get the exam schedules that use this room.
     *
     * @return HasMany<ExamSchedule, $this>
     */
    public function examSchedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class);
    }

    /**
     * Build the query for users eligible to be a room PIC.
     *
     * Eligible users are active teachers (gurus) of the school, active school
     * administrators (administrators attached to the school), and the user
     * designated as the school's admin.
     *
     * @param  int|array<int, int>  $schoolIds
     * @return Builder<User>
     */
    public static function eligiblePicQuery(int|array $schoolIds): Builder
    {
        $schoolIds = (array) $schoolIds;

        return User::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->where(function (Builder $query) use ($schoolIds): void {
                $query->where(function (Builder $query) use ($schoolIds): void {
                    $query->whereIn('school_id', $schoolIds)
                        ->whereIn('role', [
                            UserRole::Guru->value,
                            UserRole::Administrator->value,
                        ]);
                })->orWhereIn('id', School::query()
                    ->whereIn('id', $schoolIds)
                    ->whereNotNull('admin_id')
                    ->select('admin_id'));
            });
    }
}
