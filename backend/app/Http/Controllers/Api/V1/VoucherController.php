<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Data\IssueVoucherData;
use App\Enums\MediumStatus;
use App\Enums\VoucherKind;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Requests\Vouchers\StoreVoucherRequest;
use App\Http\Requests\Vouchers\UpdateVoucherRequest;
use App\Http\Requests\Vouchers\VoucherIndexRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\VoucherResource;
use App\Models\Card;
use App\Models\LoyaltyCard;
use App\Models\Medium;
use App\Models\Voucher;
use App\Services\Dashboard\InsightsService;
use App\Services\Exports\CsvExporter;
use App\Services\Loyalty\OneCard;
use App\Services\Vouchers\GiftDeliveryService;
use App\Services\Vouchers\GiftService;
use App\Services\Vouchers\QrCodeService;
use App\Services\Vouchers\VoucherService;
use App\Support\Actor;
use App\Support\VoucherNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class VoucherController extends Controller
{
    public function __construct(private readonly VoucherService $vouchers) {}

    public function index(VoucherIndexRequest $request): AnonymousResourceCollection
    {
        $vouchers = $this->filteredQuery($request)
            ->with(['customer', 'media'])
            ->paginate($this->perPage($request))
            ->withQueryString();

        return VoucherResource::collection($vouchers);
    }

    /**
     * Sells a digital voucher. The response carries the printable QR once (`printable.payload` and its SVG);
     * it is never stored and cannot be fetched again. The print sheet shows the QR and the restaurant, never
     * the voucher number.
     */
    public function store(StoreVoucherRequest $request, QrCodeService $qr): JsonResponse
    {
        $key = (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE);
        $giftEmail = $request->validated('gift_email');
        $data = IssueVoucherData::fromArray($request->validated(), $key);
        $walletCard = null;
        if ($request->boolean('onto_wallet_card') && ! (is_string($giftEmail) && $giftEmail !== '')) {
            [$data, $walletCard] = $this->ontoWalletCard($data);
        }
        $result = $this->vouchers->sell(Actor::fromRequest($request), $data);
        // A gift for the recipient's e-mail: sent now or on the chosen day, with the QR this sale just issued.
        if (is_string($giftEmail) && $giftEmail !== '' && $result->printable !== null) {
            $sendOn = $request->validated('gift_send_on');
            app(GiftDeliveryService::class)->schedule(
                $result->voucher,
                $result->printable->payload,
                $giftEmail,
                $request->validated('gift_from'),
                is_string($sendOn) && $sendOn !== '' ? Carbon::parse($sendOn) : null,
            );
        }

        $voucher = $result->voucher->load(['customer', 'issuer']);
        $user = $this->user($request);

        return response()->json([
            'data' => $user->hasPermission('vouchers.view')
                ? VoucherResource::make($voucher)->resolve($request)
                // The app's sale view: enough for the printed sheet, no voucher number and no customer data
                // (recipient and message are the seller's own input).
                : [
                    'id' => $voucher->id,
                    'kind' => $voucher->kind->value,
                    'initial_value' => $voucher->initial_value,
                    'balance' => $voucher->balance,
                    'recipient_name' => $voucher->recipient_name,
                    'gift_message' => $voucher->gift_message,
                    'currency' => $voucher->currency,
                    'expires_at' => $voucher->expires_at?->toIso8601String(),
                ],
            'transaction' => TransactionResource::make($result->transaction)->resolve($request),
            'payment' => PaymentResource::make($result->payment)->resolve($request),
            'card' => $this->cardOf($voucher),
            // The voucher went onto the customer's Wallet card: nothing to print.
            'wallet_card' => $walletCard !== null ? [
                'id' => $walletCard->getKey(),
                'number' => $walletCard->number,
                'first_name' => $walletCard->customer()->value('first_name'),
            ] : null,
            'printable' => $result->printable !== null ? [
                'payload' => $result->printable->payload,
                'qr_svg' => $qr->svg($gift = app(GiftService::class)->qrContent($this->tenant()->require(), $result->printable->payload)),
                // Where it can go to Wallet: the link to send the recipient (decision 2026-12-20).
                'gift_url' => $gift !== $result->printable->payload ? $gift : null,
            ] : null,
            'replayed' => $result->replayed,
        ], $result->replayed ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }

    /**
     * A sale to a guest who has the restaurant's Wallet card (live test 2026-12-22): with one card for everything on,
     * the voucher goes onto that card instead of a printed QR. The guest is the chosen customer, or the new
     * customer's e-mail when it already belongs to a card (then that customer is used, no duplicate is created).
     * Without a card the sale stays a printed voucher.
     *
     * @return array{IssueVoucherData, LoyaltyCard|null}
     */
    private function ontoWalletCard(IssueVoucherData $data): array
    {
        if ($data->isCard() || ! OneCard::moneyEnabled($this->tenant()->require())) {
            return [$data, null];
        }
        $email = is_array($data->newCustomer) && is_string($data->newCustomer['email'] ?? null) ? mb_strtolower(trim($data->newCustomer['email'])) : '';
        /** @var LoyaltyCard|null $card */
        $card = match (true) {
            $data->customerId !== null => LoyaltyCard::query()->where('customer_id', $data->customerId)->orderBy('created_at')->orderBy('id')->first(),
            $email !== '' => LoyaltyCard::query()
                ->whereHas('customer', static fn ($q) => $q->whereNull('anonymized_at')->whereRaw('LOWER(email) = ?', [$email]))
                ->orderBy('created_at')->orderBy('id')->first(),
            default => null,
        };
        if ($card === null) {
            return [$data, null];
        }
        $home = OneCard::siblings($card)->first() ?? $card;

        return [new IssueVoucherData(
            value: $data->value,
            payment: $data->payment,
            idempotencyKey: $data->idempotencyKey,
            customerId: $home->customer_id,
            recipientName: $data->recipientName,
            giftMessage: $data->giftMessage,
            notes: $data->notes,
            walletCardId: (string) $home->getKey(),
        ), $home];
    }

    /** @return array{card_number: string, state: string}|null */
    private function cardOf(Voucher $voucher): ?array
    {
        if ($voucher->kind !== VoucherKind::Card) {
            return null;
        }
        /** @var Card|null $card */
        $card = Card::query()->withoutGlobalScopes()
            ->whereIn('id', Medium::query()->where('voucher_id', $voucher->getKey())->where('status', MediumStatus::Active->value)->whereNotNull('card_id')->select('card_id'))
            ->first();

        return $card !== null ? ['card_number' => $card->card_number, 'state' => $card->state->value] : null;
    }

    public function show(Voucher $voucher): VoucherResource
    {
        return VoucherResource::make($voucher->load(['customer', 'issuer', 'media.card', 'payments', 'giftDeliveries']));
    }

    public function update(UpdateVoucherRequest $request, Voucher $voucher): VoucherResource
    {
        /** @var array{customer_id?: string|null, recipient_name?: string|null, gift_message?: string|null, notes?: string|null} $data */
        $data = $request->validated();
        $updated = $this->vouchers->update(Actor::fromRequest($request), $voucher, $data);

        return VoucherResource::make($updated->load(['customer', 'issuer']));
    }

    public function export(VoucherIndexRequest $request, CsvExporter $exporter): StreamedResponse
    {
        $restaurant = $this->tenant()->require();
        $tz = $restaurant->timezone;
        $money = static fn (int $cents): string => $exporter->amount($cents, $restaurant->locale);

        return $exporter->stream(
            $this->filteredQuery($request)->with('customer')->reorder(),
            [
                'Voucher number' => static fn (Voucher $v): string => VoucherNumber::format($v->voucher_number),
                'Kind' => static fn (Voucher $v): string => ucfirst($v->kind->value),
                'Status' => static fn (Voucher $v): string => $v->status->label(),
                'Loyalty' => static fn (Voucher $v): bool => $v->is_loyalty,
                'Currency' => static fn (Voucher $v): string => $v->currency,
                'Initial value' => static fn (Voucher $v): string => $money($v->initial_value),
                'Balance' => static fn (Voucher $v): string => $money($v->balance),
                'Total loaded' => static fn (Voucher $v): string => $money($v->total_loaded),
                'Total redeemed' => static fn (Voucher $v): string => $money($v->total_redeemed),
                'Customer' => static fn (Voucher $v): ?string => $v->customer?->full_name,
                'Customer email' => static fn (Voucher $v): ?string => $v->customer?->email,
                'Recipient' => static fn (Voucher $v): ?string => $v->recipient_name,
                'Expires at' => static fn (Voucher $v): ?string => $v->expires_at?->timezone($tz)->format('Y-m-d'),
                'Created at' => static fn (Voucher $v): string => $v->created_at->timezone($tz)->format('Y-m-d H:i'),
                'Last used at' => static fn (Voucher $v): ?string => $v->last_used_at?->timezone($tz)->format('Y-m-d H:i'),
                'Notes' => static fn (Voucher $v): ?string => $v->notes,
            ],
            'vouchers-'.Carbon::now($tz)->format('Y-m-d-His').'.csv',
        );
    }

    /**
     * @return Builder<Voucher>
     */
    private function filteredQuery(VoucherIndexRequest $request): Builder
    {
        $v = $request->validated();
        $query = Voucher::query()->search($v['search'] ?? null);
        if (! empty($v['loyalty'])) {
            $query->loyalty();
        }

        if (! empty($v['unused'])) {
            InsightsService::unused($query);
        }
        if (! empty($v['status'])) {
            $query->whereIn('status', $v['status']);
        }
        if (! empty($v['kind'])) {
            $query->where('kind', $v['kind']);
        }
        if (! empty($v['customer_id'])) {
            $query->where('customer_id', $v['customer_id']);
        }
        if (! empty($v['created_from'])) {
            $query->where('created_at', '>=', $this->dayStart($v['created_from']));
        }
        if (! empty($v['created_to'])) {
            $query->where('created_at', '<=', $this->dayEnd($v['created_to']));
        }
        if (! empty($v['expires_from'])) {
            $query->where('expires_at', '>=', $this->dayStart($v['expires_from']));
        }
        if (! empty($v['expires_to'])) {
            $query->where('expires_at', '<=', $this->dayEnd($v['expires_to']));
        }
        if (isset($v['min_balance'])) {
            $query->where('balance', '>=', (int) $v['min_balance']);
        }
        if (isset($v['max_balance'])) {
            $query->where('balance', '<=', (int) $v['max_balance']);
        }

        $sort = $v['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        return $query->orderBy(ltrim($sort, '-'), $direction)->orderBy('id', $direction);
    }
}
