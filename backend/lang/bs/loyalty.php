<?php

declare(strict_types=1);

return [
    'mail' => [
        'subject' => 'Vaša kartica lojalnosti u :restaurant',
        'headline' => 'Vaša kartica lojalnosti',
        'intro' => 'Ovo je vaša kartica za **:program** u :restaurant. Pokažite njen QR kod pri plaćanju da skupljate pečate ili bodove.',
        'button' => 'Otvori moju karticu',
        'keep' => 'Sačuvajte ovaj e-mail: link otvara vašu karticu na svakom telefonu. Ne prosljeđujte ga, jer svako s linkom može koristiti vašu karticu.',
        'signature' => 'Vidimo se, :restaurant',
    ],
    // Apple Wallet pass (labels are short: Wallet shows them in small caps).
    'wallet' => [
        'duplicate_label' => 'Jedna kartica za sve',
        'duplicate' => 'Sve je i na vašoj glavnoj kartici (broj :number): pečati svih programa i saldo. Ovu karticu možete obrisati iz Walleta.',
        'money' => 'Saldo',
        'money_changed' => 'Novi saldo:',
        'programs' => 'Svi programi',
        'one_card_how' => 'Jedna kartica za sve: pokažite QR kod kad plaćate. Konobar može dodati pečate u bilo koji program i naplatiti sa salda.',
        'stamps' => 'Pečati',
        'points' => 'Bodovi',
        'changed' => ':unit:',
        'member' => 'Član',
        'ready' => 'Nagrada spremna',
        'ready_message' => 'Vaša nagrada je spremna:',
        'next_reward' => 'Još :count (:unit) do',
        'rewards' => 'Nagrade',
        'how_label' => 'Kako funkcioniše',
        'how' => 'Pokažite QR kod kad plaćate. Pečati, bodovi i nagrade se ovdje pojave sami.',
        'terms' => 'Uslovi',
        'number' => 'Broj kartice',
        'news' => 'Novosti',
        'no_news' => 'Ovdje ćete vidjeti naše poruke i ponude.',
        'nearby' => 'Blizu ste: :name. Pokažite karticu na kasi.',
        'reservation' => 'Rezervacija',
        'reservation_link' => 'Rezervišite online',
        'phone' => 'Telefon',
        'email' => 'E-mail',
        'hours' => 'Radno vrijeme',
        'address' => 'Adresa',
        'website' => 'Web stranica',
        'privacy' => 'Privatnost',
        'privacy_link' => 'Politika privatnosti',
    ],
    'first_reward_stays' => 'Prva nagrada programa ostaje: možete je promijeniti, ali ne i obrisati.',
];
