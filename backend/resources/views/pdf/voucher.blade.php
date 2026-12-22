<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
<meta charset="utf-8">
<style>
    /*
     * A5 (419.5 × 595.3 pt) on an 8 pt grid: every gap is a multiple of 8 pt, text lines are 8, 12, 16, 24 or 32 pt.
     * The voucher is a card of 336 × 208 pt (close to ID-1 proportions) on a letter. One typeface: DM Sans.
     */
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DM Sans', 'DejaVu Sans', sans-serif; font-size: 8pt; line-height: 12pt; color: #1a1a1a; background: #ffffff; }
    .sheet { padding-top: 40pt; }

    .card { position: relative; width: 336pt; height: 208pt; margin: 0 auto; border-radius: 16pt; background: {{ $brand }}; color: {{ $ink }}; overflow: hidden; }
    .ring { position: absolute; border-radius: 50%; border: 1pt solid {{ $accent }}; }
    .ring.one { width: 248pt; height: 248pt; right: -112pt; top: -124pt; opacity: 0.30; }
    .ring.two { width: 168pt; height: 168pt; right: -72pt; top: -84pt; opacity: 0.22; }
    .brand { position: absolute; left: 24pt; top: 24pt; font-size: 14pt; font-weight: bold; line-height: 16pt; }
    .brand img { display: block; max-height: 40pt; max-width: 144pt; }
    .plate { padding: 8pt; border-radius: 8pt; }
    .kind { position: absolute; right: 24pt; top: 24pt; font-size: 8pt; line-height: 16pt; letter-spacing: 2pt; text-transform: uppercase; font-weight: bold; color: {{ $accent }}; }
    .bottom { position: absolute; left: 24pt; right: 24pt; bottom: 24pt; }
    .for { margin-bottom: 8pt; font-size: 12pt; line-height: 16pt; }
    .label { font-size: 8pt; line-height: 8pt; letter-spacing: 2pt; text-transform: uppercase; font-weight: bold; color: {{ $accent }}; }
    .value { margin-top: 8pt; font-size: 32pt; line-height: 32pt; font-weight: bold; letter-spacing: -0.5pt; }

    .note { width: 336pt; margin: 40pt auto 0; text-align: center; }
    .headline { font-size: 20pt; line-height: 24pt; font-weight: bold; }
    .message { margin-top: 8pt; font-size: 11pt; line-height: 16pt; color: #4a4a4a; }
    .message.personal { color: #1a1a1a; }

    .divider { width: 64pt; margin: 32pt auto 0; border-top: 1pt solid {{ $rule }}; }

    .redeem { width: 336pt; margin: 32pt auto 0; border-collapse: collapse; }
    .redeem td { vertical-align: middle; padding: 0; }
    .redeem td.code { width: 72pt; }
    .redeem td.info { padding-left: 16pt; }
    .qr { width: 72pt; height: 72pt; display: block; }
    .how { font-size: 9pt; line-height: 12pt; font-weight: bold; }
    .fine { margin-top: 8pt; font-size: 8pt; line-height: 12pt; color: #6b6b6b; }

    /* Long headline or message. */
    .dense .note { margin-top: 32pt; }
    .dense .message { font-size: 10pt; line-height: 12pt; }
    .dense .divider, .dense .redeem { margin-top: 24pt; }

    .footer { position: absolute; left: 0; right: 0; bottom: 24pt; text-align: center; font-size: 8pt; line-height: 16pt; letter-spacing: 2pt; text-transform: uppercase; color: #8a8a8a; }
</style>
</head>
<body>
<div class="sheet{{ $dense ? ' dense' : '' }}">
    <div class="card">
        <div class="ring one"></div>
        <div class="ring two"></div>
        <div class="brand{{ $logoPlate ? ' plate' : '' }}"@if ($logoPlate) style="background: {{ $logoPlate }};"@endif>@if ($logo)<img src="{{ $logo }}" alt="{{ $restaurantName }}">@else{{ $restaurantName }}@endif</div>
        <div class="kind">{{ $copy['voucher'] }}</div>
        <div class="bottom">
            @if ($recipient)<div class="for">{{ $copy['for'] }} {{ $recipient }}</div>@endif
            <div class="label">{{ $copy['value'] }}</div>
            <div class="value">{{ $value }}</div>
        </div>
    </div>

    <div class="note">
        <div class="headline">{{ $headline }}</div>
        @if ($message)<div class="message{{ $personal ? ' personal' : '' }}">{{ $personal ? $copy['open'].$message.$copy['close'] : $message }}</div>@endif
    </div>

    <div class="divider"></div>

    <table class="redeem">
        <tr>
            <td class="code"><img class="qr" src="{{ $qr }}" alt="QR"></td>
            <td class="info">
                <div class="how">{{ $howTo }}</div>
                <div class="fine">{{ $validity }}<br>{{ $copy['keepSafe'] }}</div>
            </td>
        </tr>
    </table>
</div>
<div class="footer">{{ $restaurantName }}</div>
</body>
</html>
