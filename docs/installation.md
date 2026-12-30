---
title: Installation
description: How to install and configure Lighthouse GraphQL Passport Auth
---

# Installation {#installation-installation}

## Prerequisites {#installation-pre-requisites}

Your application needs [Laravel Passport](https://laravel.com/docs/passport) and [Lighthouse](https://lighthouse-php.com). If you are starting from an empty application, the [tutorial](/tutorials/getting-started/) covers all three packages.

Before you continue, check that:

- Passport's migrations have run and its keys exist (`php artisan passport:keys`).
- `config/auth.php` has an `api` guard that uses the `passport` driver.
- Your user model uses the `HasApiTokens` trait and implements `OAuthenticatable`:

```php
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
}
```

## Install the package {#install-the-package}

```bash
composer require joselfonseca/lighthouse-graphql-passport-auth
```

Laravel registers the service provider automatically. Then publish the configuration file, the schema and the migration for social login:

```bash
php artisan vendor:publish --provider="Joselfonseca\LighthouseGraphQLPassport\Providers\LighthouseGraphQLPassportServiceProvider"
```

To publish only one of them, add `--tag=config`, `--tag=schema` or `--tag=migrations`.

::: tip Social login
The migration adds an `avatar` column to `users` and creates the `social_providers` table. If you do not need [social login](/docs/usage/#socialite-integration), delete it before you run `php artisan migrate`.
:::

## Publish the Lighthouse configuration {#publish-the-lighthouse-configuration}

If your application has no `config/lighthouse.php`, publish it:

```bash
php artisan vendor:publish --tag=lighthouse-config
```

Up to version 12.0.0, Lighthouse cannot find your models without that file, and reports an error such as `Failed to find class User in namespaces []`.

In the file, set the guard that Lighthouse uses to read the access token:

```php
'guards' => ['api'],
```

## Create the OAuth client {#create-the-oauth-client}

The package requests tokens with a password grant client. Create one:

```bash
php artisan passport:client --password --provider=users
```

Copy the id and the secret to your `.env` file. Passport stores only a hash of the secret, so this is the only time you can see it.

```ini
PASSPORT_CLIENT_ID=
PASSPORT_CLIENT_SECRET=
```

The package enables Passport's password grant for you.

## Key permissions {#key-permissions}

On Linux and macOS, Passport rejects key files that other users can read. If you deploy the keys as files, restrict them:

```bash
chmod 600 storage/oauth-private.key storage/oauth-public.key
```

## Load balancers {#load-balancers}

Token requests carry the address of the caller, which Laravel uses for rate limits. If the application runs behind a load balancer or a proxy, configure [trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies) so that this is the address of the user.

The [Usage](/docs/usage/) page describes the mutations you now have.
