---
title: Customization
description: How to change the schema, resolvers and models that the package uses
---

# Customization {#customization}

## Customize the schema {#customize-schema}

Publish the default schema to `graphql/auth.graphql`:

```bash
php artisan vendor:publish --tag=schema
```

Then point `config/lighthouse-graphql-passport.php` to the published file:

```php
'schema' => base_path('graphql/auth.graphql'),
```

If your own schema already has a `User` type, remove the one in `graphql/auth.graphql`. When both exist, one replaces the other and its fields are lost.

A new version of the package does not update a published schema. Compare yours with the [default one](/docs/default-schema/) when you upgrade.

### Example: ask for a phone number {#example}

To ask for a phone number at registration, first add the column to your `users` table and make it fillable in the model. Then add the field to the input:

```graphql
input RegisterInput {
    name: String! @rules(apply: ["required", "string"])
    email: String! @rules(apply: ["required", "email", "unique:users,email"])
    password: String! @rules(apply: ["required", "confirmed", "min:8"])
    password_confirmation: String!
    phone_number: String! @rules(apply: ["required", "string"]) // [!code ++]
}
```

`register` passes every field of the input to the user model, except `password_confirmation`.

## Customize resolvers {#customize-resolvers}

To replace what a mutation does, change its resolver in the published schema:

```graphql
login(input: LoginInput @spread): AuthPayload! @field(resolver: "App\\GraphQL\\Mutations\\Login@resolve")
```

You can extend the resolver of the package and change only what you need:

```php
namespace App\GraphQL\Mutations;

use GraphQL\Type\Definition\ResolveInfo;
use Joselfonseca\LighthouseGraphQLPassport\GraphQL\Mutations\Login as BaseLogin;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

class Login extends BaseLogin
{
    public function resolve($rootValue, array $args, ?GraphQLContext $context = null, ?ResolveInfo $resolveInfo = null)
    {
        $response = parent::resolve($rootValue, $args, $context, $resolveInfo);

        // Your own code

        return $response;
    }
}
```

## Log in with something other than the email {#username}

By default, the `username` of the login mutation is matched against the `email` column. To use another column:

1. Set `username` in `config/lighthouse-graphql-passport.php`.
2. Add a [`findForPassport` method](https://laravel.com/docs/passport#customizing-the-username-field) to your user model. Passport uses it to find the user, and so does the package.

```php
public function findForPassport(string $username): ?User
{
    return $this->where('phone_number', $username)->first();
}
```

`register` logs the new user in with the same column, so it must be one of the fields of `RegisterInput`.

## Use another user model {#user-model}

The package uses the model of the `users` provider in `config/auth.php`. To use another provider, set `auth_provider` in `config/lighthouse-graphql-passport.php`, and create the OAuth client for that provider:

```bash
php artisan passport:client --password --provider=admins
```

When the OAuth client has a provider, that provider is always the one used.

## Ignore migrations {#ignoring-migrations}

The package never runs its migration unless you ask it to. There are two ways to run it:

- Publish it with `--tag=migrations`, which lets you edit it. This is the recommended way.
- Set `migrations` to `true` in `config/lighthouse-graphql-passport.php`, which runs it from the package.

If you publish it, leave `migrations` as `false`. To ignore the migration, also delete the published file.

[Social login](/docs/usage/#socialite-integration) needs this migration, unless you write your own `byOAuthToken()` method.
