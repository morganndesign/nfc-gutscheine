<?php

declare(strict_types=1);

return [
    'mail' => [
        'subject' => 'Ihre Treuekarte bei :restaurant',
        'headline' => 'Ihre Treuekarte',
        'intro' => 'Hier ist Ihre Karte für **:program** bei :restaurant. Zeigen Sie beim Bezahlen den QR-Code, um Stempel oder Punkte zu sammeln.',
        'button' => 'Meine Karte öffnen',
        'keep' => 'Bewahren Sie diese E-Mail auf: Der Link öffnet Ihre Karte auf jedem Handy. Bitte nicht weiterleiten, denn wer den Link hat, kann Ihre Karte nutzen.',
        'signature' => 'Bis bald, :restaurant',
    ],
    // Apple Wallet pass (labels are short: Wallet shows them in small caps).
    'wallet' => [
        'duplicate_label' => 'Eine Karte für alles',
        'duplicate' => 'Alles steht auch auf Ihrer Hauptkarte (Nummer :number): Stempel aller Programme und Guthaben. Diese Karte können Sie aus der Wallet löschen.',
        'money' => 'Guthaben',
        'money_changed' => 'Neues Guthaben:',
        'programs' => 'Alle Programme',
        'one_card_how' => 'Eine Karte für alles: Zeigen Sie den QR-Code beim Bezahlen. Wir sammeln Stempel in jedem Programm und können mit dem Guthaben abrechnen.',
        'stamps' => 'Stempel',
        'points' => 'Punkte',
        'changed' => ':unit:',
        'member' => 'Mitglied',
        'ready' => 'Prämie bereit',
        'ready_message' => 'Ihre Prämie ist bereit:',
        'next_reward' => 'Noch :count :unit bis',
        'rewards' => 'Prämien',
        'how_label' => 'So funktioniert es',
        'how' => 'Zeigen Sie den QR-Code beim Bezahlen. Stempel, Punkte und Prämien erscheinen hier von selbst.',
        'terms' => 'Teilnahmebedingungen',
        'number' => 'Kartennummer',
        'news' => 'Neuigkeiten',
        'no_news' => 'Hier erscheinen unsere Nachrichten und Angebote.',
        'nearby' => 'Sie sind in der Nähe von :name. Zeigen Sie Ihre Karte an der Kasse.',
        'reservation' => 'Reservierung',
        'reservation_link' => 'Jetzt online reservieren',
        'phone' => 'Telefon',
        'email' => 'E-Mail',
        'hours' => 'Öffnungszeiten',
        'address' => 'Adresse',
        'website' => 'Website',
        'privacy' => 'Datenschutz',
        'privacy_link' => 'Datenschutzerklärung',
    ],
    'first_reward_stays' => 'Die erste Prämie eines Programms bleibt bestehen: Sie können sie ändern, aber nicht löschen.',
];
