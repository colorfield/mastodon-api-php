<?php

/**
 * Demo: sign in with Mastodon, call the API, then revoke the token.
 *
 * Run "php -S localhost:8000 -t examples" from the root of the repository,
 * then open http://localhost:8000
 *
 * For local use only: it displays secrets, that a real application must store safely.
 */

declare(strict_types=1);

use Colorfield\Mastodon\Configuration;
use Colorfield\Mastodon\Exception\MastodonException;
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\MastodonOAuth;

require __DIR__ . '/../vendor/autoload.php';

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$configure = static fn (string $instance): Configuration => new Configuration(
    'MyMastodonApp',
    $instance,
    scopes: ['read', 'write'],
    redirectUri: 'http://localhost:8000/',
);
$redirect = static function (string $url): never {
    header('Location: ' . $url);
    exit;
};
$e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES);

$error = null;
$account = null;

try {
    $action = $_POST['action'] ?? null;

    // 1. Register the application, and send the user to the instance.
    if ($action === 'login') {
        $instance = (string) ($_POST['instance'] ?? '');
        $oAuth = new MastodonOAuth($configure($instance));
        // A real application registers once per instance, and stores the credentials.
        $credentials = $oAuth->registerApplication();
        $request = $oAuth->createAuthorizationRequest($credentials);
        $_SESSION = ['instance' => $instance, 'credentials' => $credentials, 'request' => $request];
        $redirect($request->url);
    }

    // 2. The user is back: check the state, then exchange the code for a token.
    if (isset($_GET['code'], $_SESSION['request'])) {
        $request = $_SESSION['request'];
        unset($_SESSION['request']);
        if (!$request->matchesState($_GET['state'] ?? null)) {
            throw new InvalidArgumentException('The state does not match, please try again.');
        }
        $_SESSION['token'] = (new MastodonOAuth($configure($_SESSION['instance'])))
            ->fetchAccessToken($_SESSION['credentials'], (string) $_GET['code'], $request->codeVerifier);
        session_regenerate_id(true);
        $redirect('/');
    }
    if (isset($_GET['error'])) {
        throw new InvalidArgumentException((string) ($_GET['error_description'] ?? $_GET['error']));
    }

    // 4. Revoke the token.
    if ($action === 'logout' && isset($_SESSION['token'])) {
        (new MastodonOAuth($configure($_SESSION['instance'])))
            ->revokeToken($_SESSION['credentials'], $_SESSION['token']);
        $_SESSION = [];
        $redirect('/');
    }

    // 3. Use the API.
    if (isset($_SESSION['token'])) {
        $api = new MastodonAPI($configure($_SESSION['instance']), $_SESSION['token']);
        $account = $api->get('/accounts/verify_credentials');
    }
} catch (MastodonException | InvalidArgumentException $exception) {
    $error = $exception->getMessage();
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mastodon API PHP demo</title>
    <style>
        body { font: 1rem/1.5 system-ui, sans-serif; max-width: 45rem; margin: 2rem auto; padding: 0 1rem; }
        pre { background: #eee; color: #111; padding: 1rem; overflow: auto; }
        [role=alert] { color: #a00; }
    </style>
</head>
<body>
<h1>Mastodon API PHP demo</h1>

<?php if ($error !== null) { ?>
    <p role="alert"><?= $e($error) ?></p>
<?php } ?>

<?php if ($account !== null) { ?>
    <h2>Signed in as <?= $e((string) $account['username']) ?></h2>
    <p>Values for the <code>.env</code> file. Keep them secret.</p>
    <pre><?= $e(sprintf("MASTODON_INSTANCE='%s'\nBEARER='%s'", $_SESSION['instance'], $_SESSION['token']->value)) ?></pre>
    <form method="post" action="/">
        <button name="action" value="logout">Revoke the token</button>
    </form>
    <h2><code>/accounts/verify_credentials</code></h2>
    <pre><?= $e(json_encode($account, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?></pre>
<?php } else { ?>
    <form method="post" action="/">
        <label for="instance">Instance</label>
        <input id="instance" name="instance" value="mastodon.social" required>
        <button name="action" value="login">Sign in with Mastodon</button>
    </form>
<?php } ?>
</body>
</html>
