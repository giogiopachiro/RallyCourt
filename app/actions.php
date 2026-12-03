<?php
declare(strict_types=1);

// Every change to a slot takes the same lock before checking availability.
function changeSlot(Database $db, int $slotId, string $action, array $user): string
{
    $manager = $user['role'] === 'manager';
    if (!in_array($action, ['book', 'join', 'create'], true) || $manager !== ($action === 'create')) {
        throw new DomainException('Sign in as admin to publish sessions, or sign out to book and join as a player.');
    }

    $title = trim((string) ($_POST['title'] ?? ''));
    $capacity = filter_input(INPUT_POST, 'capacity', FILTER_VALIDATE_INT);
    if ($action === 'create' && ($title === '' || strlen($title) > 80 || !$capacity || $capacity < 2 || $capacity > 16)) {
        throw new DomainException('Enter a title up to 80 bytes and a capacity from 2 to 16.');
    }

    $db->transaction(function () use ($db, $slotId, $action, $user, $title, $capacity): void {
        if ($db->engine() === 'SQL Server') {
            $lock = ' WITH (UPDLOCK, HOLDLOCK)';
        } else {
            $lock = ''; // BEGIN IMMEDIATE already serializes SQLite writers.
        }
        $slot = $db->query("SELECT play_date, start_time FROM CourtSlots{$lock} WHERE id = ?", [$slotId])[0] ?? null;
        if (!$slot || $slot['play_date'] . ' ' . $slot['start_time'] <= date('Y-m-d H:i')) {
            throw new DomainException('This time is no longer available.');
        }
        $session = $db->query('SELECT capacity FROM OpenPlaySessions WHERE slot_id = ?', [$slotId])[0] ?? null;

        if ($action === 'join') {
            if (!$session) {
                throw new DomainException('This open play session is unavailable.');
            }
            $players = $db->query('SELECT user_id FROM OpenPlayPlayers WHERE slot_id = ?', [$slotId]);
            foreach ($players as $player) {
                if ((int) $player['user_id'] === (int) $user['id']) {
                    throw new DomainException('You already joined this session.');
                }
            }
            if (count($players) >= (int) $session['capacity']) {
                throw new DomainException('This session is full.');
            }
            $db->query('INSERT INTO OpenPlayPlayers VALUES (?, ?)', [$slotId, (int) $user['id']]);
            return;
        }

        if ($session || $db->query('SELECT slot_id FROM Bookings WHERE slot_id = ?', [$slotId])) {
            throw new DomainException('That court time was just taken. Pick another one.');
        }
        if ($action === 'book') {
            $db->query('INSERT INTO Bookings VALUES (?, ?)', [$slotId, (int) $user['id']]);
        } else {
            $db->query('INSERT INTO OpenPlaySessions VALUES (?, ?, ?, ?)', [
                $slotId, $title, $capacity, (int) $user['id'],
            ]);
        }
    });

    return match ($action) {
        'book' => 'Court booked. Sign in as admin to see your reservation on the manager dashboard.',
        'join' => 'You joined the open play session.',
        'create' => 'Session published. Players can now join from Open Play.',
    };
}
