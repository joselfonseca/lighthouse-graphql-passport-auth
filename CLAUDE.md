# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Laravel package (not an application) that adds authentication mutations to a [Lighthouse](https://lighthouse-php.com) GraphQL server, backed by Laravel Passport: login, refresh, logout, register, social login, email verification and password reset/update. The supported version ranges are in `composer.json`; versions 11 and 12 support Passport 13 only, see `UPGRADE.md`. `master` is version 12 and the `11.0` branch is version 11.

## Commands

```bash
composer install

# Required once per checkout. Passport 13 rejects world-readable key files and git does
# not keep the mode, so without this every test that issues a token fails.
chmod 600 tests/storage/oauth-private.key tests/storage/oauth-public.key

vendor/bin/phpunit                                                    # everything
vendor/bin/phpunit tests/Integration/GraphQL/Mutations/LoginTest.php  # one file
vendor/bin/phpunit --filter test_it_gets_access_token                 # one test

composer check-style    # php-cs-fixer, dry run
composer fix-style      # rewrites files

make test-php84-stable  # in Docker, also php82, php83, php85; `make test-all` runs all four
```

- No services or `.env` are needed; tests run on Testbench's `testing` SQLite connection.
- `composer.lock` is not committed. CI (`.github/workflows/run-tests.yml`) runs PHP 8.2 to 8.6 against Laravel 12 and 13 (12 supports up to PHP 8.5, 13 needs PHP 8.3+), plus `composer audit`, on every push and weekly, so code must work across all of them.
- `check-style` already reports violations in files on `master`, and `fix-style` rewrites all of them. Keep unrelated style changes out of a pull request. CI does not run it; StyleCI (`.styleci.yml`, `laravel` preset) checks style separately.

## Architecture

### Schema and wiring

`LighthouseGraphQLPassportServiceProvider` connects everything:

- It listens for Lighthouse's `BuildSchemaString` event and returns `graphql/auth.graphql`, or the file named by the `schema` config key. That schema maps each mutation to a class in `src/GraphQL/Mutations` through `@field(resolver: "...@resolve")`. Input validation is done with `@rules` in the schema, not in the resolvers.
- It enables Passport's password grant and adds two custom grants to the `AuthorizationServer`: `logged_in_grant` and `social_grant`.

Applications can publish their own copy of the schema, so renaming a type, field or resolver class breaks them even when the bundled schema is updated too.

### How tokens are issued

Resolvers never create tokens directly. `BaseAuthResolver::buildCredentials()` adds the configured client id and secret plus a grant type, and `makeRequest()` sends an internal `POST oauth/token` request through `app()->handle()`. The grant type decides how the user is resolved:

| Mutation | Grant | User resolved by |
| --- | --- | --- |
| `login`, `register` | `password` | Passport itself |
| `refreshToken` | `refresh_token` | Passport itself |
| `socialLogin` | `social_grant` | `byOAuthToken()` on the user model (`HasSocialLogin`, via Socialite) |
| `verifyEmail` | `logged_in_grant` | `byLoggedInUser()` on the user model (`HasLoggedInTokens`, returns `Auth::user()`) |

`verifyEmail` calls `$user->getTokens()` from `HasLoggedInTokens`, which makes its own internal request instead of using `makeRequest()`. It returns OAuth errors as an array rather than throwing.

`register` returns no tokens when the user model implements `MustVerifyEmail`; it sends the verification email and responds with `MUST_VERIFY_EMAIL`.

Both custom grants override `supportsGrantType()` to accept any client allowed to use the `password` grant, so applications do not have to list them in `oauth_clients.grant_types`.

`byOAuthToken()` first asks `Contracts\SocialTokenVerifier` whether the provider issued the token for this application, which makes an HTTP request for Google, Facebook and GitHub. Tests of social login need `Http::fake()`.

### Error handling

`makeRequest()` recognises bad credentials and bad refresh tokens by comparing the exact English messages from `league/oauth2-server`, and turns them into `Authentication exception` / `Incorrect username or password`. A change of wording upstream silently changes what API consumers receive. Exceptions in `src/Exceptions` implement `ClientAware` and `ProvidesExtensions`, so their details appear under `extensions` in the GraphQL error.

### User model resolution

Resolvers get the user model from the `AuthModelFactory` contract, which applications can rebind. It reads `auth.providers.{auth_provider}.model`, and `buildCredentials()` overrides `auth_provider` at runtime when the OAuth client has its own `provider`. The two custom grants do not use the factory: they read the model of the OAuth client's `provider`, or of `users` when it has none.

`login` finds the user with the model's `findForPassport()` if it exists, otherwise by the `username` config column.

## Tests

- `tests/TestCase.php` is the base class. Call `$this->createClient()` before any mutation that issues tokens. It creates a password client and puts its id and plain-text secret in the config, because Passport 13 stores only the hash.
- `tests/schema.graphql` is the host application's schema, and `tests/ServiceProvider.php` plays the host application (migrations, keys, `AuthenticateWithApiGuard` middleware).
- `User`, `Admin` (has `findForPassport()`) and `UserVerifyEmail` (implements `MustVerifyEmail`) are alternative user models. Tests switch between them by setting `auth.providers.users.model`.
- Factories use the `factory()` helper from `laravel/legacy-factories`, not class-based factories.
- `tests/Integration/Passport13` covers behaviour specific to Passport 13 and `league/oauth2-server` 9.

## Documentation site

`docs/` is the source of https://lighthouse-php-auth.com, built with VitePress. `.github/workflows/docs.yml` publishes it to GitHub Pages on every push to `master` that changes it.

```bash
cd docs
npm ci
npm run dev      # local server
npm run build    # also fails on links to pages that do not exist
```

- `graphql/auth.graphql` and `UPGRADE.md` are included in the site, so do not copy their content into a page.
- `rewrites` in `docs/.vitepress/config.mts` keeps the addresses of the previous site. Add a new page there and to the `sidebar`. Link to pages with absolute paths, such as `/docs/usage/`.
- `docs/` is left out of the Composer package by `.gitattributes`.

## Contributing rules

From `CONTRIBUTING.md`: changes need tests, behaviour changes need documentation (`docs/`, and `UPGRADE.md` for breaking changes), releases follow SemVer, and each pull request covers one feature.
