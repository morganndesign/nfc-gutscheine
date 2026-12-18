<?php

declare(strict_types=1);

// Messages of the API itself (validation outcomes decided in code).
return [
    'deactivated' => 'Dieses Konto wurde deaktiviert.',
    'credentials' => 'E-Mail-Adresse oder Passwort ist falsch. Nach zu vielen Versuchen wird das Konto für einige Minuten gesperrt.',
    'currency_locked' => 'Die Währung kann nicht mehr geändert werden, sobald Gutscheine ausgegeben wurden.',
    'confirm_slug' => 'Geben Sie zur Bestätigung den Kurznamen „:slug“ des Restaurants ein.',
    'invalid_link' => 'Dieser Link ist ungültig oder abgelaufen. Bitte fordern Sie einen neuen an.',
    'min_above_max' => 'Der Mindestwert eines Gutscheins darf das maximale Guthaben nicht übersteigen.',
    'full_only_limits' => 'Nur ganze Einlösung ist nur möglich, wenn das Limit pro Einlösung und das Tageslimit mindestens so hoch sind wie das höchste Guthaben. Sonst könnte ein Gutschein nie eingelöst werden.',
    'debit_above_daily' => 'Das Limit pro Einlösung darf das Tageslimit pro Gutschein nicht übersteigen.',
    'logo_unreadable' => 'Das Bild konnte nicht gelesen werden. Laden Sie eine PNG- oder JPEG-Datei hoch.',
    'logo_too_small' => 'Das Logo muss mindestens :min Pixel breit und hoch sein.',
    'logo_too_large' => 'Das Logo darf höchstens :max Pixel breit und hoch sein.',
    'image_too_small' => 'Das Bild muss mindestens :min Pixel breit und hoch sein.',
    'image_too_large' => 'Das Bild darf höchstens :max Pixel breit und hoch sein.',
    'login_code_wrong' => 'Der Code stimmt nicht. Bitte prüfen Sie die letzte E-Mail.',
    'login_code_expired' => 'Dieser Code ist abgelaufen oder wurde zu oft falsch eingegeben. Bitte melden Sie sich erneut an.',
    'login_code_wait' => 'Bitte warten Sie :seconds Sekunden, bevor Sie einen neuen Code anfordern.',
    'login_code_locked' => 'Zu viele falsche Codes. Das Konto ist für 60 Minuten gesperrt.',
    'login_code_unsent' => 'Der Code konnte nicht per E-Mail gesendet werden. Bitte versuchen Sie es gleich noch einmal.',
];
