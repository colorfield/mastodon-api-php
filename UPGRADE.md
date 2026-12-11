# Upgrade from 0.1 to 0.2

0.2 repairs the OAuth integration with current Mastodon versions. This requires breaking changes.

PHP 8.2 is now the minimum version.

## Why

- `authenticateUser()` relied on the `password` grant, that current instances refuse.
- Parameters of `get()` were sent in a body that instances ignore. They are now in the query string, so
  **parameters that had no effect, like `limit`, are now applied**.
- `put()`, `patch()` and `delete()` were not implemented, and only the v1 endpoints were available.

## Existing tokens

Tokens, client ids and client secrets obtained with 0.1 are still valid, there is no need to sign in again:

```php
// Before
$oAuth = new MastodonOAuth('MyMastodonApp', 'mastodon.social');
$oAuth->config->setClientId('...');
$oAuth->config->setClientSecret('...');
$oAuth->config->setBearer('...');
$api = new MastodonAPI($oAuth->config);

// After
use Colorfield\Mastodon\MastodonAPI;
use Colorfield\Mastodon\OAuth\AccessToken;

$api = new MastodonAPI('mastodon.social', new AccessToken('...'));
```

## Changes

| 0.1 | 0.2 |
|---|---|
| `ConfigurationVO` | `Application` describes your application, the instance is passed separately. Both are immutable |
| `$config->setClientName()`, `setRedirectUris()`, `setWebsite()` | `new Application($name, redirectUri: ..., website: ...)`, the name is required |
| `$config->setScopes([...])` | `new Application(..., scopes: [...])`, granular scopes are accepted |
| `$config->setMastodonInstance()`, `getBaseUrl()` | The domain as a string, or `new Instance($domain)` and `$instance->url` |
| `apiVersion` of `ConfigurationVO`, that was ignored | Prefix the endpoint: `$api->get('/v2/search', ...)`. The default is still v1 |
| `OAuthScope::read->name` | `OAuth\Scope::Read` |
| `$config->setClientId()`, `setClientSecret()` | `new OAuth\ClientCredentials($id, $secret)` |
| `$config->setBearer()` | `new OAuth\AccessToken($bearer)` |
| `new MastodonOAuth($name, $instance)` | `new MastodonOAuth($instance, new Application($name))` |
| `$oAuth->registerApplication()` | Returns the `ClientCredentials`, and is never called implicitly |
| `$oAuth->getAuthorizationUrl()` | `$oAuth->createAuthorizationRequest($credentials)->url` |
| `$config->setAuthorizationCode()`, `$oAuth->getAccessToken()` | `$oAuth->completeAuthorization($credentials, $request, $_GET)`, that also checks the `state` |
| `$oAuth->authenticateUser($email, $password)` | Removed, use the [authorization code flow](README.md#authenticate-with-oauth) |
| `new MastodonAPI($config, $client)` | `new MastodonAPI($instance, $token, $client)` |
| `$api->getPublicData($endpoint)`, `$api->get($endpoint, [], false)` | `(new MastodonAPI($instance))->get($endpoint)` |
| `new UserVO($account)`, `$user->id` | Removed, use the array: `$account['id']` |
| `HttpOperation` | Removed |
| `GuzzleException`, `Exception` | `Exception\MastodonException`, see [Errors](README.md#errors) |
| Default website `https://colorfield.dev` | No website by default |

`vlucas/phpdotenv` is not installed by this library anymore. Require it in your project if you use it.
