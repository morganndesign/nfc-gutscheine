<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Enums\LoyaltyCardStatus;
use App\Enums\Module;
use App\Enums\RestaurantStatus;
use App\Exceptions\Domain\LoyaltyMessageLimitException;
use App\Exceptions\Domain\LoyaltyProgramUnavailableException;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyMessage;
use App\Models\LoyaltyProgram;
use App\Models\Restaurant;
use App\Models\WalletRegistration;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleService;
use App\Services\Wallet\WalletUpdates;
use App\Support\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Messages to loyalty members (Faza 3). A message is written onto each member's card; the Wallet pass shows the
 * latest one on its back with a lock-screen notification (Apple's changeMessage), and the guest's card page shows
 * it too. Google Wallet gets the same text as a message with a notification.
 */
final class LoyaltyMessageService
{
    /** Manual messages per program and day. */
    public const DAILY_LIMIT = 10;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ModuleService $modules,
    ) {}

    /**
     * How many members a message to this audience would reach, and how many of them have the card in Wallet.
     *
     * @return array{members: int, wallet: int}
     */
    public function reach(LoyaltyProgram $program, string $audience): array
    {
        $cards = $this->audience($program, $audience);

        return [
            'members' => (clone $cards)->count(),
            'wallet' => $this->inWallet(clone $cards),
        ];
    }

    public function send(Actor $actor, LoyaltyProgram $program, string $body, string $audience): LoyaltyMessage
    {
        if (! $program->isActive()) {
            throw new LoyaltyProgramUnavailableException;
        }
        $body = trim($body);
        $sentToday = LoyaltyMessage::query()
            ->where('program_id', $program->getKey())
            ->where('kind', LoyaltyMessage::KIND_MANUAL)
            ->where('created_at', '>=', Carbon::now()->subDay())
            ->count();
        if ($sentToday >= self::DAILY_LIMIT) {
            throw new LoyaltyMessageLimitException;
        }

        return DB::transaction(function () use ($actor, $program, $body, $audience): LoyaltyMessage {
            /** @var list<string> $ids */
            $ids = $this->audience($program, $audience)->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();
            $now = Carbon::now();
            foreach (array_chunk($ids, 500) as $chunk) {
                LoyaltyCard::query()->withoutGlobalScopes()->whereIn('id', $chunk)
                    ->update(['message' => $body, 'message_at' => $now, 'updated_at' => $now]);
            }
            $devices = $this->inWallet(LoyaltyCard::query()->withoutGlobalScopes()->whereIn('id', $ids));

            $message = new LoyaltyMessage;
            $message->forceFill([
                'restaurant_id' => $program->restaurant_id,
                'program_id' => $program->getKey(),
                'kind' => LoyaltyMessage::KIND_MANUAL,
                'audience' => $audience,
                'body' => $body,
                'recipients' => count($ids),
                'wallet_devices' => $devices,
                'user_id' => $actor->userId(),
            ])->save();

            $this->audit->log('loyalty.message_sent', $actor, $message, null, $message->only(['program_id', 'audience', 'recipients']));
            WalletUpdates::messageSent($ids);

            return $message;
        });
    }

    /**
     * Today's birthday greetings for every program that has one: once a year per card, with "{name}" replaced by
     * the guest's first name. A guest born on 29 February is greeted on the 28th in other years.
     */
    public function sendBirthdayGreetings(?Carbon $today = null): int
    {
        $today = ($today ?? Carbon::now())->copy()->startOfDay();
        $days = [$today->format('m-d')];
        if (! $today->isLeapYear() && $today->format('m-d') === '02-28') {
            $days[] = '02-29';
        }
        $greeted = 0;

        $programs = LoyaltyProgram::query()->withoutGlobalScopes()
            ->where('status', LoyaltyProgram::STATUS_ACTIVE)
            ->whereNotNull('birthday_message')
            ->where('birthday_message', '!=', '')
            ->get();

        foreach ($programs as $program) {
            $restaurant = Restaurant::query()->with('settings')->find($program->restaurant_id);
            if ($restaurant === null || $restaurant->status !== RestaurantStatus::Active || ! $this->modules->enabled(Module::Loyalty, $restaurant)) {
                continue;
            }

            $cards = LoyaltyCard::query()->withoutGlobalScopes()
                ->where('program_id', $program->getKey())
                ->where('status', LoyaltyCardStatus::Active->value)
                ->whereNotNull('birthday')
                ->where(static fn (Builder $q) => $q->whereNull('birthday_greeted_on')->orWhere('birthday_greeted_on', '<', $today->copy()->startOfYear()->toDateString()))
                ->get(['id', 'customer_id', 'birthday'])
                ->filter(static fn (LoyaltyCard $card): bool => $card->birthday !== null && in_array($card->birthday->format('m-d'), $days, true))
                ->values();
            if ($cards->isEmpty()) {
                continue;
            }

            $names = Customer::query()->withoutGlobalScopes()->withTrashed()->whereIn('id', $cards->pluck('customer_id'))->pluck('first_name', 'id');
            $now = Carbon::now();
            $ids = [];
            DB::transaction(function () use ($cards, $names, $program, $now, $today, &$ids): void {
                foreach ($cards as $card) {
                    $name = trim((string) ($names[$card->customer_id] ?? ''));
                    $text = trim(str_replace('{name}', $name, (string) $program->birthday_message));
                    $text = (string) preg_replace('/\s+([,!.?])/u', '$1', $text);
                    LoyaltyCard::query()->withoutGlobalScopes()->whereKey($card->getKey())->update([
                        'message' => mb_substr($text, 0, 500),
                        'message_at' => $now,
                        'birthday_greeted_on' => $today->toDateString(),
                        'updated_at' => $now,
                    ]);
                    $ids[] = (string) $card->getKey();
                }
                $message = new LoyaltyMessage;
                $message->forceFill([
                    'restaurant_id' => $program->restaurant_id,
                    'program_id' => $program->getKey(),
                    'kind' => LoyaltyMessage::KIND_BIRTHDAY,
                    'audience' => 'birthday',
                    'body' => (string) $program->birthday_message,
                    'recipients' => count($ids),
                    'wallet_devices' => $this->inWallet(LoyaltyCard::query()->withoutGlobalScopes()->whereIn('id', $ids)),
                ])->save();
                WalletUpdates::messageSent($ids);
            });
            $greeted += count($ids);
        }

        return $greeted;
    }

    /**
     * How many of these cards are in Apple Wallet (a registered iPhone) or Google Wallet.
     *
     * @param  Builder<LoyaltyCard>  $cards
     */
    private function inWallet(Builder $cards): int
    {
        return $cards->where(static fn (Builder $q) => $q
            ->whereNotNull('google_wallet_at')
            ->orWhereIn('id', WalletRegistration::query()->select('card_id')))
            ->count();
    }

    /** @return Builder<LoyaltyCard> */
    private function audience(LoyaltyProgram $program, string $audience): Builder
    {
        $query = LoyaltyCard::query()->withoutGlobalScopes()
            ->where('restaurant_id', $program->restaurant_id)
            ->where('program_id', $program->getKey())
            ->where('status', LoyaltyCardStatus::Active->value);

        if ($audience === LoyaltyMessage::AUDIENCE_INACTIVE) {
            $cutoff = Carbon::now()->subDays(LoyaltyMessage::INACTIVE_DAYS);
            $query->where(static fn (Builder $q) => $q
                ->where('last_visit_at', '<', $cutoff)
                ->orWhere(static fn (Builder $n) => $n->whereNull('last_visit_at')->where('created_at', '<', $cutoff)));
        } elseif ($audience === LoyaltyMessage::AUDIENCE_REWARD_READY) {
            $cheapest = $program->rewards()->withoutGlobalScopes()->where('active', true)->min('cost');
            if ($cheapest === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('balance', '>=', (int) $cheapest);
            }
        }

        return $query;
    }
}
