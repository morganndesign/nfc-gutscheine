<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\VoucherKind;
use App\Mail\TemplatedMail;
use App\Models\Medium;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\OnlineOrder;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\Media\PrintableQrService;
use App\Services\Vouchers\GiftService;
use App\Services\Vouchers\VoucherPdf;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;
use Throwable;

/**
 * Guest e-mails about a voucher. A sale or reload is confirmed like a receipt: amount, restaurant, date and how it
 * was paid (ADR-003). The sale of a digital voucher also carries the voucher itself, as the PDF of the printed
 * sheet with its QR (decision 2026-10-04): the guest gets it the moment it is sold, the only time its QR exists.
 * Never in the text: no QR payload, voucher number, link, token or code, and no balance (it lives on the server).
 * The one exception: with one card for everything on, a button saves the attached voucher to Wallet; its link is
 * the attached QR itself.
 */
final class VoucherNotificationService
{
    /** @var array<'de'|'en'|'bs', array{card_subject: string, card_hello: string, card_hello_plain: string, card_intro: string, card_receipt: string, card_how: string, wallet: string, button_wallet: string, no_expiry: string, valid_until: string, method: array<string, string>, attached: string, pickup: string}> */
    private const TEXT = [
        'de' => [
            'card_subject' => 'Ihr Guthaben bei :restaurant – :amount',
            'card_hello' => 'Hallo :name,', 'card_hello_plain' => 'Hallo,',
            'card_intro' => 'vielen Dank! :amount sind jetzt auf Ihrer Karte von :restaurant in Apple oder Google Wallet.',
            'card_receipt' => "Wert: :amount\nDatum: :date\nZahlungsart: :method",
            'card_how' => 'Zeigen Sie beim Bezahlen einfach Ihre Wallet-Karte. Das Guthaben ist :validity.',
            'wallet' => 'Speichern Sie ihn mit einem Klick in Apple oder Google Wallet:',
            'button_wallet' => 'In Wallet speichern',
            'no_expiry' => 'unbefristet gültig',
            'valid_until' => 'gültig bis',
            'method' => ['cash' => 'Bar', 'card_terminal' => 'Kartenzahlung', 'bank_transfer' => 'Überweisung', 'complimentary' => 'Loyalty', 'online' => 'Online'],
            'attached' => 'Ihr Gutschein ist als PDF angehängt. Bitte bewahren Sie ihn wie Bargeld auf.',
            'pickup' => 'Ihre Geschenkkarte holen Sie im Lokal ab: Zeigen Sie dort diesen QR-Code. Bis dahin gilt der Gutschein im Anhang; mit der Karte wird er ungültig.',
        ],
        'en' => [
            'card_subject' => 'Your credit at :restaurant – :amount',
            'card_hello' => 'Hello :name,', 'card_hello_plain' => 'Hello,',
            'card_intro' => 'thank you! :amount is now on your :restaurant card in Apple or Google Wallet.',
            'card_receipt' => "Value: :amount\nDate: :date\nPayment: :method",
            'card_how' => 'Just show your Wallet card when you pay. The credit is :validity.',
            'wallet' => 'Save it to Apple or Google Wallet with one tap:',
            'button_wallet' => 'Save to Wallet',
            'no_expiry' => 'valid without an expiry date',
            'valid_until' => 'valid until',
            'method' => ['cash' => 'Cash', 'card_terminal' => 'Card payment', 'bank_transfer' => 'Bank transfer', 'complimentary' => 'Loyalty', 'online' => 'Online'],
            'attached' => 'Your voucher is attached as a PDF. Please keep it safe like cash.',
            'pickup' => 'Pick up your gift card at the restaurant: show this QR code there. Until then the attached voucher is valid; with the card it no longer works.',
        ],
        'bs' => [
            'card_subject' => 'Vaš iznos u :restaurant – :amount',
            'card_hello' => 'Zdravo :name,', 'card_hello_plain' => 'Zdravo,',
            'card_intro' => 'hvala! :amount je sada na vašoj kartici :restaurant u Apple ili Google Walletu.',
            'card_receipt' => "Vrijednost: :amount\nDatum: :date\nNačin plaćanja: :method",
            'card_how' => 'Pri plaćanju samo pokažite svoju Wallet karticu. Iznos je :validity.',
            'wallet' => 'Sačuvajte ga jednim klikom u Apple ili Google Wallet:',
            'button_wallet' => 'Sačuvaj u Wallet',
            'no_expiry' => 'bez roka važenja',
            'valid_until' => 'vrijedi do',
            'method' => ['cash' => 'Gotovina', 'card_terminal' => 'Plaćanje karticom', 'bank_transfer' => 'Bankovni transfer', 'complimentary' => 'Loyalty', 'online' => 'Online'],
            'attached' => 'Vaš vaučer je u prilogu kao PDF. Čuvajte ga kao gotovinu.',
            'pickup' => 'Poklon karticu preuzimate u restoranu: tamo pokažite ovaj QR kod. Do tada vrijedi vaučer u prilogu; s karticom prestaje važiti.',
        ],
    ];

    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly VoucherPdf $pdf,
        private readonly GiftService $gifts,
    ) {}

    /** @return 'de'|'en'|'bs' */
    private static function language(string $locale): string
    {
        return match (strtolower(substr($locale, 0, 2))) {
            'de' => 'de',
            'bs', 'hr', 'sr' => 'bs',
            default => 'en',
        };
    }

    /**
     * Sends a templated e-mail about the voucher to its customer. Returns false when nothing was sent.
     */
    public function send(Voucher $voucher, string $templateKey, ?string $transactionId = null, #[SensitiveParameter] ?string $printablePayload = null): bool
    {
        $voucher->loadMissing(['restaurant.settings', 'customer']);
        $restaurant = $voucher->restaurant;
        $email = $voucher->customer?->email;

        // An online buyer always gets the voucher they paid for: the e-mail is the product, whatever the till setting.
        if ($email === null || (! $restaurant->settings->send_customer_emails && ! $voucher->sold_online) || $voucher->customer?->anonymized_at !== null) {
            return false;
        }

        $template = NotificationTemplate::resolve($restaurant->getKey(), $templateKey, $restaurant->locale);
        if ($template === null) {
            return false;
        }

        $language = self::language($template->locale);
        $expiresAt = $voucher->expires_at?->timezone($restaurant->timezone)->format('d.m.Y');

        $variables = [
            'restaurant_name' => $restaurant->name,
            'date' => Carbon::now()->timezone($restaurant->timezone)->format('d.m.Y'),
            // The guest's name, never the e-mail address in its place (audit T9); without a name the greeting stays.
            'customer_name' => trim(($voucher->customer->first_name ?? '').' '.($voucher->customer->last_name ?? '')),
            'expires_at' => $expiresAt ?? '—',
            'validity' => match (true) {
                $expiresAt === null => self::TEXT[$language]['no_expiry'],
                default => self::TEXT[$language]['valid_until'].' '.$expiresAt,
            },
        ];

        if ($transactionId !== null) {
            /** @var VoucherTransaction|null $transaction */
            $transaction = VoucherTransaction::query()->withoutGlobalScopes()
                ->whereKey($transactionId)
                ->where('voucher_id', $voucher->getKey())
                ->first();
            if ($transaction === null) {
                return false;
            }
            /** @var Payment|null $payment */
            $payment = $transaction->payment_id !== null ? Payment::query()->withoutGlobalScopes()->find($transaction->payment_id) : null;
            $method = $payment?->method;

            // The money that moved: received for a sale or reload, paid back with a refund.
            $variables['amount'] = Money::format($payment->amount ?? abs($transaction->amount), $voucher->currency, $restaurant->locale);
            $variables['date'] = $transaction->created_at->timezone($restaurant->timezone)->format('d.m.Y');
            $variables['payment_method'] = $method !== null ? self::TEXT[$language]['method'][$method->value] : '—';
        }

        if ($templateKey === NotificationTemplate::KEY_VOUCHER_ISSUED && $printablePayload === null && $transactionId !== null && $this->onWalletCard($voucher)) {
            // Sold straight onto the guest's Wallet card (2026-12-22): no paper to keep, the card is the voucher.
            return $this->deliver($voucher, $restaurant, $email, $templateKey, $this->cardMail($restaurant, $language, $variables));
        }

        $rendered = $this->renderer->render($template, $variables);
        if ($variables['customer_name'] === '') {
            // "Hallo ," → "Hallo,": the greeting without a name.
            $rendered = array_map(static fn (string $part): string => (string) preg_replace('/ +,/', ',', $part), $rendered);
        }
        $voucherPdf = $this->voucherPdf($voucher, $templateKey, $printablePayload);
        if ($voucherPdf !== null && $printablePayload !== null && $this->gifts->joinProgram($restaurant) !== null) {
            // One card for everything on: the voucher also goes to Wallet with one tap (live test 2026-12-21). The
            // link is the attached voucher's QR, so it adds nothing the e-mail did not already carry.
            $url = GiftService::url($printablePayload);
            $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $restaurant->settings->brand_color) === 1 ? (string) $restaurant->settings->brand_color : '#0F172A';
            $rendered['html'] .= '<p>'.e(self::TEXT[$language]['wallet']).'</p>'
                .'<p><a href="'.e($url).'" style="display:inline-block;background:'.$color.';color:#ffffff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:600">'
                .e(self::TEXT[$language]['button_wallet']).'</a></p>';
            $rendered['text'] .= "\n\n".self::TEXT[$language]['wallet']."\n".$url."\n";
        }

        $log = NotificationLog::query()->create([
            'restaurant_id' => $restaurant->getKey(),
            'voucher_id' => $voucher->getKey(),
            'template_key' => $templateKey,
            'channel' => 'mail',
            'recipient' => $email,
            'status' => 'pending',
        ]);

        try {
            Mail::to($email)->send(new TemplatedMail(
                $rendered['subject'],
                $rendered['html'],
                $rendered['text'],
                $restaurant->name,
                $restaurant->settings->brand_color,
                $restaurant->settings->receipt_footer,
                $language,
                $voucherPdf,
                $voucherPdf !== null ? self::TEXT[$language]['attached'].($this->awaitsCardPickup($voucher) ? ' '.self::TEXT[$language]['pickup'] : '') : null,
                VoucherPdf::mailLogo($restaurant),
            ));
            $log->update(['status' => 'sent', 'sent_at' => Carbon::now()]);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            throw $e;
        }

        return true;
    }

    /** The voucher is on the guest's Wallet card (one card for everything). */
    private function onWalletCard(Voucher $voucher): bool
    {
        return Medium::query()->withoutGlobalScopes()->where('voucher_id', $voucher->getKey())
            ->where('type', MediumType::Wallet->value)->where('status', MediumStatus::Active->value)->exists();
    }

    /**
     * The receipt for a voucher that went onto the guest's Wallet card.
     *
     * @param  array<string, string>  $variables
     */
    private function cardMail(Restaurant $restaurant, string $language, array $variables): TemplatedMail
    {
        $t = self::TEXT[$language];
        $vars = [
            ':restaurant' => $restaurant->name,
            ':amount' => $variables['amount'] ?? '',
            ':date' => $variables['date'],
            ':method' => $variables['payment_method'] ?? '—',
            ':validity' => $variables['validity'],
            ':name' => $variables['customer_name'],
        ];
        $parts = [
            strtr($t[$variables['customer_name'] !== '' ? 'card_hello' : 'card_hello_plain'], $vars),
            strtr($t['card_intro'], $vars),
            strtr($t['card_receipt'], $vars),
            strtr($t['card_how'], $vars),
            $restaurant->name,
        ];

        return new TemplatedMail(
            strtr($t['card_subject'], $vars),
            implode('', array_map(static fn (string $p): string => '<p>'.nl2br(e($p), false).'</p>', $parts)),
            implode("\n\n", $parts),
            $restaurant->name,
            $restaurant->settings->brand_color,
            $restaurant->settings->receipt_footer,
            $language,
            logo: VoucherPdf::mailLogo($restaurant),
        );
    }

    /** Sends one e-mail and logs it like every voucher e-mail. */
    private function deliver(Voucher $voucher, Restaurant $restaurant, string $email, string $templateKey, TemplatedMail $mail): bool
    {
        $log = NotificationLog::query()->create([
            'restaurant_id' => $restaurant->getKey(),
            'voucher_id' => $voucher->getKey(),
            'template_key' => $templateKey,
            'channel' => 'mail',
            'recipient' => $email,
            'status' => 'pending',
        ]);
        try {
            Mail::to($email)->send($mail);
            $log->update(['status' => 'sent', 'sent_at' => Carbon::now()]);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            throw $e;
        }

        return true;
    }

    /** An online voucher whose buyer picks up a gift card at the restaurant. */
    private function awaitsCardPickup(Voucher $voucher): bool
    {
        return $voucher->sold_online && OnlineOrder::query()->withoutGlobalScopes()
            ->where('voucher_id', $voucher->getKey())->where('card_pickup', true)->whereNull('card_picked_up_at')->exists();
    }

    /**
     * The sale's voucher sheet, when the QR is still the voucher's active one (a QR issued again before the e-mail
     * left replaced it: then the confirmation goes without it).
     *
     * @return array{string, string}|null
     */
    private function voucherPdf(Voucher $voucher, string $templateKey, #[SensitiveParameter] ?string $payload): ?array
    {
        if ($payload === null || $templateKey !== NotificationTemplate::KEY_VOUCHER_ISSUED || $voucher->kind !== VoucherKind::Digital) {
            return null;
        }
        $hash = PrintableQrService::hashOf($payload);
        $active = $hash !== null && Medium::query()->withoutGlobalScopes()
            ->where('voucher_id', $voucher->getKey())
            ->where('secret_hash', $hash)
            ->where('status', MediumStatus::Active)
            ->exists();

        return $active ? [$this->pdf->fileName($voucher), $this->pdf->render($voucher, $payload)] : null;
    }
}
