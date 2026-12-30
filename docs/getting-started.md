---
title: Getting started
description: What Lighthouse GraphQL Passport Auth does, and when to use it
---

# Getting started {#getting-started}

This package adds authentication mutations to a [Lighthouse](https://lighthouse-php.com) GraphQL server, backed by [Laravel Passport](https://laravel.com/docs/passport).

To add it to an application, go to [Installation](/docs/installation/). To build a working example from an empty Laravel application, follow the [tutorial](/tutorials/getting-started/).

## Supported versions {#supported-versions}

| Package | PHP | Laravel | Passport | Lighthouse |
| --- | --- | --- | --- | --- |
| 12.x | 8.2 or later | 12, 13 | 13.7.1 or later | 6.78.2 or later |
| 11.x | 8.2 or later | 11.35 or later, 12, 13 | 13 | 6 |

This site describes version 12. The [upgrade guide](/docs/upgrade/) lists what changed from versions 10 and 11.

## Motivation {#getting-started-motivation}

Most projects with an iOS or Android client need the same authentication code. When an application does not use a third-party service for this, the GraphQL API can provide it. This package saves you from writing that code again in every project.

## Common use cases {#getting-started-common-use-cases}

- **iOS and Android apps** that authenticate against a Laravel GraphQL server.
- **React, Vue or Angular apps** that are served separately from Laravel. If Laravel serves the front end itself, its own authentication with encrypted cookies is usually a better choice.

## When not to use it {#getting-started-where-you-should-avoid-this-package}

Do not use this package if a third-party service such as AWS Cognito, Firebase Authentication or Auth0 already authenticates your users.

## Why the OAuth client lives on the server {#why-the-oauth-client-is-used-in-the-backend-and-not-from-the-client-application}

An OAuth client inside a mobile app can only be changed by releasing a new version of the app. If the client is removed, the app stops working until users update. With this package the server is the OAuth client, so its id and secret stay in the server's configuration and can change without a release.

## Contributing {#contributing}

See [CONTRIBUTING](https://github.com/joselfonseca/lighthouse-graphql-passport-auth/blob/master/CONTRIBUTING.md) for how to contribute, and the [releases page](https://github.com/joselfonseca/lighthouse-graphql-passport-auth/releases) for the change log.

## Security {#security}

If you discover a security issue, please email jose at ditecnologia dot com instead of using the issue tracker.

## Credits {#credits}

- [Jose Luis Fonseca](https://github.com/joselfonseca)
- [All contributors](https://github.com/joselfonseca/lighthouse-graphql-passport-auth/graphs/contributors)

The package is released under the [MIT License](https://github.com/joselfonseca/lighthouse-graphql-passport-auth/blob/master/license.md).
