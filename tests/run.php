<?php

declare(strict_types=1);

// Plain-PHP checks of the Go to top addon, on SQLite in memory, through a
// real App and the core's own router:
//   MODULENTO_CORE=/path/to/modulento php tests/run.php
// Exit code 0 means every check passed.

use Modulento\Core\App;
use Modulento\Core\Kernel;
use Modulento\Core\Support\Auth;
use Modulento\GoToTop\Style;

$here = dirname(__DIR__);
$core = getenv('MODULENTO_CORE') ?: dirname($here) . '/modulento';

if (!is_file($core . '/vendor/autoload.php')) {
    fwrite(STDERR, "No Modulento core with vendor/ found at {$core}.\n"
        . "Set MODULENTO_CORE to a working copy of the core in which \"composer install\" has run.\n");
    exit(1);
}

require $core . '/vendor/autoload.php';

date_default_timezone_set('UTC');

$failed = [];
$checks = 0;

function check(string $label, bool $condition): void
{
    global $failed, $checks;
    $checks++;
    if (!$condition) {
        $failed[] = $label;
    }
}

// --- Database: the part of the core's own schema its pages touch.
$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("CREATE TABLE account (id INTEGER PRIMARY KEY, email TEXT UNIQUE, display_name TEXT, password_hash TEXT, status TEXT,
    status_note TEXT, identity_status TEXT NOT NULL DEFAULT 'none', identity_note TEXT, identity_decided_at TEXT, identity_decided_by INTEGER,
    email_verified_at TEXT, terms_accepted_at TEXT, locale TEXT, created_at TEXT, last_login_at TEXT, demo_mode INTEGER NOT NULL DEFAULT 0)");
$pdo->exec("CREATE TABLE account_billing_profile (account_id INTEGER PRIMARY KEY REFERENCES account (id) ON DELETE CASCADE,
    company_name TEXT, website TEXT, vat_id TEXT, tax_id TEXT, street TEXT, postal_code TEXT, city TEXT, country TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE notification (id INTEGER PRIMARY KEY, account_id INTEGER REFERENCES account (id) ON DELETE CASCADE,
    type TEXT, message_key TEXT, params TEXT, link TEXT, read_at TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE subscription_plan (id INTEGER PRIMARY KEY, slug TEXT UNIQUE, name TEXT, price_cents INTEGER, currency TEXT, period_months INTEGER, features TEXT NOT NULL DEFAULT '', offer_limits TEXT NOT NULL DEFAULT '{}', max_images_per_offer INTEGER NULL, per_seat INTEGER NOT NULL DEFAULT 0, min_quantity INTEGER NOT NULL DEFAULT 1, active INTEGER NOT NULL DEFAULT 1)");
$pdo->exec("CREATE TABLE subscription (id INTEGER PRIMARY KEY, account_id INTEGER REFERENCES account (id) ON DELETE CASCADE, plan_id INTEGER REFERENCES subscription_plan (id), status TEXT, period_end TEXT, provider_ref TEXT NULL, quantity INTEGER NOT NULL DEFAULT 1, stripe_item_ref TEXT NULL, reminded_for TEXT NULL, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE provider (id INTEGER PRIMARY KEY, account_id INTEGER UNIQUE REFERENCES account (id) ON DELETE CASCADE, type TEXT, status TEXT,
    status_note TEXT, name TEXT, slug TEXT UNIQUE, legal_name TEXT, street TEXT, postal_code TEXT, city TEXT, country TEXT, contact_email TEXT, phone TEXT,
    vat_id TEXT, tax_id TEXT, company_register TEXT, self_certified_at TEXT, details_changed_at TEXT, decided_at TEXT, decided_by INTEGER, created_at TEXT, updated_at TEXT,
    avg_response_minutes INTEGER, response_sample_count INTEGER NOT NULL DEFAULT 0, rating_count INTEGER NOT NULL DEFAULT 0, rating_sum INTEGER NOT NULL DEFAULT 0, is_demo INTEGER NOT NULL DEFAULT 0)");
$pdo->exec("CREATE TABLE provider_translation (provider_id INTEGER REFERENCES provider (id) ON DELETE CASCADE, locale TEXT, headline TEXT, description TEXT, PRIMARY KEY (provider_id, locale))");
$pdo->exec("CREATE TABLE page (id INTEGER PRIMARY KEY, status TEXT, role TEXT UNIQUE, in_header INTEGER, in_footer INTEGER, position INTEGER, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE page_translation (page_id INTEGER REFERENCES page (id) ON DELETE CASCADE, locale TEXT, title TEXT, slug TEXT,
    meta_description TEXT, body TEXT, PRIMARY KEY (page_id, locale), UNIQUE (locale, slug))");
$pdo->exec("CREATE TABLE account_token (id INTEGER PRIMARY KEY, account_id INTEGER REFERENCES account (id) ON DELETE CASCADE,
    purpose TEXT, token_hash TEXT UNIQUE, payload TEXT, expires_at TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE rate_limit_attempt (id INTEGER PRIMARY KEY, action TEXT, identifier TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE task_run (name TEXT PRIMARY KEY, last_started_at TEXT, last_finished_at TEXT, last_status TEXT, last_error TEXT)");
$pdo->exec("CREATE TABLE category (id INTEGER PRIMARY KEY, parent_id INTEGER REFERENCES category (id), position INTEGER, created_at TEXT)");
$pdo->exec("CREATE TABLE category_translation (category_id INTEGER REFERENCES category (id) ON DELETE CASCADE, locale TEXT, name TEXT, slug TEXT, PRIMARY KEY (category_id, locale), UNIQUE (locale, slug))");
$pdo->exec("CREATE TABLE offer (id INTEGER PRIMARY KEY, provider_id INTEGER REFERENCES provider (id) ON DELETE CASCADE, type TEXT, category_id INTEGER REFERENCES category (id) ON DELETE SET NULL,
    status TEXT, status_note TEXT, price_from INTEGER, currency TEXT, decided_at TEXT, decided_by INTEGER, published_at TEXT, created_at TEXT, updated_at TEXT,
    rating_count INTEGER NOT NULL DEFAULT 0, rating_sum INTEGER NOT NULL DEFAULT 0, is_demo INTEGER NOT NULL DEFAULT 0)");
$pdo->exec("CREATE TABLE offer_translation (offer_id INTEGER REFERENCES offer (id) ON DELETE CASCADE, locale TEXT, title TEXT, slug TEXT, summary TEXT, description TEXT, PRIMARY KEY (offer_id, locale), UNIQUE (locale, slug))");
$pdo->exec("CREATE TABLE offer_image (id INTEGER PRIMARY KEY, offer_id INTEGER REFERENCES offer (id) ON DELETE CASCADE, name TEXT, extension TEXT, width INTEGER, height INTEGER, position INTEGER, created_at TEXT)");
$pdo->exec("CREATE TABLE custom_field (id INTEGER PRIMARY KEY, entity TEXT, field_key TEXT, type TEXT, required INTEGER NOT NULL DEFAULT 0, position INTEGER NOT NULL DEFAULT 0, type_ids TEXT, created_at TEXT, UNIQUE (entity, field_key))");
$pdo->exec("CREATE TABLE custom_field_translation (field_id INTEGER REFERENCES custom_field (id) ON DELETE CASCADE, locale TEXT, label TEXT, option_labels TEXT, PRIMARY KEY (field_id, locale))");
$pdo->exec("CREATE TABLE custom_field_offer_value (field_id INTEGER REFERENCES custom_field (id) ON DELETE CASCADE, offer_id INTEGER REFERENCES offer (id) ON DELETE CASCADE, locale TEXT NOT NULL DEFAULT '', value TEXT, PRIMARY KEY (field_id, offer_id, locale))");
$pdo->exec("CREATE TABLE custom_field_provider_value (field_id INTEGER REFERENCES custom_field (id) ON DELETE CASCADE, provider_id INTEGER REFERENCES provider (id) ON DELETE CASCADE, locale TEXT NOT NULL DEFAULT '', value TEXT, PRIMARY KEY (field_id, provider_id, locale))");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, buyer_id INTEGER REFERENCES account (id) ON DELETE SET NULL, provider_id INTEGER REFERENCES provider (id) ON DELETE SET NULL,
    offer_id INTEGER REFERENCES offer (id) ON DELETE SET NULL, flow TEXT, state TEXT, previous_state TEXT, state_actor TEXT, buyer_name TEXT, provider_name TEXT, offer_title TEXT,
    total INTEGER, currency TEXT, locale TEXT, payment_method TEXT, payment_state TEXT DEFAULT 'unpaid', paid_at TEXT, data TEXT, due_at TEXT, due_transition TEXT,
    terms_accepted_at TEXT, created_at TEXT, updated_at TEXT, closed_at TEXT)");
$pdo->exec("CREATE TABLE order_item (id INTEGER PRIMARY KEY, order_id INTEGER REFERENCES orders (id) ON DELETE CASCADE, position INTEGER, label TEXT, quantity INTEGER, unit_price INTEGER)");
$pdo->exec("CREATE TABLE order_event (id INTEGER PRIMARY KEY, order_id INTEGER REFERENCES orders (id) ON DELETE CASCADE, transition TEXT, from_state TEXT, to_state TEXT,
    actor_id INTEGER REFERENCES account (id) ON DELETE SET NULL, actor_role TEXT, note TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE order_message (id INTEGER PRIMARY KEY, order_id INTEGER REFERENCES orders (id) ON DELETE CASCADE, account_id INTEGER REFERENCES account (id) ON DELETE SET NULL,
    author_role TEXT, body TEXT, flagged_word TEXT, status TEXT NOT NULL DEFAULT 'visible', decided_at TEXT, decided_by INTEGER REFERENCES account (id) ON DELETE SET NULL, created_at TEXT)");
$pdo->exec("CREATE TABLE order_file (id INTEGER PRIMARY KEY, order_id INTEGER REFERENCES orders (id) ON DELETE CASCADE, event_id INTEGER REFERENCES order_event (id) ON DELETE CASCADE,
    message_id INTEGER REFERENCES order_message (id) ON DELETE CASCADE, account_id INTEGER REFERENCES account (id) ON DELETE SET NULL, author_role TEXT, original_name TEXT, stored_name TEXT, size INTEGER, created_at TEXT)");
$pdo->exec("CREATE TABLE review (id INTEGER PRIMARY KEY, order_id INTEGER UNIQUE REFERENCES orders (id) ON DELETE CASCADE, offer_id INTEGER REFERENCES offer (id) ON DELETE SET NULL,
    provider_id INTEGER REFERENCES provider (id) ON DELETE CASCADE, author_id INTEGER REFERENCES account (id) ON DELETE SET NULL, author_name TEXT, rating INTEGER, body TEXT, locale TEXT,
    status TEXT DEFAULT 'published', status_note TEXT, reply TEXT, replied_at TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE provider_payment (provider_id INTEGER REFERENCES provider (id) ON DELETE CASCADE, method TEXT, data TEXT, status TEXT, updated_at TEXT, PRIMARY KEY (provider_id, method))");
$pdo->exec("CREATE TABLE order_payment (id INTEGER PRIMARY KEY, order_id INTEGER REFERENCES orders (id) ON DELETE CASCADE, method TEXT, provider_reference TEXT, status TEXT,
    amount INTEGER, currency TEXT, created_at TEXT, updated_at TEXT, UNIQUE (method, provider_reference))");
$pdo->exec("CREATE TABLE account_avatar (account_id INTEGER PRIMARY KEY REFERENCES account (id) ON DELETE CASCADE, name TEXT, extension TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE offer_message (id INTEGER PRIMARY KEY, offer_id INTEGER REFERENCES offer (id) ON DELETE CASCADE, asker_id INTEGER REFERENCES account (id) ON DELETE CASCADE, author_id INTEGER REFERENCES account (id) ON DELETE SET NULL, body TEXT,
    flagged_word TEXT, status TEXT NOT NULL DEFAULT 'visible', decided_at TEXT, decided_by INTEGER REFERENCES account (id) ON DELETE SET NULL, created_at TEXT)");
$pdo->exec("CREATE TABLE message_seen (account_id INTEGER REFERENCES account (id) ON DELETE CASCADE, scope TEXT, ref_id INTEGER, sub_id INTEGER DEFAULT 0, seen_id INTEGER, PRIMARY KEY (account_id, scope, ref_id, sub_id))");
$pdo->exec("CREATE TABLE admin_log (id INTEGER PRIMARY KEY, created_at TEXT, actor_id INTEGER REFERENCES account (id) ON DELETE SET NULL, action TEXT, target_id INTEGER REFERENCES account (id) ON DELETE SET NULL, detail TEXT NOT NULL DEFAULT '')");
$pdo->exec("CREATE TABLE account_preference (account_id INTEGER REFERENCES account (id) ON DELETE CASCADE, name TEXT, value TEXT, PRIMARY KEY (account_id, name))");
$pdo->exec("CREATE TABLE account_rating (id INTEGER PRIMARY KEY, rater_id INTEGER REFERENCES account (id) ON DELETE SET NULL, rater_name TEXT,
    rated_id INTEGER REFERENCES account (id) ON DELETE CASCADE, rating INTEGER, body TEXT, locale TEXT, status TEXT DEFAULT 'published',
    status_note TEXT, reply TEXT, replied_at TEXT, created_at TEXT, UNIQUE (rater_id, rated_id))");
$pdo->exec("CREATE TABLE role (id INTEGER PRIMARY KEY, name TEXT)");
$pdo->exec("CREATE TABLE role_permission (role_id INTEGER REFERENCES role (id) ON DELETE CASCADE, permission TEXT)");
$pdo->exec("CREATE TABLE account_role (account_id INTEGER REFERENCES account (id) ON DELETE CASCADE, role_id INTEGER REFERENCES role (id) ON DELETE CASCADE)");
$pdo->exec("CREATE TABLE extension (id TEXT PRIMARY KEY, version TEXT, enabled INTEGER)");
$pdo->exec("CREATE TABLE setting (name TEXT PRIMARY KEY, value TEXT)");
$pdo->exec("CREATE TABLE media (id INTEGER PRIMARY KEY, file TEXT UNIQUE, title TEXT, width INTEGER, height INTEGER, bytes INTEGER, created_at TEXT)");
$pdo->exec("CREATE TABLE package (kind TEXT, id TEXT, repo TEXT, version TEXT, installed_at TEXT, PRIMARY KEY (kind, id))");

$pdo->exec("CREATE TABLE layout_draft (scope TEXT PRIMARY KEY, seq INTEGER, version INTEGER, base_hash TEXT, updated_by INTEGER, updated_at TEXT)");
$pdo->exec("CREATE TABLE layout_step (scope TEXT, seq INTEGER, tag TEXT, data TEXT, PRIMARY KEY (scope, seq))");
$pdo->exec('PRAGMA foreign_keys = ON');

$pdo->exec("INSERT INTO setting VALUES ('core.languages', 'de,en'), ('core.default_language', 'de')");
$testHash = password_hash('correct horse battery', PASSWORD_BCRYPT, ['cost' => 4]);
$insertAccount = $pdo->prepare("INSERT INTO account (id, email, password_hash, status, email_verified_at, locale, created_at) VALUES (?, ?, ?, ?, '2026-01-01 00:00:00', 'de', '2026-01-01 00:00:00')");
foreach ([[1, 'provider@example.test', 'active'], [2, 'other-provider@example.test', 'active'], [3, 'admin@example.test', 'active'], [4, 'nobody@example.test', 'active']] as [$id, $email, $status]) {
    $insertAccount->execute([$id, $email, $testHash, $status]);
}
$pdo->exec("INSERT INTO role VALUES (1, 'admin')");
$pdo->exec("INSERT INTO role_permission VALUES (1, '*')");
$pdo->exec("INSERT INTO account_role VALUES (3, 1)");
$pdo->exec("INSERT INTO extension (id, version, enabled) VALUES ('gototop', '0', 1)");

$uploads = sys_get_temp_dir() . '/modulento-gototop-test-' . bin2hex(random_bytes(4));
mkdir($uploads . '/extensions', 0777, true);
symlink($here, $uploads . '/extensions/gototop');

$testThemes = sys_get_temp_dir() . '/modulento-gototop-test-themes-' . bin2hex(random_bytes(4));
mkdir($testThemes, 0777, true);
symlink($core . '/themes/default', $testThemes . '/default');
symlink($core . '/themes/admin', $testThemes . '/admin');

$config = [
    'app' => [
        'env' => 'dev', 'url' => 'https://gototop.example', 'name' => 'Testseite', 'root' => $core,
        'extensions' => $uploads . '/extensions', 'uploads' => $uploads, 'secret_key' => $uploads . '/secret.key',
        'themes' => $testThemes, 'work' => sys_get_temp_dir() . '/modulento-gototop-test-work-' . bin2hex(random_bytes(4)),
    ],
    'update' => ['token' => ''],
    'packages' => ['sources' => []],
    'mail' => ['from' => 'noreply@example.test', 'transport' => 'log', 'log_path' => sys_get_temp_dir() . '/modulento-gototop-test-mail-' . bin2hex(random_bytes(4)) . '.log'],
];

file_put_contents($config['app']['secret_key'], bin2hex(random_bytes(32)));

/** @return array{status: int, body: string} */
function request(PDO $pdo, array $config, string $core, string $method, string $path, int|false|null $accountId, array $post = []): array
{
    if ($accountId !== false) {
        $_SESSION = [];
    }
    if (is_int($accountId)) {
        $hash = $pdo->query('SELECT password_hash FROM account WHERE id = ' . $accountId)->fetchColumn();
        $_SESSION = ['account_id' => $accountId, 'auth_stamp' => Auth::stamp((string) $hash)];
    }
    $_SESSION['_csrf'] = 'test-token';
    if ($method === 'POST') {
        $post += ['_csrf' => 'test-token'];
    }
    $_POST = $post;
    parse_str((string) parse_url($path, PHP_URL_QUERY), $_GET);
    $_SERVER['REQUEST_URI'] = $path;
    unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_REFERER']);
    http_response_code(200);

    $app = new App($config, $pdo, 'de');
    $app->translator->load($core . '/core/lang', 'core');
    Kernel::registerCore($app);
    $app->extensions->loadEnabled($app);
    Kernel::registerLast($app);
    Kernel::loadThemeTexts($app);
    $redirect = Kernel::prepareRequest($app, $path, startSession: false);

    ob_start();
    if ($redirect === null) {
        $app->router->dispatch($method, $app->path);
    }
    $body = (string) ob_get_clean();

    return ['status' => (int) http_response_code(), 'body' => $body];
}

$get = fn (string $path, int|false|null $who = null) => request($pdo, $config, $core, 'GET', $path, $who);
$post = fn (string $path, array $data, int|false|null $who = null) => request($pdo, $config, $core, 'POST', $path, $who, $data);
$css = function (string $page) use ($get): string {
    preg_match('#href="(/go-to-top/[0-9a-f]{16}\.css)"#', $page, $address);

    return isset($address[1]) ? $get($address[1])['body'] : '';
};
$stored = fn (): array => json_decode((string) $pdo->query("SELECT value FROM setting WHERE name = 'gototop.style'")->fetchColumn(), true) ?: [];

// --- On the website ------------------------------------------------------------
$page = $get('/login')['body'];
check('page: the button is there once, before </body>, with a name for screen readers', substr_count($page, '<button type="button" class="gototop ') === 1
    && strpos($page, 'class="gototop ') < strpos($page, '</body>') && str_contains($page, 'aria-label="Nach oben"'));
check('page: only the chosen arrow is sent', substr_count($page, 'data-icon=') === 1);
check('page: a fresh installation uses the colours of the theme', str_contains($css($page), '--gototop-size: 48px;') && !str_contains($css($page), '--gototop-background'));
check('page: no inline style, the security policy would drop it', !str_contains(substr($page, (int) strpos($page, 'gototop.css')), 'style="'));
check('page: in the language of the page', str_contains($get('/en/login')['body'], 'aria-label="Back to top"'));
check('page: not in the administration', !str_contains($get('/admin/pages', 3)['body'], 'gototop.js'));
check('page: not while a page is edited in place', !str_contains($get('/?edit=1', 3)['body'], 'gototop.js') && str_contains($get('/', 3)['body'], 'gototop.js'));

// --- The settings ----------------------------------------------------------------
check('settings: only for whoever may change settings', $get('/admin/go-to-top', 4)['status'] === 403 && $post('/admin/go-to-top', ['size' => '90'], 4)['status'] === 403 && $stored() === []);
$form = $get('/admin/go-to-top', 3);
check('settings: the form and the preview with every arrow', $form['status'] === 200 && str_contains($form['body'], 'is-preview') && substr_count($form['body'], 'data-icon=') === 4);
check('settings: every text is translated', !preg_match('/gototop\.(field|shape|icon|position|section)\./', $form['body'] . $get('/en/admin/go-to-top', 3)['body']));

$own = ['position' => 'middle-left', 'side' => '10', 'bottom' => '20', 'size' => '64', 'icon' => 'arrow', 'icon_size' => '60', 'shape' => 'hexagon', 'radius' => '8',
    'background' => '#AA0000', 'colour' => '#00ff00', 'hover_background' => '#0000ff', 'hover_colour' => '#ffffff', 'border' => '3', 'border_colour' => '#123456', 'opacity' => '80', 'after' => '0'];
$before = $css($page);
$post('/admin/go-to-top', $own, 3);
$page = $get('/login')['body'];
check('settings: place, shape and arrow reach the page; what was not ticked is off', str_contains($page, 'class="gototop is-hexagon at-middle-left not-on-phones"')
    && str_contains($page, 'data-icon="arrow"') && str_contains($page, 'data-after="0"'));
$now = $css($page);
check('settings: sizes and colours reach the stylesheet, which has a new address', str_contains($now, '--gototop-size: 64px;') && str_contains($now, '--gototop-background: #aa0000;')
    && str_contains($now, '--gototop-opacity: 0.8;') && str_contains($now, '--gototop-border-colour: #123456;') && $now !== $before);
check('settings: the form shows what was saved', str_contains($get('/admin/go-to-top', 3)['body'], 'value="hexagon" selected'));

$post('/admin/go-to-top', ['position' => 'elsewhere', 'size' => '9999', 'opacity' => '-5', 'side' => 'x', 'colour' => 'red;} body { display: none', 'shape' => ['circle'], 'theme_colours' => ''] + $own, 3);
$values = $stored();
check('settings: values outside the limits are brought back in, nonsense becomes the default', $values['position'] === 'bottom-right' && $values['size'] === 160 && $values['opacity'] === 20
    && $values['side'] === 24 && $values['shape'] === 'circle' && $values['colour'] === '#ffffff');
$pdo->exec("UPDATE setting SET value = '{\"colour\":\"red;} body { display: none\",\"size\":\"1e9\"}' WHERE name = 'gototop.style'");
check('settings: what is stored is checked again before it becomes a stylesheet', !str_contains($css($get('/login')['body']), 'body') && str_contains($css($get('/login')['body']), '--gototop-size: 160px;'));

$post('/admin/go-to-top', ['reset' => '1'] + $own, 3);
check('settings: reset goes back to the start', $stored() === [] && str_contains($get('/login')['body'], 'class="gototop is-circle at-bottom-right has-shadow"'));

// --- What belongs together stays together --------------------------------------------
$preview = (string) file_get_contents($here . '/assets/preview.js');
preg_match_all('/--gototop-([a-z-]+):/', $now, $names);
$missing = array_filter($names[1], fn (string $name): bool => !str_contains($preview, "'" . $name . "'"));
check('preview: knows every value of the stylesheet', $names[1] !== [] && $missing === []);
$sheet = (string) file_get_contents($here . '/assets/gototop.css');
check('stylesheet: knows every shape and place', array_filter([...array_map(fn ($s) => 'is-' . $s, array_diff(Style::CHOICES['shape'], ['square'])), ...array_map(fn ($p) => 'at-' . $p, Style::CHOICES['position'])],
    fn (string $class): bool => !str_contains($sheet, '.' . $class)) === []);
$keys = fn (string $locale): array => array_keys(require $here . '/lang/' . $locale . '.php');
check('languages: the same texts in both', $keys('de') === $keys('en'));

if ($failed !== []) {
    foreach ($failed as $label) {
        echo "FAIL {$label}\n";
    }
    echo count($failed) . " of {$checks} checks failed\n";
    exit(1);
}
echo "OK ({$checks} checks)\n";
