# Mastodon API PHP

PHP wrapper for the Mastodon API, that includes OAuth helpers. Guzzle based.

This is a plain API wrapper, so it makes it more resilient to changes (new parameters, ...) from the API
by letting the developer pass the desired endpoint and parameters.

Upgrading from 0.1? The API has changed, see [UPGRADE.md](UPGRADE.md).

## Quick start

Requires PHP 8.2.

```bash
composer require colorfield/mastodon-api
```

Then get endpoints from the [Mastodon API documentation](https://docs.joinmastodon.org/methods/).

### Get public data

Some endpoints do not require any authentication.

```php
use Colorfield\Mastodon\MastodonAPI;

$api = new MastodonAPI('mastodon.social');

$tags = $api->get('/trends/tags', ['limit' => 5]);
```

Each instance decides what is public: `/timelines/public` requires a user on mastodon.social, for example.

## Authenticate with OAuth

Users sign in on their instance, then come back to your application with a code that you exchange for a token.
[PKCE](https://datatracker.ietf.org/doc/html/rfc7636) and the `state` parameter are handled by the library.

```mermaid
sequenceDiagram
    participant User
    participant Application
    participant Instance
    Application->>Instance: registerApplication(), once per instance
    Instance-->>Application: client credentials
    Application->>User: createAuthorizationRequest(), redirect to its url
    User->>Instance: authorizes the application
    Instance-->>Application: callback with a code and the state
    Application->>Instance: completeAuthorization()
    Instance-->>Application: access token
```

### 1. Register your application

```php
use Colorfield\Mastodon\Application;
use Colorfield\Mastodon\MastodonOAuth;

$application = new Application(
    'MyMastodonApp',
    scopes: ['read:accounts', 'write:statuses'],
    redirectUri: 'https://example.com/callback',
    website: 'https://example.com',
);
$oAuth = new MastodonOAuth('mastodon.social', $application);

$credentials = $oAuth->registerApplication();
```

Do this once per instance. Store `$credentials->clientId` and `$credentials->clientSecret`, then reuse them:

```php
use Colorfield\Mastodon\OAuth\ClientCredentials;

$credentials = new ClientCredentials($clientId, $clientSecret);
```

The application is the same on every instance, but the credentials only work on the instance that issued them.
If your users come from several instances, store the credentials by instance. `Instance` gives a key that is the
same however the domain was typed:

```php
use Colorfield\Mastodon\Instance;

$instance = new Instance(' Mastodon.Social '); // $instance->url is 'https://mastodon.social'
$oAuth = new MastodonOAuth($instance, $application);
```

Scopes default to `read` and `write`. Request only what you need,
[more about scopes](https://docs.joinmastodon.org/api/oauth-scopes/).

### 2. Send the user to the instance

```php
$request = $oAuth->createAuthorizationRequest($credentials);
$_SESSION['mastodon'] = $request;
header('Location: ' . $request->url);
```

![Authorize your application](documentation/images/mastodon-authorize.png?raw=true "Authorize your application")

The second argument accepts the other parameters of the
[authorization page](https://docs.joinmastodon.org/methods/oauth/#authorize). For example, to propose to create an
account instead of signing in, since Mastodon 5.0:

```php
$request = $oAuth->createAuthorizationRequest($credentials, ['prompt' => 'create']);
```

### 3. Get the token in the callback

```php
$request = $_SESSION['mastodon'];
unset($_SESSION['mastodon']);

$token = $oAuth->completeAuthorization($credentials, $request, $_GET);
```

Pass the query string of the callback as is. The library checks the `state`, then exchanges the code. It throws an
`AuthorizationDeniedException` if the user refused, and an `InvalidCallbackException` if the callback cannot be
trusted, see [Errors](#errors).

Store `$token->value` as a secret: it does not expire.

### Without a callback

Command line tools can omit `redirectUri`. Mastodon then displays the code, that the user copies in your application.
Keep the `$request` to exchange it: `$oAuth->completeAuthorization($credentials, $request, ['code' => $code])`.

![Authorization code](documentation/images/mastodon-authorization-code.png?raw=true "Authorization code")

### Other operations

```php
// Token of the application itself, not linked to a user.
$appToken = $oAuth->fetchAppToken($credentials);

// On logout.
$oAuth->revokeToken($credentials, $token);
```

## Use the API

```php
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;

$api = new MastodonAPI('mastodon.social', new AccessToken($bearer));

$account = $api->get('/accounts/verify_credentials');
$followers = $api->get("/accounts/{$account['id']}/followers", ['limit' => 10]);

$status = $api->post('/statuses', ['status' => 'Hello']);
$api->put("/statuses/{$status['id']}", ['status' => 'Hello Mastodon']);
$api->delete("/statuses/{$status['id']}");

$api->patch('/accounts/update_credentials', ['display_name' => 'Alice']);
```

Responses are decoded as arrays. Endpoints use the version 1 of the API by default, prefix them for another one:

```php
$results = $api->get('/v2/search', ['q' => 'mastodon', 'type' => 'hashtags']);
```

### Files

Give a `File` to the parameters that expect one:

```php
use Colorfield\Mastodon\File;

$media = $api->post('/v2/media', [
    'file' => File::fromPath('/path/to/elephant.jpg'),
    'description' => 'An elephant in the savanna',
]);
$api->post('/statuses', ['status' => 'Hello', 'media_ids' => [$media['id']]]);

$api->patch('/accounts/update_credentials', ['avatar' => File::fromPath('/path/to/avatar.png')]);
```

The extension gives the type of the file. If the path has none, like the temporary file of a form, add a name:
`File::fromPath($_FILES['image']['tmp_name'], $_FILES['image']['name'])`. For a file that is not on the disk, use
`File::fromContents($contents, 'chart.png')`.

Images are ready at once. Videos and sounds are processed later, their `url` is `null` in the meantime. Wait for it
before attaching them to a status:

```php
for ($i = 0; $media['url'] === null && $i < 30; $i++) {
    sleep(2);
    $media = $api->get("/media/{$media['id']}");
}
```

Requests are limited to 30 seconds. For large files, define a longer `timeout` in a
[custom HTTP client](#custom-http-client).

### Streaming

`stream()` receives events as they happen, from the
[streaming endpoints](https://docs.joinmastodon.org/methods/streaming/). The connection stays open: use it in a command
line process, not in a web page. It requires the token of a user, with the `read:statuses` scope, and
`read:notifications` for the notifications.

```php
foreach ($api->stream('/streaming/user') as $event) {
    if ($event->name === 'update') {
        echo $event->payload['account']['acct'], ': ', $event->payload['content'], PHP_EOL;
    }
}
```

The payload is an array for an entity, a string for an identifier (`delete`), or `null`.

The loop ends when the instance closes the connection. It happens when the instance restarts, but also on a schedule:
some instances close every connection after a few seconds, like mastodon.social after 15 seconds. Reconnect at once
when the loop ends. A lost connection throws a `TransportException`, at most one minute after the last sign of life of
the instance: reconnect after a longer pause. Events sent between two connections are lost: read the timeline to catch
up.

```php
while (true) {
    try {
        foreach ($api->stream('/streaming/user') as $event) {
            // ...
        }
        sleep(1); // Closed by the instance.
    } catch (TransportException) {
        sleep(10); // Lost.
    }
}
```

PHP must have `allow_url_fopen` enabled, which is the default. With a [custom HTTP client](#custom-http-client), keep the
default handler of Guzzle: cURL alone waits for the end of the response.

### Pagination

Lists are returned page by page. `getPage()` gives the items of a page, and the parameters of the next and
previous ones, that Mastodon sends in the `Link` header:

```php
$page = $api->getPage("/accounts/{$account['id']}/followers", ['limit' => 80]);

foreach ($page->items as $follower) {
    // ...
}

if ($page->next !== null) {
    $page = $api->getPage("/accounts/{$account['id']}/followers", $page->next);
}
```

`$page->next` and `$page->previous` are plain arrays: keep them in a session or in a URL of your application to
continue later. They are `null` when there is no other page.

To read everything, loop until there is no next page:

```php
$params = ['limit' => 80];
do {
    $page = $api->getPage("/accounts/{$account['id']}/followers", $params);
    // Use $page->items
    $params = $page->next;
} while ($params !== null);
```

### Rate limits

Instances limit the number of requests, by default to 300 every 5 minutes. A page tells where you stand:

```php
$page->rateLimit?->remaining; // Requests left in the current period.
$page->rateLimit?->resetAt;   // DateTimeImmutable, end of the period.
```

When the limit is reached, the `ApiException` has the status 429 and the same `$e->rateLimit`, to know when to retry.
It is `null` if the instance does not send this information.

### Errors

All exceptions implement `Colorfield\Mastodon\Exception\MastodonException`.

| Exception | When |
|---|---|
| `ApiException` | Mastodon answered with an error, see `$e->statusCode` and `$e->payload` |
| `TransportException` | No response: DNS, TLS, timeout, ... |
| `UnexpectedResponseException` | The response is a success, but cannot be used |
| `AuthorizationDeniedException` | The user refused to authorize the application, see `$e->error` |
| `InvalidCallbackException` | The OAuth callback has no code or not the expected `state`: start a new authorization |

Invalid arguments, like a malformed instance or scope, throw an `InvalidArgumentException`.

### Custom HTTP client

`MastodonAPI` and `MastodonOAuth` accept a Guzzle client as last argument, to define a proxy, timeouts, middlewares, ...

```php
$api = new MastodonAPI('mastodon.social', $token, new GuzzleHttp\Client(['timeout' => 5]));
```

## Development

Clone the [GitHub repository](https://github.com/colorfield/mastodon-api-php), then run `composer install`.

### Demo

Run `php -S localhost:8000 -t examples`, then open http://localhost:8000 to sign in with your Mastodon account.
It also gives you the values of the `.env` file for the live tests.

### Tests

| Command | What it does |
|---|---|
| `composer test` | Unit tests, and integration tests against a local mock server. No network needed. |
| `composer test-live` | Read-only checks on a real instance. Copy `.env.example` to `.env` to choose it and define a token. |
| `composer check` | Code style, PHPStan, Psalm and tests |

The mock server ([tests/MockServer](tests/MockServer/router.php)) is a small Mastodon instance that enforces the OAuth
rules: PKCE, single use codes, redirect URI, scopes and revocation.
