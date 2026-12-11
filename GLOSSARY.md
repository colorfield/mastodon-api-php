# Mastodon API PHP

A PHP library that lets an application talk to a Mastodon instance on behalf of a user, or without any user.

## Language

### Actors

**Instance**:
A Mastodon server, identified by its domain. Each user belongs to one instance.
_Avoid_: Server, host, domain, node

**Application**:
The software that talks to Mastodon, as it presents itself to users: a name, a website, the scopes it asks for and
where it expects callbacks. It is the same on every instance.
_Avoid_: Client, app, configuration

**Registration**:
The act of making an application known to one instance. It produces client credentials that are only valid on
that instance.
_Avoid_: Setup, installation

**Client credentials**:
The identifier and the secret that an instance gave to an application when it was registered there.
_Avoid_: App keys, API keys

### Authorization

**Authorization request**:
A pending demand, made by the application to a user, to act on their behalf. It starts when the user is sent to
their instance and ends when the authorization is completed.
_Avoid_: Login, auth request, session

**Callback**:
What the instance sends back to the application when the user leaves the authorization page.
_Avoid_: Redirect, return URL, response

**Out of band**:
An authorization without callback: the instance displays the authorization code and the user copies it into the
application.
_Avoid_: OOB, manual flow, CLI flow

**Authorization denied**:
The outcome of an authorization request that the user refused.
_Avoid_: Rejected, cancelled

**Invalid callback**:
A callback that does not belong to the authorization request, or that carries no authorization code.
_Avoid_: Bad state, CSRF error

**Authorization code**:
The single use value that proves the user approved an authorization request. It is exchanged for an access token.
_Avoid_: Grant

**Access token**:
The secret that lets the application act on an instance, either for a user or for the application itself.
_Avoid_: Bearer, key

### Reading

**Endpoint**:
One method of the Mastodon API, named as in its documentation without the `/api` prefix.
_Avoid_: Route, path, URL

**Page**:
One part of the results of an endpoint that returns a list.
_Avoid_: Batch, chunk, result set

**Cursor**:
What designates the page that follows or precedes a page. It is not an identifier of the items.
_Avoid_: Offset, page number, link

**Rate limit**:
The number of requests that an instance accepts from an application in a period of time.
_Avoid_: Quota, throttle

**Stream**:
A connection that stays open, over which an instance sends events.
_Avoid_: Feed, subscription, socket

**Event**:
Something that happened on an instance, with a name and usually a payload.
_Avoid_: Message, notification

### Writing

**File**:
Content that an application sends to an instance as the parameter of an endpoint.
_Avoid_: Upload, attachment

**Media**:
What an instance makes of a file, to attach it to a status. It has no URL until it is processed.
_Avoid_: File, attachment
