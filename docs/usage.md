---
title: Usage
description: The mutations, errors and events of Lighthouse GraphQL Passport Auth
---

# Usage {#usage}

The package adds nine mutations to your GraphQL API. The [default schema](/docs/default-schema/) has their full definition.

| Mutation | What it does |
| --- | --- |
| [`login`](#login) | Logs a user in and returns an access token and a refresh token. |
| [`refreshToken`](#refresh-token) | Exchanges a refresh token for new tokens. |
| [`logout`](#logout) | Revokes the current tokens. |
| [`register`](#register) | Creates a user. |
| [`verifyEmail`](#email-verification) | Verifies an email address with the token sent to it. |
| [`forgotPassword`](#forgot-password) | Sends the password reset email. |
| [`updateForgottenPassword`](#update-forgotten-password) | Sets a new password with the token from that email. |
| [`updatePassword`](#update-password) | Changes the password of the current user. |
| [`socialLogin`](#socialite-integration) | Logs a user in with the token of a social provider. |

`logout` and `updatePassword` need a logged-in user. Send the access token in the header of the request, as in any other request that needs one:

```
Authorization: Bearer ACCESS_TOKEN
```

## Log in and out {#log-in-and-out}

### Log in {#login}

```graphql
mutation {
    login(input: { username: "user@example.com", password: "secret-password" }) {
        access_token
        refresh_token
        expires_in
        token_type
        user {
            id
            name
        }
    }
}
```

`expires_in` is in seconds. Passport's default is one year. [Set a shorter lifetime](https://laravel.com/docs/passport#token-lifetimes) in your `AppServiceProvider` if you need one.

### Refresh a token {#refresh-token}

```graphql
mutation {
    refreshToken(input: { refresh_token: "REFRESH_TOKEN" }) {
        access_token
        refresh_token
        expires_in
        token_type
    }
}
```

The previous access token and refresh token stop working, so store the new ones.

### Log out {#logout}

```graphql
mutation {
    logout {
        status
        message
    }
}
```

This revokes the access token of the request and its refresh token. The status is `TOKEN_REVOKED`. Other sessions of the user stay open.

## Register {#register}

```graphql
mutation {
    register(
        input: {
            name: "Jane Doe"
            email: "user@example.com"
            password: "secret-password"
            password_confirmation: "secret-password"
        }
    ) {
        status
        tokens {
            access_token
            refresh_token
        }
    }
}
```

The status is one of these:

- `SUCCESS`: the user is logged in, and `tokens` has the new tokens.
- `MUST_VERIFY_EMAIL`: the user model implements `MustVerifyEmail`, so the user has to [verify the email](#email-verification) first. The fields of `tokens` are `null`.

## Email verification {#email-verification}

Follow [Laravel's documentation](https://laravel.com/docs/verification) to prepare the model, and add the `HasLoggedInTokens` and `MustVerifyEmailGraphQL` traits:

```php
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Joselfonseca\LighthouseGraphQLPassport\HasLoggedInTokens;
use Joselfonseca\LighthouseGraphQLPassport\MustVerifyEmailGraphQL;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    use HasApiTokens;
    use HasLoggedInTokens;
    use MustVerifyEmailGraphQL;
    use Notifiable;
}
```

The email links to a page of your front end, with the token in the `token` query parameter. By default the address is `/email-verify` on the host in the `FRONT_URL` environment variable:

```ini
FRONT_URL=https://app.example.com
```

To use another path, change `verify_email.base_url` in `config/lighthouse-graphql-passport.php`. That page should then send the token:

```graphql
mutation {
    verifyEmail(input: { token: "TOKEN_FROM_THE_EMAIL" }) {
        access_token
        refresh_token
        user {
            id
            email
        }
    }
}
```

The email is marked as verified and the user is logged in. The token lasts 10 minutes. It is not the one that Laravel generates by default, so it does not work with Laravel's own verification routes.

### Avoid sending the email twice {#avoid-sending-the-email-twice}

`register` sends the email, and Laravel sends it again when it hears the `Registered` event. To send it once, turn off Laravel's listener in the `boot` method of your `AppServiceProvider`:

```php
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;

$this->app->bind(SendEmailVerificationNotification::class, fn () => new class
{
    public function handle(): void
    {
        // The register mutation already sends this email.
    }
});
```

This also applies to any other registration form in the same application. If you have one, call `$user->sendEmailVerificationNotification()` there.

## Passwords {#passwords}

### Request a password reset {#forgot-password}

Laravel's reset email links to a route called `password.reset`. An API usually has no such route, and then the mutation fails with `Route [password.reset] not defined`. Set the address of the page in your front end, in the `boot` method of your `AppServiceProvider`:

```php
use Illuminate\Auth\Notifications\ResetPassword;

ResetPassword::createUrlUsing(function ($user, string $token) {
    return 'https://app.example.com/reset-password?'.http_build_query([
        'token' => $token,
        'email' => $user->getEmailForPasswordReset(),
    ]);
});
```

Then send the email:

```graphql
mutation {
    forgotPassword(input: { email: "user@example.com" }) {
        status
        message
    }
}
```

The status is always `EMAIL_SENT`, also when no user has that email, so that the answer does not reveal who has an account. For the same reason, queue the notification: sending it during the request makes the answer slower for emails that exist.

### Set the new password {#update-forgotten-password}

```graphql
mutation {
    updateForgottenPassword(
        input: {
            email: "user@example.com"
            token: "TOKEN_FROM_THE_EMAIL"
            password: "new-password"
            password_confirmation: "new-password"
        }
    ) {
        status
        message
    }
}
```

The status is `PASSWORD_UPDATED`. Every access token and refresh token of the user is revoked, so the user has to log in again.

### Change the password {#update-password}

```graphql
mutation {
    updatePassword(
        input: {
            old_password: "secret-password"
            password: "new-password"
            password_confirmation: "new-password"
        }
    ) {
        status
        message
    }
}
```

The status is `PASSWORD_UPDATED`. Every other token of the user is revoked, including personal access tokens. The token of this request keeps working.

## Social login {#socialite-integration}

Social login uses [Laravel Socialite](https://laravel.com/docs/socialite), which is installed with the package. Your app gets an access token from the provider, for example with its mobile SDK, and exchanges it for tokens of your API.

### Set it up {#social-setup}

1. Run the [migration of the package](/docs/installation/#install-the-package). The `users` table also needs Laravel's `email_verified_at` column.
2. Add the `HasSocialLogin` trait to your user model:

    ```php
    use Joselfonseca\LighthouseGraphQLPassport\HasSocialLogin;
    use Laravel\Passport\Contracts\OAuthenticatable;
    use Laravel\Passport\HasApiTokens;

    class User extends Authenticatable implements OAuthenticatable
    {
        use HasApiTokens;
        use HasSocialLogin;
        use Notifiable;
    }
    ```

3. Add the provider to `config/services.php`:

    ```php
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],
    ```

### Log in with a social account {#social-login}

```graphql
mutation {
    socialLogin(input: { provider: "google", token: "TOKEN_FROM_THE_PROVIDER" }) {
        access_token
        refresh_token
        user {
            id
            name
        }
    }
}
```

The first time, this creates a user, or links the social account to the user that has the same email.

### Which tokens are accepted {#social-tokens}

Google, Facebook and GitHub tokens must have been issued for the `client_id` in `config/services.php`. Otherwise the error is `invalid_social_token`. GitHub and Facebook also need `client_secret` for this check.

If your mobile apps use their own client ids for Google or Facebook, list them in `config/lighthouse-graphql-passport.php`:

```php
'social_client_ids' => [
    'google' => ['IOS_CLIENT_ID', 'ANDROID_CLIENT_ID'],
],
```

::: warning Other providers
The package does not check who the tokens of other providers were issued for. If you use one, bind your own implementation of the `Joselfonseca\LighthouseGraphQLPassport\Contracts\SocialTokenVerifier` contract. It replaces the one of the package, so it also has to cover Google, Facebook and GitHub if you use them.
:::

### When accounts are linked {#social-linking}

If a user with the same email already exists, the social account is linked only when both are true:

- The provider verified the email. This is always the case for GitHub, and for providers that return `email_verified`, such as Google. Facebook does not report it.
- The user has `email_verified_at` set.

Otherwise the error is `account_not_linked`. Accounts that are already linked keep working.

If a provider reports a verified email in another way, override this method in your user model:

```php
protected static function socialEmailIsVerified(string $provider, $userData): bool
{
    return $provider === 'my-provider' && $userData->user['verified'] === true;
}
```

To change how the user is found or created, override `byOAuthToken()`. It must return the user and call `Auth::setUser()` with it. Your version also has to do the checks above.

## Errors {#errors}

Validation errors follow [Lighthouse's format](https://lighthouse-php.com/master/security/validation.html). For other errors, the details are in `extensions`:

```json
{
    "errors": [
        {
            "message": "Authentication exception",
            "path": ["login"],
            "extensions": {
                "reason": "Incorrect username or password"
            }
        }
    ]
}
```

| Message | Details | When |
| --- | --- | --- |
| `Authentication exception` | `reason` | Wrong username or password, or a refresh token that is not valid. |
| `Not Authenticated` | `reason` | `logout` without a valid access token. |
| `Unauthenticated.` | `guards` | `updatePassword` without a valid access token. |
| `Validation Exception` | `errors.password` | `updatePassword` with the wrong current password. |
| `Validation Error` | `errors.token` | `verifyEmail` with a token that is not valid or has expired. |
| `An error has occurred while resetting the password` | `errors.token` | `updateForgottenPassword` with a token that is not valid. |
| `invalid_social_token`, `account_not_linked` | `reason` | See [social login](#socialite-integration). |
| `invalid_client`, `invalid_request`, `unauthorized_client` | `reason` | The [OAuth client](/docs/installation/#create-the-oauth-client) is missing or its configuration is wrong. |

## The current user {#global-middleware}

To protect your own fields, use Lighthouse's [`@guard` directive](https://lighthouse-php.com/master/api-reference/directives.html#guard):

```graphql
type Query {
    me: User @guard @auth
}
```

For this to read Passport's tokens, `config/lighthouse.php` must have `'guards' => ['api']`, as described in [Installation](/docs/installation/#publish-the-lighthouse-configuration). The user is then also available in your resolvers as `$context->user()`.

Older versions of Lighthouse needed the `AuthenticateWithApiGuard` middleware of this package for this. The versions supported now do it with their own `AttemptAuthentication` middleware, which is on by default. If you registered `AuthenticateWithApiGuard` in `config/lighthouse.php`, it keeps working.

## Events {#events}

| Event | When | Property |
| --- | --- | --- |
| `UserLoggedIn` | `login` succeeded. Not sent for `register`, `verifyEmail` or `socialLogin`. | `$user` |
| `UserLoggedOut` | `logout` revoked the tokens. | `$user` |
| `UserRefreshedToken` | `refreshToken` issued new tokens. | `$user` |
| `ForgotPasswordRequested` | `forgotPassword` sent an email. Not sent when no user has that email. | `$email` |
| `PasswordUpdated` | `updatePassword` changed the password. | `$user` |

These are in the `Joselfonseca\LighthouseGraphQLPassport\Events` namespace. The package also sends three of Laravel's own events, from `Illuminate\Auth\Events`:

| Event | When |
| --- | --- |
| `Registered` | `register` created a user. Not sent when `socialLogin` creates one. |
| `Verified` | `verifyEmail` verified the email. |
| `PasswordReset` | `updateForgottenPassword` changed the password. |
