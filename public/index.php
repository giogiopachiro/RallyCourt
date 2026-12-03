<?php
declare(strict_types=1);

require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/actions.php';
require __DIR__ . '/../app/admin.php';

date_default_timezone_set('Asia/Manila');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'use_strict_mode' => true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function e(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page, string $day = '', int $venue = 0): string
{
    return '?' . http_build_query(array_filter(['page' => $page, 'date' => $day, 'venue' => $venue]));
}

function redirect(string $page, string $day, int $venue = 0): never
{
    header('Location: ' . url($page, $day, $venue), true, 303);
    exit;
}

function timeLabel(string $time): string
{
    return date('g:i A', strtotime($time));
}

function dateLabel(string $date): string
{
    return date('D, M j', strtotime($date));
}

function token(): void
{
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

$page = filter_input(INPUT_GET, 'page', FILTER_UNSAFE_RAW) ?? 'home';
if (!in_array($page, ['home', 'courts', 'about', 'open', 'manager'], true)) {
    $page = 'home';
}
$venueFilter = $page === 'courts' ? (int) filter_input(INPUT_GET, 'venue', FILTER_VALIDATE_INT) : 0;
$today = date('Y-m-d');
$day = (string) ($_GET['date'] ?? '');
$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
if (!$parsed || $parsed->format('Y-m-d') !== $day || $day < $today) {
    $day = date('Y-m-d', strtotime('tomorrow'));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
try {
    $adminHash = adminPasswordHash();
    $manager = adminSignedIn($adminHash);
    $db = new Database();
    $db->updateDemoNames();
    $user = $db->query('SELECT id, name, role FROM Users WHERE id = ?', [$manager ? 2 : 1])[0];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
                throw new DomainException('The form expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'logout') {
                startAdminSession(null);
                $_SESSION['flash'] = ['success', 'Signed out of the manager dashboard.'];
                redirect('home', $day);
            }
            if ($action === 'setup' || $action === 'login') {
                $password = filter_input(INPUT_POST, 'password', FILTER_UNSAFE_RAW) ?? '';
                if ($action === 'setup') {
                    if ($adminHash !== null) {
                        throw new DomainException('The password is already set. Sign in below.');
                    }
                    $confirm = filter_input(INPUT_POST, 'confirmation', FILTER_UNSAFE_RAW) ?? '';
                    $adminHash = setUpAdminPassword($password, $confirm);
                } else {
                    $username = filter_input(INPUT_POST, 'username', FILTER_UNSAFE_RAW);
                    if ($adminHash === null || $username !== ADMIN_USERNAME || !password_verify($password, $adminHash)) {
                        throw new DomainException('The username or password is incorrect.');
                    }
                }
                startAdminSession($adminHash);
                redirect('manager', $day);
            }
            $slotId = filter_input(INPUT_POST, 'slot_id', FILTER_VALIDATE_INT);
            if (!$slotId) {
                throw new DomainException('Choose a court time first.');
            }
            $_SESSION['flash'] = ['success', changeSlot($db, $slotId, $action, $user)];
        } catch (DomainException $error) {
            $_SESSION['flash'] = ['error', $error->getMessage()];
        } catch (Throwable $error) {
            error_log((string) $error);
            $_SESSION['flash'] = ['error', 'The change could not be saved. Please try again.'];
        }
        redirect($page, $day, $venueFilter);
    }

    $courts = [];
    $venues = [];
    $slots = [];
    $sessions = [];
    $bookings = [];
    if ($page === 'courts') {
        $venues = $db->query('SELECT id, name FROM Venues ORDER BY name');
        $venueIds = array_map('intval', array_column($venues, 'id'));
        if (!in_array($venueFilter, $venueIds, true)) {
            $venueFilter = 0;
        }
    }
    if ($page === 'courts' || ($page === 'manager' && $manager)) {
        $slots = $db->query(
            'SELECT s.id, s.court_id, s.start_time, c.name AS court_name,
                    v.name AS venue_name, b.slot_id AS booked, o.slot_id AS open_play
             FROM CourtSlots s
             JOIN Courts c ON c.id = s.court_id
             JOIN Venues v ON v.id = c.venue_id
             LEFT JOIN Bookings b ON b.slot_id = s.id
             LEFT JOIN OpenPlaySessions o ON o.slot_id = s.id
             WHERE s.play_date = ? AND (s.play_date > ? OR s.start_time > ?)
                AND (CAST(? AS INT) = 0 OR c.venue_id = ?)
             ORDER BY v.id, c.id, s.start_time',
            [$day, $today, date('H:i'), $venueFilter, $venueFilter]
        );
    }
    if ($page === 'courts') {
        $courts = $db->query(
            'SELECT c.id, c.name, c.surface, v.name AS venue, v.location
             FROM Courts c JOIN Venues v ON v.id = c.venue_id
             WHERE CAST(? AS INT) = 0 OR v.id = ? ORDER BY v.id, c.id',
            [$venueFilter, $venueFilter]
        );
    }
    if ($page === 'open' || ($page === 'manager' && $manager)) {
        $sessions = $db->query(
            'SELECT o.slot_id, o.title, o.capacity, s.play_date, s.start_time,
                    c.name AS court, v.name AS venue,
                    (SELECT COUNT(*) FROM OpenPlayPlayers p WHERE p.slot_id = o.slot_id) AS joined_count,
                    (SELECT COUNT(*) FROM OpenPlayPlayers p WHERE p.slot_id = o.slot_id AND p.user_id = ?) AS joined
             FROM OpenPlaySessions o
             JOIN CourtSlots s ON s.id = o.slot_id
             JOIN Courts c ON c.id = s.court_id
             JOIN Venues v ON v.id = c.venue_id
             WHERE s.play_date > ? OR (s.play_date = ? AND s.start_time > ?)
             ORDER BY s.play_date, s.start_time, o.slot_id',
            [(int) $user['id'], $today, $today, date('H:i')]
        );
    }
    if ($page === 'manager' && $manager) {
        $bookings = $db->query(
            'SELECT u.name AS player, s.play_date, s.start_time, c.name AS court, v.name AS venue
             FROM Bookings b
             JOIN Users u ON u.id = b.user_id
             JOIN CourtSlots s ON s.id = b.slot_id
             JOIN Courts c ON c.id = s.court_id
             JOIN Venues v ON v.id = c.venue_id
             ORDER BY s.play_date, s.start_time, c.id'
        );
    }
} catch (Throwable $error) {
    error_log((string) $error);
    http_response_code(503);
    $setupError = true;
}

$titles = ['home' => 'Home', 'courts' => 'Book a court', 'about' => 'About pickleball', 'open' => 'Open play', 'manager' => 'Manager dashboard'];
$navigation = ['home' => 'Home', 'courts' => 'Book a court', 'open' => 'Open play', 'about' => 'About pickleball'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titles[$page]) ?> | RallyCourt</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="site-header">
    <div class="shell topbar">
        <a class="wordmark" href="<?= e(url('home')) ?>"><span class="logo" aria-hidden="true">◈</span> RallyCourt</a>
        <nav aria-label="Main navigation">
            <?php foreach ($navigation as $key => $label): ?>
                <a href="<?= e(url($key, $day)) ?>" <?= $page === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!isset($setupError) && $manager): ?>
            <div class="admin-links">
            <a class="role" href="<?= e(url('manager', $day)) ?>" <?= $page === 'manager' ? 'aria-current="page"' : '' ?>>Dashboard</a>
            <form method="post" class="role-form">
                <?php token(); ?>
                <button class="role" name="action" value="logout">Sign out</button>
            </form>
            </div>
        <?php elseif (!isset($setupError)): ?>
            <a class="role" href="<?= e(url('manager', $day)) ?>">Admin sign in</a>
        <?php endif; ?>
    </div>
</header>
<main class="shell">
<?php if (isset($setupError)): ?>
    <section class="panel empty"><h1>Database setup needed</h1><p>Check the PHP terminal for details, then follow the database setup in the README.</p></section>
<?php else: ?>
    <?php if ($flash): ?>
        <p class="notice <?= e($flash[0]) ?>" role="status"><?= e($flash[1]) ?></p>
    <?php endif; ?>
    <?php if ($page === 'home'): ?>
        <section class="hero">
            <div>
                <p class="kicker">PICKLEBALL COURT BOOKING</p>
                <h1>Pick your court.<br><em>Play your game.</em></h1>
                <p>Reserve a pickleball court or join an open-play session.</p>
                <div class="hero-actions">
                    <a class="button lime" href="<?= e(url('courts', $day)) ?>">Book a court</a>
                    <a class="button hero-secondary" href="<?= e(url('open', $day)) ?>">Explore open play</a>
                </div>
            </div>
        </section>
        <section class="home-guide" aria-labelledby="new-to-pickleball">
            <div><h2 id="new-to-pickleball">New to pickleball?</h2><p>Learn how to serve, what the kitchen is, and what to bring to your first game.</p></div>
            <a class="button secondary" href="<?= e(url('about')) ?>">Learn the basics</a>
        </section>
    <?php elseif ($page === 'courts'): ?>
        <section id="schedule">
            <div class="section-head">
                <div class="booking-title"><h1>Book a court</h1><p><?= e(dateLabel($day)) ?> · Manila time · One hour per slot</p></div>
                <form method="get" class="date-form booking-filter">
                    <input type="hidden" name="page" value="courts">
                    <div class="filter-field">
                        <label for="court-date">Play date</label>
                        <input id="court-date" type="date" name="date" min="<?= e($today) ?>" value="<?= e($day) ?>" required>
                    </div>
                    <div class="filter-field">
                        <label for="venue">Venue</label>
                        <select id="venue" name="venue">
                            <option value="0">All venues</option>
                            <?php foreach ($venues as $venue): ?>
                                <option value="<?= e($venue['id']) ?>" <?= $venueFilter === (int) $venue['id'] ? 'selected' : '' ?>><?= e($venue['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="button secondary">Show times</button>
                </form>
            </div>
            <?php if (!$slots): ?><p class="panel empty">There are no scheduled times for these filters.</p><?php endif; ?>
            <p class="photo-note">Court photos illustrate the sample venues. <a href="photo-credits.html">Photo credits</a></p>
            <div class="cards">
                <?php $courtPhotos = [1 => 'center-court.webp', 2 => 'court-two.webp', 3 => 'the-yard.webp']; ?>
                <?php foreach ($courts as $court): ?>
                    <article class="panel court-card">
                        <?php if (isset($courtPhotos[$court['id']])): ?>
                            <img class="court-photo" src="<?= e($courtPhotos[$court['id']]) ?>" alt="" width="640" height="410" loading="lazy">
                        <?php endif; ?>
                        <p class="kicker purple"><?= e($court['venue']) ?> · <?= e($court['location']) ?></p>
                        <h3><?= e($court['name']) ?></h3>
                        <p><?= e($court['surface']) ?></p>
                        <div class="slot-list">
                            <?php foreach ($slots as $slot): ?>
                                <?php if ((int) $slot['court_id'] !== (int) $court['id']) { continue; } ?>
                                <?php $unavailable = $slot['booked'] !== null || $slot['open_play'] !== null; ?>
                                <form method="post">
                                    <?php token(); ?>
                                    <input type="hidden" name="slot_id" value="<?= e($slot['id']) ?>">
                                    <button class="slot" name="action" value="book" <?= $unavailable || $manager ? 'disabled' : '' ?>>
                                        <?= e(timeLabel($slot['start_time'])) ?>
                                        <span><?= $slot['booked'] !== null ? 'Booked' : ($slot['open_play'] !== null ? 'Open play' : ($manager ? 'Available' : 'Book')) ?></span>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php elseif ($page === 'about'): ?>
        <section class="page-title about-intro">
            <div>
                <h1>About pickleball</h1>
                <p>Pickleball is a paddle sport played as singles or doubles. Players hit a perforated plastic ball over a low net on a court that measures 20 by 44 feet.</p>
                <a class="button primary" href="<?= e(url('open', $day)) ?>">Find open play</a>
            </div>
            <img src="about-court.webp" alt="Outdoor pickleball courts with a paddle queue beside the fence" width="900" height="675">
        </section>
        <section class="about-rules" aria-labelledby="rules-title">
            <h2 id="rules-title">Before your first game</h2>
            <details open>
                <summary>What should I bring?</summary>
                <p>Bring a pickleball paddle, a ball suited to the court, shoes with good lateral support, and water. Check whether your venue lends paddles or supplies balls.</p>
            </details>
            <details>
                <summary>How do I serve?</summary>
                <p>Serve diagonally from behind your baseline into the opposite service court. A volley serve uses an upward swing. A drop serve lets the ball bounce before you hit it.</p>
            </details>
            <details>
                <summary>What is the two-bounce rule?</summary>
                <p>Let the serve bounce before returning it. The serving team then lets that return bounce. After those two bounces, either team can hit the ball before it touches the ground.</p>
            </details>
            <details>
                <summary>What is the kitchen?</summary>
                <p>The kitchen is the seven-foot non-volley zone on either side of the net. You can step inside to hit a ball that bounced. When you hit a volley, stay clear of the zone and its line, including during your follow-through.</p>
            </details>
            <details>
                <summary>How do you score?</summary>
                <p>With standard scoring, only the serving side earns points. A common game goes to 11, with a two-point lead needed to win.</p>
            </details>
            <p><a class="text-link" href="https://usapickleball.org/rules/summary/">Read the USA Pickleball rules summary</a></p>
        </section>
    <?php elseif ($page === 'open'): ?>
        <section class="page-title open-banner">
            <div><p class="kicker purple">COMMUNITY SESSIONS</p><h1>Open play</h1><p>Join a doubles session and meet other players on court.</p></div>
            <img src="open-play.webp" alt="" width="640" height="410">
        </section>
        <?php if (!$sessions): ?><p class="panel empty">No upcoming open play sessions.</p><?php endif; ?>
        <div class="cards">
            <?php foreach ($sessions as $item): ?>
                <?php $spots = (int) $item['capacity'] - (int) $item['joined_count']; ?>
                <article class="panel event">
                    <p class="kicker purple"><?= e(dateLabel($item['play_date'])) ?> · <?= e(timeLabel($item['start_time'])) ?></p>
                    <h2><?= e($item['title']) ?></h2>
                    <p><?= e($item['venue']) ?> · <?= e($item['court']) ?></p>
                    <p class="spots"><?= e($spots) ?> of <?= e($item['capacity']) ?> spots open</p>
                    <?php if (!$manager): ?>
                    <form method="post">
                        <?php token(); ?>
                        <input type="hidden" name="slot_id" value="<?= e($item['slot_id']) ?>">
                        <button class="button primary" name="action" value="join" <?= $item['joined'] || $spots <= 0 ? 'disabled' : '' ?>><?= $item['joined'] ? 'Joined' : ($spots <= 0 ? 'Session full' : 'Join session') ?></button>
                    </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <section class="page-title"><p class="kicker purple">FACILITY MANAGEMENT</p><h1>Manager dashboard</h1><p>Review reservations and schedule community sessions.</p></section>
        <?php if (!$manager): ?>
            <section class="panel manager-panel login-panel">
                <?php if ($adminHash !== null): ?>
                    <h2>Admin sign in</h2>
                    <form method="post" class="stack">
                        <?php token(); ?>
                        <label for="username">Username</label>
                        <input id="username" name="username" autocomplete="username" required>
                        <label for="password">Password</label>
                        <input id="password" name="password" type="password" autocomplete="current-password" required>
                        <button class="button primary" name="action" value="login">Sign in</button>
                    </form>
                <?php elseif (isLocalAdminSetup()): ?>
                    <h2>Set your admin password</h2>
                    <p>Your admin username is <strong>admin</strong>. Use at least 10 characters.</p>
                    <form method="post" class="stack">
                        <?php token(); ?>
                        <label for="password">New password</label>
                        <input id="password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
                        <label for="confirmation">Confirm password</label>
                        <input id="confirmation" name="confirmation" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
                        <button class="button primary" name="action" value="setup">Create admin password</button>
                    </form>
                <?php else: ?>
                    <h2>Admin setup required</h2>
                    <p>Open the site from localhost to set an admin password.</p>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <?php $available = array_filter($slots, fn ($slot) => $slot['booked'] === null && $slot['open_play'] === null); ?>
            <div class="dashboard">
                <section class="panel manager-panel">
                    <h2>Court bookings</h2>
                    <?php if (!$bookings): ?><p>No reservations yet. Book a time as the demo player.</p><?php else: ?>
                    <div class="table-wrap"><table>
                        <thead><tr><th scope="col">Court</th><th scope="col">Date and time</th><th scope="col">Player</th></tr></thead>
                        <tbody>
                        <?php foreach ($bookings as $booking): ?>
                            <tr><td><strong><?= e($booking['court']) ?></strong><small><?= e($booking['venue']) ?></small></td>
                            <td><?= e(dateLabel($booking['play_date'])) ?><small><?= e(timeLabel($booking['start_time'])) ?></small></td>
                            <td><?= e($booking['player']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <?php endif; ?>
                    <h2 class="session-heading">Upcoming open play</h2>
                    <?php if (!$sessions): ?><p>No upcoming sessions.</p><?php endif; ?>
                    <?php foreach ($sessions as $item): ?>
                        <div class="session-row"><div><strong><?= e($item['title']) ?></strong><small><?= e(dateLabel($item['play_date'])) ?> · <?= e(timeLabel($item['start_time'])) ?> · <?= e($item['court']) ?></small></div><span><?= e($item['joined_count']) ?>/<?= e($item['capacity']) ?> joined</span></div>
                    <?php endforeach; ?>
                </section>
                <section class="panel manager-panel">
                    <h2>Create open play</h2>
                    <form method="get" class="date-form">
                        <input type="hidden" name="page" value="manager">
                        <label for="manager-date">Play date</label>
                        <div><input id="manager-date" type="date" name="date" min="<?= e($today) ?>" value="<?= e($day) ?>" required><button class="button secondary">Show times</button></div>
                    </form>
                    <?php if (!$available): ?><p>No free court times on this date.</p><?php else: ?>
                        <form method="post" class="stack">
                            <?php token(); ?>
                            <label for="slot">Available court time</label>
                            <select id="slot" name="slot_id" required>
                                <?php foreach ($available as $slot): ?>
                                    <option value="<?= e($slot['id']) ?>"><?= e($slot['venue_name']) ?> · <?= e($slot['court_name']) ?> · <?= e(timeLabel($slot['start_time'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="title">Session title</label>
                            <input id="title" name="title" placeholder="Beginner doubles" maxlength="80" required>
                            <label for="capacity">Player capacity</label>
                            <input id="capacity" name="capacity" type="number" min="2" max="16" value="8" required>
                            <button class="button primary" name="action" value="create">Publish session</button>
                        </form>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
</main>
<footer class="shell footer">
    <div><strong>RallyCourt</strong> · <a class="text-link" href="photo-credits.html">Photo credits</a></div>
    <?php if (!isset($setupError)): ?><span>Class demo · <?= e($user['name']) ?> (<?= e(ucfirst($user['role'])) ?>)</span><?php endif; ?>
</footer>
</body>
</html>
