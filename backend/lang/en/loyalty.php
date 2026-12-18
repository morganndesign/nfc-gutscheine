<?php

declare(strict_types=1);

return [
    'mail' => [
        'subject' => 'Your loyalty card at :restaurant',
        'headline' => 'Your loyalty card',
        'intro' => 'Here is your card for **:program** at :restaurant. Show its QR code when you pay to collect stamps or points.',
        'button' => 'Open my card',
        'keep' => 'Keep this e-mail: the link opens your card on any phone. Do not forward it, anyone with the link can use your card.',
        'signature' => 'See you soon, :restaurant',
    ],
    // Apple Wallet pass (labels are short: Wallet shows them in small caps).
    'wallet' => [
        'duplicate_label' => 'One card for everything',
        'duplicate' => 'Everything is also on your main card (number :number): stamps of every program and your balance. You can delete this card from your Wallet.',
        'money' => 'Balance',
        'money_changed' => 'New balance:',
        'programs' => 'All programs',
        'one_card_how' => 'One card for everything: show the QR code when you pay. Staff can add stamps to any program and take payment from your balance.',
        'stamps' => 'Stamps',
        'points' => 'Points',
        'changed' => ':unit:',
        'member' => 'Member',
        'ready' => 'Reward ready',
        'ready_message' => 'Your reward is ready:',
        'next_reward' => ':count more :unit for',
        'rewards' => 'Rewards',
        'how_label' => 'How it works',
        'how' => 'Show the QR code when you pay. Stamps, points and rewards appear here by themselves.',
        'terms' => 'Terms',
        'number' => 'Card number',
        'news' => 'News',
        'no_news' => 'Our messages and offers appear here.',
        'nearby' => 'You are near :name. Show your card at the till.',
        'reservation' => 'Reservations',
        'reservation_link' => 'Book a table online',
        'phone' => 'Phone',
        'email' => 'E-mail',
        'hours' => 'Opening hours',
        'address' => 'Address',
        'website' => 'Website',
        'privacy' => 'Privacy',
        'privacy_link' => 'Privacy policy',
    ],
    'first_reward_stays' => 'The first reward of a program stays; you can change it, but not delete it.',
];
