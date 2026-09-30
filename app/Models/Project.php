<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * `key` is derived from `repo_url` by ProjectKey and is never typed in by hand, or it drifts from
 * the origin clients resolve it from.
 */
#[Fillable(['key', 'name', 'repo_url', 'description', 'is_active', 'is_private'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults, so a project answers is_active and is_private right after it is created.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'is_private' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_private' => 'boolean',
            // isVisibleTo() and ProjectPolicy::setPrivacy compare it strictly with a user id.
            'created_by' => 'integer',
        ];
    }

    /**
     * The one visibility rule every surface applies (ADR-006); keep visibleTo() in step with it.
     */
    public function isVisibleTo(?User $user): bool
    {
        return ! $this->is_private || ($user !== null && $this->created_by === $user->getKey());
    }

    /**
     * @return BelongsToMany<KeyType, $this, ProjectKeyType>
     */
    public function keyTypes(): BelongsToMany
    {
        return $this->belongsToMany(KeyType::class, 'project_key_type')
            ->using(ProjectKeyType::class)
            ->withPivot(['id', 'seed_sequence', 'last_sequence', 'is_enabled'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Identifier, $this>
     */
    public function identifiers(): HasMany
    {
        return $this->hasMany(Identifier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * No user sees public projects only.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where($query->qualifyColumn('is_private'), false)
            ->when($user, fn (Builder $own, User $user) => $own->orWhere($query->qualifyColumn('created_by'), $user->getKey())));
    }
}
