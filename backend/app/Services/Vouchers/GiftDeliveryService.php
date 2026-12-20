<?php

declare(strict_types=1);

namespace App\Services\Vouchers;

use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Jobs\SendGiftDelivery;
use App\Mail\TemplatedMail;
use App\Models\GiftDelivery;
use App\Models\Medium;
use App\Models\NotificationLog;
use App\Models\Restaurant;
use App\Models\Voucher;
use App\Services\Media\PrintableQrService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;
use Throwable;

/**
 * Gifts e-mailed to the recipient (decision 2026-12-20): at once, or in the morning of a chosen day. The e-mail
 * carries the gift link (add to Wallet, where the restaurant has one card on) and the voucher as a PDF. The link's
 * payload is kept encrypted only until the e-mail left; a voucher whose QR was replaced meanwhile is not sent.
 */
final class GiftDeliveryService
{
    public const NOTIFICATION_KEY = 'gift_delivery';

    private const MAX_ATTEMPTS = 5;

    private const TEXT = [
        'de' => [
            'subject_from' => ':sender schenkt Ihnen einen Gutschein von :restaurant',
            'subject' => 'Ein Geschenk für Sie: ein Gutschein von :restaurant',
            'hello' => 'Hallo :name,', 'hello_plain' => 'Hallo,',
            'intro_from' => ':sender schenkt Ihnen einen Gutschein über :amount bei :restaurant.',
            'intro' => 'Sie haben einen Gutschein über :amount bei :restaurant geschenkt bekommen.',
            'wallet' => 'Speichern Sie ihn mit einem Klick in Apple oder Google Wallet:',
            'button_wallet' => 'In Wallet speichern',
            'link' => 'Ihren Gutschein ansehen:',
            'button' => 'Gutschein ansehen',
            'pdf' => 'Der Gutschein ist auch als PDF angehängt. Zeigen Sie ihn beim Bezahlen vor.',
            'validity' => 'Gültig bis :date.', 'keep' => 'Bewahren Sie diese E-Mail wie Bargeld auf: Wer den Link hat, kann den Gutschein einlösen.',
        ],
        'en' => [
            'subject_from' => ':sender gave you a voucher for :restaurant',
            'subject' => 'A gift for you: a voucher for :restaurant',
            'hello' => 'Hello :name,', 'hello_plain' => 'Hello,',
            'intro_from' => ':sender gave you a voucher worth :amount at :restaurant.',
            'intro' => 'You have been given a voucher worth :amount at :restaurant.',
            'wallet' => 'Save it to Apple or Google Wallet with one tap:',
            'button_wallet' => 'Save to Wallet',
            'link' => 'See your voucher:',
            'button' => 'See voucher',
            'pdf' => 'The voucher is also attached as a PDF. Show it when you pay.',
            'validity' => 'Valid until :date.', 'keep' => 'Keep this e-mail safe like cash: whoever has the link can use the voucher.',
        ],
        'bs' => [
            'subject_from' => ':sender vam poklanja vaučer za :restaurant',
            'subject' => 'Poklon za vas: vaučer za :restaurant',
            'hello' => 'Zdravo :name,', 'hello_plain' => 'Zdravo,',
            'intro_from' => ':sender vam poklanja vaučer od :amount u :restaurant.',
            'intro' => 'Dobili ste na poklon vaučer od :amount u :restaurant.',
            'wallet' => 'Sačuvajte ga jednim klikom u Apple ili Google Wallet:',
            'button_wallet' => 'Sačuvaj u Wallet',
            'link' => 'Pogledajte svoj vaučer:',
            'button' => 'Pogledaj vaučer',
            'pdf' => 'Vaučer je u prilogu i kao PDF. Pokažite ga prilikom plaćanja.',
            'validity' => 'Vrijedi do :date.', 'keep' => 'Čuvajte ovaj e-mail kao gotovinu: ko ima link, može iskoristiti vaučer.',
        ],
    ];

    public function __construct(
        private readonly GiftService $gifts,
        private readonly VoucherPdf $pdf,
    ) {}

    /**
     * Records a gift for the recipient's e-mail; due today or without a day, it is queued at once. Call it inside the
     * sale's transaction.
     */
    public function schedule(Voucher $voucher, #[SensitiveParameter] string $payload, string $email, ?string $senderName, ?Carbon $sendOn): GiftDelivery
    {
        $delivery = new GiftDelivery;
        $delivery->forceFill([
            'restaurant_id' => $voucher->restaurant_id,
            'voucher_id' => $voucher->getKey(),
            'email' => mb_strtolower(trim($email)),
            'sender_name' => $senderName !== null && trim($senderName) !== '' ? mb_substr(trim($senderName), 0, 120) : null,
            'send_on' => $sendOn?->toDateString(),
            'payload' => $payload,
            'status' => GiftDelivery::PENDING,
        ])->save();

        if ($this->due($delivery)) {
            SendGiftDelivery::dispatch($delivery->getKey());
        }

        return $delivery;
    }

    /** Queues every pending gift whose day has come (the daily morning run, and a catch-up for failed tries). */
    public function queueDue(): int
    {
        $count = 0;
        GiftDelivery::query()->withoutGlobalScopes()->where('status', GiftDelivery::PENDING)
            ->where(static fn ($q) => $q->whereNull('send_on')->orWhereDate('send_on', '<=', Carbon::now(self::zone())->toDateString()))
            ->select('id')->chunkById(200, static function ($rows) use (&$count): void {
                foreach ($rows as $row) {
                    SendGiftDelivery::dispatch((string) $row->id);
                    $count++;
                }
            });

        return $count;
    }

    /** Sends one gift e-mail, once. Returns whether it went out. */
    public function send(string $deliveryId): bool
    {
        /** @var GiftDelivery|null $delivery */
        $delivery = DB::transaction(static function () use ($deliveryId): ?GiftDelivery {
            /** @var GiftDelivery|null $row */
            $row = GiftDelivery::query()->withoutGlobalScopes()->whereKey($deliveryId)->lockForUpdate()->first();
            if ($row === null || $row->status !== GiftDelivery::PENDING) {
                return null;
            }
            $row->forceFill(['attempts' => $row->attempts + 1])->save();

            return $row;
        });
        if ($delivery === null || ! $this->due($delivery)) {
            return false;
        }

        /** @var Voucher|null $voucher */
        $voucher = Voucher::query()->withoutGlobalScopes()->with(['restaurant.settings'])->find($delivery->voucher_id);
        $payload = (string) $delivery->payload;
        $hash = PrintableQrService::hashOf($payload);
        $live = $voucher !== null && $hash !== null && Medium::query()->withoutGlobalScopes()
            ->where('voucher_id', $voucher->getKey())->where('secret_hash', $hash)
            ->where('type', MediumType::PrintableQr->value)->where('status', MediumStatus::Active->value)->exists();
        if (! $live) {
            // A new QR replaced it, or the voucher was cancelled: this link no longer works, so nothing goes out.
            $delivery->forceFill(['status' => GiftDelivery::CANCELLED, 'payload' => null])->save();

            return false;
        }

        $restaurant = $voucher->restaurant;
        $language = VoucherPdf::language($restaurant->locale);
        $mail = $this->mail($delivery, $voucher, $restaurant, $language, $payload);
        $log = NotificationLog::query()->create([
            'restaurant_id' => $restaurant->getKey(),
            'voucher_id' => $voucher->getKey(),
            'template_key' => self::NOTIFICATION_KEY,
            'channel' => 'mail',
            'recipient' => $delivery->email,
            'status' => 'pending',
        ]);
        try {
            Mail::to($delivery->email)->send($mail);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            if ($delivery->attempts >= self::MAX_ATTEMPTS) {
                $delivery->forceFill(['status' => GiftDelivery::FAILED, 'payload' => null])->save();
            }

            throw $e;
        }
        $log->update(['status' => 'sent', 'sent_at' => Carbon::now()]);
        $delivery->forceFill(['status' => GiftDelivery::SENT, 'sent_at' => Carbon::now(), 'payload' => null])->save();

        return true;
    }

    private function mail(GiftDelivery $delivery, Voucher $voucher, Restaurant $restaurant, string $language, #[SensitiveParameter] string $payload): TemplatedMail
    {
        $t = self::TEXT[$language];
        $wallet = $this->gifts->joinProgram($restaurant) !== null;
        $url = GiftService::url($payload);
        $amount = Money::format($voucher->balance, $voucher->currency, $restaurant->locale);
        $vars = [':sender' => (string) $delivery->sender_name, ':restaurant' => $restaurant->name, ':amount' => $amount];
        $from = $delivery->sender_name !== null;
        $subject = strtr($t[$from ? 'subject_from' : 'subject'], $vars);
        $name = trim((string) $voucher->recipient_name);
        $lines = [
            $name !== '' ? strtr($t['hello'], [':name' => $name]) : $t['hello_plain'],
            strtr($t[$from ? 'intro_from' : 'intro'], $vars),
        ];
        $message = trim((string) $voucher->gift_message);
        $expires = $voucher->expires_at?->timezone($restaurant->timezone)->format('d.m.Y');

        $html = '<p>'.e($lines[0]).'</p><p>'.e($lines[1]).'</p>';
        $text = $lines[0]."\n\n".$lines[1]."\n\n";
        if ($message !== '') {
            $html .= '<p style="font-style:italic;border-left:3px solid #ddd;padding-left:12px">„'.nl2br(e($message), false).'“</p>';
            $text .= '„'.$message."“\n\n";
        }
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $restaurant->settings->brand_color) === 1 ? (string) $restaurant->settings->brand_color : '#0F172A';
        $html .= '<p>'.e($t[$wallet ? 'wallet' : 'link']).'</p>'
            .'<p><a href="'.e($url).'" style="display:inline-block;background:'.$color.';color:#ffffff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:600">'
            .e($t[$wallet ? 'button_wallet' : 'button']).'</a></p>';
        $text .= $t[$wallet ? 'wallet' : 'link']."\n".$url."\n\n";
        if ($expires !== null) {
            $html .= '<p>'.e(strtr($t['validity'], [':date' => $expires])).'</p>';
            $text .= strtr($t['validity'], [':date' => $expires])."\n";
        }
        $html .= '<p style="color:#666;font-size:13px">'.e($t['keep']).'</p>';
        $text .= $t['keep']."\n";

        return new TemplatedMail(
            $subject,
            $html,
            $text,
            $restaurant->name,
            $color,
            $restaurant->settings->receipt_footer,
            $language,
            [$this->pdf->fileName($voucher), $this->pdf->render($voucher, $payload)],
            $t['pdf'],
        );
    }

    private function due(GiftDelivery $delivery): bool
    {
        return $delivery->send_on === null || $delivery->send_on->toDateString() <= Carbon::now(self::zone())->toDateString();
    }

    private static function zone(): string
    {
        return (string) config('giftcard.schedule_timezone', config('app.timezone', 'UTC'));
    }
}
