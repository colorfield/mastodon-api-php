<?php

/**
 * Minimal Mastodon instance, for the integration tests.
 *
 * Follows the rules of https://docs.joinmastodon.org/methods/ that the
 * library depends on, and refuses what Mastodon refuses. The user always
 * approves the authorization. Started by MockServer.
 */

declare(strict_types=1);

$stateFile = getenv('MOCK_SERVER_STATE') ?: throw new RuntimeException('MOCK_SERVER_STATE is not defined.');
$state = is_file($stateFile)
    ? json_decode((string) file_get_contents($stateFile), true, flags: JSON_THROW_ON_ERROR)
    : ['apps' => [], 'codes' => [], 'tokens' => [], 'media' => [], 'statuses' => []];

$save = static function () use (&$state, $stateFile): void {
    // In one step, as the streaming host can read it at any time.
    file_put_contents($stateFile . '.new', json_encode($state, JSON_THROW_ON_ERROR));
    rename($stateFile . '.new', $stateFile);
};
$respond = static function (array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data ?: new stdClass(), JSON_THROW_ON_ERROR);
    exit;
};
$fail = static fn (int $status, string $error, string $description = ''): never => $respond(
    array_filter(['error' => $error, 'error_description' => $description]),
    $status,
);

$method = $_SERVER['REQUEST_METHOD'];
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$route = $method . ' ' . $path;

// Like Mastodon, the body is only read on methods that have one.
$body = [];
if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
    $body = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
        ? json_decode((string) file_get_contents('php://input'), true) ?? []
        : $_POST;
}

$isSubset = static fn (string $requested, string $allowed): bool
    => array_diff(explode(' ', $requested), explode(' ', $allowed)) === [];

$authenticateClient = static function () use (&$state, $body, $fail): array {
    $app = $state['apps'][$body['client_id'] ?? ''] ?? null;
    if ($app === null || !hash_equals($app['client_secret'], $body['client_secret'] ?? '')) {
        $fail(401, 'invalid_client', 'Client authentication failed');
    }

    return $app;
};

$issueToken = static function (string $clientId, string $scope, ?string $user) use (&$state, $save, $respond): never {
    $token = bin2hex(random_bytes(16));
    $state['tokens'][$token] = ['client_id' => $clientId, 'scope' => $scope, 'user' => $user];
    $save();
    $respond(['access_token' => $token, 'token_type' => 'Bearer', 'scope' => $scope, 'created_at' => time()]);
};

$requireUser = static function (string $scope) use (&$state, $fail): void {
    $bearer = preg_replace('/^Bearer /', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $token = $state['tokens'][$bearer] ?? null;
    if ($token === null) {
        $fail(401, 'The access token is invalid');
    }
    if ($token['user'] === null) {
        $fail(422, 'This method requires an authenticated user');
    }
    $granted = explode(' ', $token['scope']);
    if (!in_array($scope, $granted, true) && !in_array(explode(':', $scope)[0], $granted, true)) {
        $fail(403, 'This action is outside the authorized scopes');
    }
};

$streamingUrl = getenv('MOCK_SERVER_STREAMING') ?: '';
if ($streamingUrl !== '' && str_starts_with($path, '/api/v1/streaming/')) {
    header('Location: ' . $streamingUrl . $_SERVER['REQUEST_URI'], true, 301);
    exit;
}

switch ($route) {
    case 'GET /health':
        $respond(['status' => 'OK']);

        // no break
    case 'POST /api/v1/apps':
        if (($body['client_name'] ?? '') === '' || ($body['redirect_uris'] ?? '') === '') {
            $fail(422, "Validation failed: Application name can't be blank, Redirect URI can't be blank");
        }
        $app = [
            'id' => (string) (count($state['apps']) + 1),
            'name' => $body['client_name'],
            'website' => $body['website'] ?? null,
            'scopes' => $body['scopes'] ?? 'read',
            'redirect_uris' => $body['redirect_uris'],
            'client_id' => bin2hex(random_bytes(16)),
            'client_secret' => bin2hex(random_bytes(16)),
        ];
        $state['apps'][$app['client_id']] = $app;
        $save();
        $respond([
            'scopes' => explode(' ', $app['scopes']),
            'redirect_uris' => [$app['redirect_uris']],
            'client_secret_expires_at' => 0,
        ] + $app);

        // no break
    case 'GET /oauth/authorize':
        $app = $state['apps'][$_GET['client_id'] ?? ''] ?? null;
        if (
            $app === null
            || ($_GET['response_type'] ?? '') !== 'code'
            || ($_GET['redirect_uri'] ?? '') !== $app['redirect_uris']
            || !$isSubset($_GET['scope'] ?? 'read', $app['scopes'])
            || ($_GET['code_challenge_method'] ?? 'S256') !== 'S256'
        ) {
            $fail(400, 'invalid_request');
        }
        $code = bin2hex(random_bytes(16));
        $state['codes'][$code] = [
            'client_id' => $app['client_id'],
            'redirect_uri' => $_GET['redirect_uri'],
            'scope' => $_GET['scope'] ?? 'read',
            'code_challenge' => $_GET['code_challenge'] ?? null,
        ];
        $save();
        if ($_GET['redirect_uri'] === 'urn:ietf:wg:oauth:2.0:oob') {
            echo $code;
            exit;
        }
        header('Location: ' . $_GET['redirect_uri'] . '?' . http_build_query(
            ['code' => $code] + array_filter(['state' => $_GET['state'] ?? null])
        ), true, 302);
        exit;

    case 'POST /oauth/token':
        $app = $authenticateClient();
        if (($body['grant_type'] ?? '') === 'client_credentials') {
            $scope = $body['scope'] ?? 'read';
            if (!$isSubset($scope, $app['scopes'])) {
                $fail(400, 'invalid_scope', 'The requested scope is invalid, unknown, or malformed.');
            }
            $issueToken($app['client_id'], $scope, null);
        }
        if (($body['grant_type'] ?? '') !== 'authorization_code') {
            $fail(400, 'unsupported_grant_type', 'The authorization grant type is not supported.');
        }
        $grant = $state['codes'][$body['code'] ?? ''] ?? null;
        $challenge = rtrim(strtr(
            base64_encode(hash('sha256', $body['code_verifier'] ?? '', true)),
            '+/',
            '-_'
        ), '=');
        if (
            $grant === null
            || $grant['client_id'] !== $app['client_id']
            || $grant['redirect_uri'] !== ($body['redirect_uri'] ?? '')
            || ($grant['code_challenge'] !== null && !hash_equals($grant['code_challenge'], $challenge))
        ) {
            $fail(400, 'invalid_grant', 'The provided authorization grant is invalid, expired, revoked.');
        }
        unset($state['codes'][$body['code']]);
        $issueToken($app['client_id'], $grant['scope'], 'alice');

        // no break
    case 'POST /oauth/revoke':
        $app = $authenticateClient();
        $token = $state['tokens'][$body['token'] ?? ''] ?? null;
        if ($token !== null && $token['client_id'] !== $app['client_id']) {
            $fail(403, 'unauthorized_client', 'You are not authorized to revoke this token');
        }
        unset($state['tokens'][$body['token'] ?? '']);
        $save();
        $respond([]);

        // no break
    case 'GET /api/v2/instance':
        $respond([
            'domain' => $_SERVER['HTTP_HOST'],
            'version' => '5.0.1',
            'configuration' => [
                'urls' => ['streaming' => preg_replace('/^http/', 'ws', $streamingUrl ?: 'http://' . $_SERVER['HTTP_HOST'])],
            ],
        ]);

        // no break
    case 'GET /api/v1/streaming/user':
        if (!isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $fail(401, 'Missing access token');
        }
        $requireUser('read:statuses');
        header('Content-Type: text/event-stream');
        $send = static function (string $text): void {
            echo $text;
            ob_get_level() > 0 && ob_flush();
            flush();
        };
        $send(":)\n");
        $send("event: filters_changed\ndata: undefined\n\n");
        // Sends the next status that is posted, then closes the connection.
        $known = count($state['statuses']);
        for ($i = 0; $i < 100; $i++) {
            $statuses = json_decode((string) file_get_contents($stateFile), true, flags: JSON_THROW_ON_ERROR)['statuses'];
            if (count($statuses) > $known) {
                $send(":thump\nevent: update\ndata: " . json_encode(end($statuses), JSON_THROW_ON_ERROR) . "\n\n");
                break;
            }
            usleep(50_000);
        }
        exit;

    case 'GET /api/v1/accounts/verify_credentials':
        $requireUser('read:accounts');
        $respond(['id' => '1', 'username' => 'alice', 'acct' => 'alice', 'display_name' => 'Alice']);

        // no break
    case 'GET /api/v1/trends/tags':
        $respond(array_map(
            static fn (int $i): array => ['name' => 'tag' . $i, 'history' => []],
            range(1, (int) ($_GET['limit'] ?? 10)),
        ));

        // no break
    case 'GET /api/v1/notifications':
        $requireUser('read:notifications');
        $types = (array) ($_GET['types'] ?? ['mention', 'poll', 'follow']);
        $respond(array_map(static fn (string $type): array => ['id' => '1', 'type' => $type], $types));

        // no break
    case 'POST /api/v2/media':
        $requireUser('write:media');
        $file = $_FILES['file'] ?? null;
        if ($file === null || $file['error'] !== UPLOAD_ERR_OK || $file['size'] === 0) {
            $fail(422, "Validation failed: File can't be blank");
        }
        // Like Mastodon, the type comes from the content, and only images are processed at once.
        $type = explode('/', (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']))[0];
        $id = (string) (count($state['media']) + 1);
        $state['media'][$id] = [
            'id' => $id,
            'type' => $type,
            'url' => 'https://files.mastodon.example/original/' . $file['name'],
            'preview_url' => 'https://files.mastodon.example/small/' . $file['name'],
            'remote_url' => null,
            'meta' => new stdClass(),
            'description' => $body['description'] ?? null,
            'blurhash' => null,
            // Not in Mastodon: lets the tests check what was received.
            'mock_sha256' => hash_file('sha256', $file['tmp_name']),
        ];
        $save();
        $respond(
            $type === 'image' ? $state['media'][$id] : ['url' => null] + $state['media'][$id],
            $type === 'image' ? 200 : 202,
        );

        // no break
    case 'GET /api/v1/media/1':
    case 'GET /api/v1/media/2':
        $requireUser('write:media');
        $media = $state['media'][basename($path)] ?? null;
        if ($media === null) {
            $fail(404, 'Record not found');
        }
        // The first check is always too early.
        $state['checked'][$media['id']] = ($state['checked'][$media['id']] ?? 0) + 1;
        $save();
        $isProcessed = $media['type'] === 'image' || $state['checked'][$media['id']] > 1;
        $respond($isProcessed ? $media : ['url' => null] + $media, $isProcessed ? 200 : 206);

        // no break
    case 'POST /api/v1/statuses':
        $requireUser('write:statuses');
        $attachments = array_intersect_key($state['media'], array_flip($body['media_ids'] ?? []));
        if (($body['status'] ?? '') === '' && $attachments === []) {
            $fail(422, "Validation failed: Text can't be blank");
        }
        $status = [
            'id' => '10',
            'content' => '<p>' . htmlspecialchars($body['status'] ?? '') . '</p>',
            'media_attachments' => array_values($attachments),
        ];
        $state['statuses'][] = $status;
        $save();
        $respond($status);

        // no break
    case 'DELETE /api/v1/statuses/10':
        $requireUser('write:statuses');
        $respond(['id' => '10']);

        // no break
    default:
        $fail(404, 'Record not found');
}
