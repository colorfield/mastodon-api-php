# Mastodon API PHP

A PHP library that lets an application talk to a Mastodon instance on behalf of a user, or without any user.

## Language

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
