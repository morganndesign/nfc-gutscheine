<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Enums\LoyaltyProgramType;
use App\Exceptions\Domain\LoyaltyProgramUnavailableException;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Services\Audit\AuditLogger;
use App\Services\Wallet\WalletUpdates;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A restaurant's loyalty programs and their rewards. The type of a program never changes once it exists (stamps
 * stay stamps); everything else, including the rewards, can.
 */
final class LoyaltyProgramService
{
    /** Fields a program takes from the dashboard (type only when it is created). */
    public const FIELDS = [
        'name', 'description', 'stamps_required', 'points_per_unit', 'welcome_bonus', 'color', 'join_enabled',
        'ask_phone', 'ask_birthday', 'terms', 'birthday_message', 'winback_message', 'winback_days', 'location_lat', 'location_lng', 'location_text',
        'text_color', 'stamp_color', 'show_name', 'logo_scale', 'strip_position', ...LoyaltyProgram::INFO,
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated, with `type` and optional `rewards` [{name, description?, cost}]
     */
    public function create(Actor $actor, array $data): LoyaltyProgram
    {
        return DB::transaction(function () use ($actor, $data): LoyaltyProgram {
            $type = LoyaltyProgramType::from((string) $data['type']);
            $program = new LoyaltyProgram;
            $program->fill(array_intersect_key($data, array_flip(self::FIELDS)));
            $program->type = $type;
            $this->normalise($program);
            $program->join_code = $this->newJoinCode();
            $program->save();

            /** @var list<array{name: string, description?: string|null, cost: int}> $rewards */
            $rewards = $data['rewards'] ?? [];
            foreach ($rewards as $reward) {
                $this->addReward($actor, $program, $reward, audit: false);
            }
            // A stamp card without a reward of its own gets "a full card" as its reward.
            if ($rewards === [] && $type === LoyaltyProgramType::Stamps) {
                $this->addReward($actor, $program, ['name' => $program->name, 'cost' => (int) $program->stamps_required], audit: false);
            }

            $this->audit->log('loyalty.program_created', $actor, $program, null, $program->only(['type', 'name', 'stamps_required', 'points_per_unit']));

            return $program->load('rewards');
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Actor $actor, LoyaltyProgram $program, array $data): LoyaltyProgram
    {
        $old = $program->only(self::FIELDS);
        $program->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        $this->normalise($program);
        if ($program->isDirty()) {
            $changed = array_keys($program->getDirty());
            $program->save();
            $this->audit->log('loyalty.program_updated', $actor, $program, array_intersect_key($old, array_flip($changed)), $program->only($changed));
        }

        return $program->load('rewards');
    }

    /** Archived: no new members, no new stamps; the cards and their history stay. */
    public function archive(Actor $actor, LoyaltyProgram $program): LoyaltyProgram
    {
        if ($program->isActive()) {
            $program->status = LoyaltyProgram::STATUS_ARCHIVED;
            $program->save();
            $this->audit->log('loyalty.program_archived', $actor, $program, ['status' => LoyaltyProgram::STATUS_ACTIVE], ['status' => LoyaltyProgram::STATUS_ARCHIVED]);
            // Every pass of the restaurant: the program's own passes go grey, and with one card on it drops off the
            // guests' combined cards (person, 2026-12-19).
            LoyaltyCard::query()->withoutGlobalScopes()->where('restaurant_id', $program->restaurant_id)->select('id')
                ->chunkById(200, static function ($cards): void {
                    WalletUpdates::cardsChanged(array_values($cards->map(static fn (LoyaltyCard $c): string => (string) $c->getKey())->all()));
                });
        }

        return $program->load('rewards');
    }

    /**
     * @param  array{name: string, description?: string|null, cost: int}  $data
     */
    public function addReward(Actor $actor, LoyaltyProgram $program, array $data, bool $audit = true): LoyaltyReward
    {
        if (! $program->isActive()) {
            throw new LoyaltyProgramUnavailableException;
        }
        $reward = new LoyaltyReward;
        $reward->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'cost' => (int) $data['cost']]);
        $reward->program_id = $program->getKey();
        $reward->restaurant_id = $program->restaurant_id;
        $reward->save();

        if ($audit) {
            $this->audit->log('loyalty.reward_created', $actor, $reward, null, $reward->only(['program_id', 'name', 'cost']));
        }

        return $reward;
    }

    /** @param  array<string, mixed>  $data  name, description, cost, active */
    public function updateReward(Actor $actor, LoyaltyReward $reward, array $data): LoyaltyReward
    {
        $old = $reward->only(['name', 'description', 'cost', 'active']);
        $reward->fill(array_intersect_key($data, array_flip(['name', 'description', 'cost', 'active'])));
        if ($reward->isDirty()) {
            $changed = array_keys($reward->getDirty());
            $reward->save();
            $this->audit->log('loyalty.reward_updated', $actor, $reward, array_intersect_key($old, array_flip($changed)), $reward->only($changed));
        }

        return $reward;
    }

    /**
     * Removes a reward the owner added by mistake or no longer offers. The program's first reward stays, so a program
     * always has one (person's decision 2026-12-18: "the first stays valid, the others can be deleted"). Past
     * redemptions keep the reward's name on their event, so the history reads the same after a delete.
     */
    public function deleteReward(Actor $actor, LoyaltyReward $reward): void
    {
        if ($reward->getKey() === self::firstRewardId((string) $reward->program_id)) {
            throw ValidationException::withMessages(['reward' => __('loyalty.first_reward_stays')]);
        }

        $old = $reward->only(['program_id', 'name', 'cost', 'active']);
        $reward->delete();
        $this->audit->log('loyalty.reward_deleted', $actor, $reward, $old, null);
    }

    /** The reward a program was created with (oldest; UUIDv7 ids break a tie within the same second). */
    public static function firstRewardId(string $programId): ?string
    {
        $id = LoyaltyReward::query()->withoutGlobalScopes()->where('program_id', $programId)
            ->orderBy('created_at')->orderBy('id')->value('id');

        return $id === null ? null : (string) $id;
    }

    /** The fields of the other type stay empty, so a program is never half stamps, half points. */
    private function normalise(LoyaltyProgram $program): void
    {
        if ($program->type === LoyaltyProgramType::Stamps) {
            $program->points_per_unit = null;
        } else {
            $program->stamps_required = null;
        }
        $program->color = strtoupper($program->color);
        foreach (['text_color', 'stamp_color'] as $color) {
            $value = $program->getAttribute($color);
            $program->setAttribute($color, is_string($value) && $value !== '' ? strtoupper($value) : null);
        }
        foreach (['birthday_message', 'winback_message', 'location_text', ...LoyaltyProgram::INFO] as $text) {
            $value = $program->getAttribute($text);
            $program->setAttribute($text, is_string($value) && trim($value) !== '' ? trim($value) : null);
        }
        if ($program->location_lat === null || $program->location_lng === null) {
            $program->location_lat = null;
            $program->location_lng = null;
            $program->location_text = null;
        } else {
            $program->location_lat = round((float) $program->location_lat, 6);
            $program->location_lng = round((float) $program->location_lng, 6);
        }
    }

    private function newJoinCode(): string
    {
        do {
            $code = Str::lower(Str::random(10));
        } while (LoyaltyProgram::query()->withoutGlobalScopes()->where('join_code', $code)->exists());

        return $code;
    }
}
