---
title: Getting started with GraphQL authentication
description: Build a Laravel GraphQL API with login, registration and a protected query
---

# Getting started with GraphQL authentication

Writing a GraphQL API with Lighthouse and Laravel is really fun, but every API needs authentication. Laravel Passport already covers that, with its own HTTP endpoints. This package puts it in your GraphQL API instead, so that login, registration and the rest are mutations like any other.

In this tutorial you start from an empty Laravel application and finish with a query that only logged-in users can run. It was tested with Laravel 13, Passport 13 and Lighthouse 6.

## Install the packages {#installation-and-configuration}

Create an application and add the packages. The last one is GraphiQL, a page in the browser where you can try queries.

```bash
composer create-project laravel/laravel graphql-auth
cd graphql-auth
composer require nuwave/lighthouse laravel/passport joselfonseca/lighthouse-graphql-passport-auth mll-lab/laravel-graphiql
```

## Configure Passport {#configure-passport}

Publish Passport's migrations and create its encryption keys:

```bash
php artisan vendor:publish --tag=passport-migrations
php artisan passport:keys
```

In `app/Models/User.php`, add the `HasApiTokens` trait and the `OAuthenticatable` interface:

```php
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable; // [!code ++]
use Laravel\Passport\HasApiTokens; // [!code ++]

class User extends Authenticatable // [!code --]
class User extends Authenticatable implements OAuthenticatable // [!code ++]
{
    use HasFactory, Notifiable; // [!code --]
    use HasApiTokens, HasFactory, Notifiable; // [!code ++]
```

In `config/auth.php`, add a guard that uses Passport:

```php
'guards' => [
    'web' => [
        'driver' => 'session',
        'provider' => 'users',
    ],
    'api' => [ // [!code ++]
        'driver' => 'passport', // [!code ++]
        'provider' => 'users', // [!code ++]
    ], // [!code ++]
],
```

## Configure Lighthouse {#configure-lighthouse}

Publish Lighthouse's configuration and its example schema:

```bash
php artisan vendor:publish --tag=lighthouse-config
php artisan vendor:publish --tag=lighthouse-schema
```

In `config/lighthouse.php`, tell Lighthouse to use the new guard:

```php
'guards' => null, // [!code --]
'guards' => ['api'], // [!code ++]
```

## Configure this package {#configure-this-package}

Publish the configuration, the schema and the migration for social login:

```bash
php artisan vendor:publish --provider="Joselfonseca\LighthouseGraphQLPassport\Providers\LighthouseGraphQLPassportServiceProvider"
```

In `config/lighthouse-graphql-passport.php`, use the schema you just published:

```php
'schema' => null, // [!code --]
'schema' => base_path('graphql/auth.graphql'), // [!code ++]
```

Both `graphql/schema.graphql` and `graphql/auth.graphql` have a `User` type now. Keep the one in `schema.graphql`, which has more fields, and remove this one from `auth.graphql`:

```graphql
type User { // [!code --]
    id: ID! // [!code --]
    name: String! // [!code --]
    email: String! // [!code --]
} // [!code --]
```

## Create the database and the OAuth client {#create-the-oauth-client}

Run the migrations, then create the client that the package uses to request tokens:

```bash
php artisan migrate
php artisan passport:client --password --provider=users
```

Copy the id and the secret to your `.env` file. The secret is not shown again.

```ini
PASSPORT_CLIENT_ID=your-client-id
PASSPORT_CLIENT_SECRET=your-client-secret
```

## Try the mutations {#testing-the-auth-mutations}

Start the server and open [http://127.0.0.1:8000/graphiql](http://127.0.0.1:8000/graphiql):

```bash
php artisan serve
```

Create a user:

```graphql
mutation {
    register(
        input: {
            name: "Jane Doe"
            email: "jane@example.com"
            password: "secret-password"
            password_confirmation: "secret-password"
        }
    ) {
        status
    }
}
```

The status should be `SUCCESS`. Now log in:

```graphql
mutation {
    login(input: { username: "jane@example.com", password: "secret-password" }) {
        access_token
        refresh_token
        expires_in
        token_type
        user {
            id
            email
        }
    }
}
```

The response looks like this, with much longer tokens:

```json
{
    "data": {
        "login": {
            "access_token": "eyJ0eXAiOiJKV1Qi...",
            "refresh_token": "def50200a1b2c3...",
            "expires_in": 31536000,
            "token_type": "Bearer",
            "user": {
                "id": "1",
                "email": "jane@example.com"
            }
        }
    }
}
```

## Protect a query {#testing-a-protected-query}

The example schema lets anyone list the users. In `graphql/schema.graphql`, add the `@guard` directive to that query:

```graphql
users(
  "Filters by name. Accepts SQL LIKE wildcards `%` and `_`."
  name: String @where(operator: "like")
): [User!]! @paginate(defaultCount: 10) // [!code --]
): [User!]! @guard @paginate(defaultCount: 10) // [!code ++]
```

Run it without logging in:

```graphql
{
    users {
        data {
            id
            email
        }
    }
}
```

The response now has an error:

```json
{
    "errors": [
        {
            "message": "Unauthenticated.",
            "path": ["users"],
            "extensions": {
                "guards": ["api"]
            }
        }
    ]
}
```

In development you also see debugging details. Lighthouse leaves them out when `APP_DEBUG` is `false`.

Open the **Headers** tab at the bottom of GraphiQL and add the access token from the login:

```json
{
    "Authorization": "Bearer YOUR_ACCESS_TOKEN"
}
```

Run the query again, and you get the list of users.

## Next steps {#next-steps}

- [Usage](/docs/usage/) describes the other mutations: refreshing tokens, resetting passwords, verifying emails and social login.
- [Customization](/docs/customization/) shows how to change the schema and the resolvers.

If you like this package, please star it [on GitHub](https://github.com/joselfonseca/lighthouse-graphql-passport-auth), and open an issue if something does not work. Happy coding!
