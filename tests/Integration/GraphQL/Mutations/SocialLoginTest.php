<?php

namespace Joselfonseca\LighthouseGraphQLPassport\Tests\Integration\GraphQL\Mutations;

use Illuminate\Support\Facades\Http;
use Joselfonseca\LighthouseGraphQLPassport\Models\SocialProvider;
use Joselfonseca\LighthouseGraphQLPassport\Tests\TestCase;
use Joselfonseca\LighthouseGraphQLPassport\Tests\User;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\DataProvider;

class SocialLoginTest extends TestCase
{
    use MakesGraphQLRequests;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services', [
            'github' => ['client_id' => 'our-app', 'client_secret' => 'secret'],
            'google' => ['client_id' => 'our-app', 'client_secret' => 'secret'],
            'facebook' => ['client_id' => 'our-app', 'client_secret' => 'secret'],
        ]);
        Http::preventStrayRequests();
        Http::fake(['api.github.com/applications/our-app/token' => Http::response(['id' => 1])]);
    }

    public function mockSocialite(SocialProvider $provider)
    {
        $abstractUser = Mockery::mock('Laravel\Socialite\Two\User');
        $abstractUser
            ->shouldReceive('getId')
            ->andReturn($provider->provider_id)
            ->shouldReceive('getName')
            ->andReturn($provider->user->name)
            ->shouldReceive('getEmail')
            ->andReturn($provider->user->email);
        Socialite::shouldReceive('driver->userFromToken')->andReturn($abstractUser);
    }

    public function mockSocialiteWithoutUser()
    {
        $abstractUser = Mockery::mock('Laravel\Socialite\Two\User');
        $abstractUser
            ->shouldReceive('getId')
            ->andReturn('fakeId')
            ->shouldReceive('getName')
            ->andReturn('Jose Fonseca')
            ->shouldReceive('getEmail')
            ->andReturn('jose@example.com');
        Socialite::shouldReceive('driver->userFromToken')->andReturn($abstractUser);
    }

    public function mockSocialiteWithUser(User $user)
    {
        $abstractUser = Mockery::mock('Laravel\Socialite\Two\User');
        $abstractUser
            ->shouldReceive('getId')
            ->andReturn('fakeId')
            ->shouldReceive('getName')
            ->andReturn('Jose Fonseca')
            ->shouldReceive('getEmail')
            ->andReturn($user->email);
        Socialite::shouldReceive('driver->userFromToken')->andReturn($abstractUser);
    }

    public function test_it_generates_tokens_with_social_grant_for_existing_user()
    {
        $this->createClient();
        $provider = factory(SocialProvider::class)->create();
        $this->mockSocialite($provider);
        $response = $this->graphQL(/* @lang GraphQL */ '
            mutation socialLogin($input: SocialLoginInput!) {
                socialLogin(input: $input) {
                    access_token
                    refresh_token
                    user {
                        id
                        name
                        email
                    }
                }
            }
        ',
            [
                'input' => [
                    'provider' => 'github',
                    'token' => 'some-valid-token-from-github',
                ],
            ]
        );
        $decodedResponse = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('access_token', $decodedResponse['data']['socialLogin']);
        $this->assertArrayHasKey('refresh_token', $decodedResponse['data']['socialLogin']);
    }

    public function test_it_generates_tokens_with_social_grant_for_non_existing_user()
    {
        $this->createClient();
        $this->mockSocialiteWithoutUser();
        $response = $this->graphQL(/* @lang GraphQL */ '
            mutation socialLogin($input: SocialLoginInput!) {
                socialLogin(input: $input) {
                    access_token
                    refresh_token
                    user {
                        id
                        name
                        email
                    }
                }
            }
        ',
            [
                'input' => [
                    'provider' => 'github',
                    'token' => 'some-valid-token-from-github',
                ],
            ]
        );
        $decodedResponse = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('access_token', $decodedResponse['data']['socialLogin']);
        $this->assertArrayHasKey('refresh_token', $decodedResponse['data']['socialLogin']);
        $this->assertDatabaseHas('users', [
            'email' => 'jose@example.com',
            'name' => 'Jose Fonseca',
        ]);
        $createdUser = User::first();
        $this->assertDatabaseHas('social_providers', [
            'user_id' => $createdUser->id,
            'provider' => 'github',
            'provider_id' => 'fakeId',
        ]);
    }

    public function test_it_generates_tokens_with_social_grant_for_existing_user_without_social_provider()
    {
        $this->createClient();
        $user = factory(User::class)->create(['email_verified_at' => now()]);
        $this->mockSocialiteWithUser($user);
        $this->assertDatabaseMissing('social_providers', [
            'user_id' => $user->id,
        ]);
        $response = $this->graphQL(/* @lang GraphQL */ '
            mutation socialLogin($input: SocialLoginInput!) {
                socialLogin(input: $input) {
                    access_token
                    refresh_token
                    user {
                        id
                        name
                        email
                    }
                }
            }
        ',
            [
                'input' => [
                    'provider' => 'github',
                    'token' => 'some-valid-token-from-github',
                ],
            ]
        );
        $decodedResponse = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('access_token', $decodedResponse['data']['socialLogin']);
        $this->assertArrayHasKey('refresh_token', $decodedResponse['data']['socialLogin']);
        $this->assertDatabaseHas('social_providers', [
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_id' => 'fakeId',
        ]);
    }

    private function socialLogin(string $provider)
    {
        return $this->graphQL(/* @lang GraphQL */ '
            mutation socialLogin($input: SocialLoginInput!) {
                socialLogin(input: $input) {
                    access_token
                }
            }
        ', ['input' => ['provider' => $provider, 'token' => 'some-token']]);
    }

    public function test_it_does_not_link_a_local_account_whose_email_is_not_verified()
    {
        $this->createClient();
        $user = factory(User::class)->create();
        $this->mockSocialiteUser(['id' => '1', 'name' => 'Jose', 'email' => $user->email]);

        $this->socialLogin('github')->assertJsonPath('errors.0.message', 'account_not_linked');

        $this->assertDatabaseCount('social_providers', 0);
        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }

    public function test_it_does_not_link_an_account_when_the_provider_did_not_verify_the_email()
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['aud' => 'our-app'])]);
        $this->createClient();
        $user = factory(User::class)->create(['email_verified_at' => now()]);
        $this->mockSocialiteUser(['id' => '1', 'name' => 'Jose', 'email' => $user->email], ['email_verified' => false]);

        $this->socialLogin('google')->assertJsonPath('errors.0.message', 'account_not_linked');

        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }

    public function test_it_links_an_account_when_the_provider_verified_the_email()
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['aud' => 'our-app'])]);
        $this->createClient();
        $user = factory(User::class)->create(['email_verified_at' => now()]);
        $this->mockSocialiteUser(['id' => '1', 'name' => 'Jose', 'email' => $user->email], ['email_verified' => true]);

        $this->assertNotNull($this->socialLogin('google')->json('data.socialLogin.access_token'));
        $this->assertDatabaseHas('social_providers', ['user_id' => $user->id, 'provider' => 'google']);
    }

    public function test_a_new_user_is_verified_only_when_the_provider_verified_the_email()
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['aud' => 'our-app'])]);
        $this->createClient();

        $this->mockSocialiteUser(['id' => '1', 'name' => 'A', 'email' => 'a@example.com'], ['email_verified' => true]);
        $this->socialLogin('google');
        $this->mockSocialiteUser(['id' => '2', 'name' => 'B', 'email' => 'b@example.com'], ['email_verified' => false]);
        $this->socialLogin('google');

        $this->assertNotNull(User::where('email', 'a@example.com')->first()->email_verified_at);
        $this->assertNull(User::where('email', 'b@example.com')->first()->email_verified_at);
    }

    #[DataProvider('tokensOfAnotherApplication')]
    public function test_it_rejects_a_token_issued_for_another_application(string $provider, string $url, array $body, int $status)
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([$url => Http::response($body, $status)]);
        $this->createClient();
        $this->mockSocialiteUser(['id' => '1', 'name' => 'Jose', 'email' => 'jose@example.com'], ['email_verified' => true]);

        $this->socialLogin($provider)->assertJsonPath('errors.0.message', 'invalid_social_token');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }

    public static function tokensOfAnotherApplication(): array
    {
        return [
            'google' => ['google', 'oauth2.googleapis.com/tokeninfo*', ['aud' => 'other-app'], 200],
            'google, invalid token' => ['google', 'oauth2.googleapis.com/tokeninfo*', ['error' => 'invalid_token'], 400],
            'facebook' => ['facebook', 'graph.facebook.com/debug_token*', ['data' => ['app_id' => 'other-app', 'is_valid' => true]], 200],
            'facebook, invalid token' => ['facebook', 'graph.facebook.com/debug_token*', ['data' => ['app_id' => 'our-app', 'is_valid' => false]], 200],
            'github' => ['github', 'api.github.com/applications/our-app/token', ['message' => 'Not Found'], 404],
        ];
    }

    public function test_it_accepts_a_google_token_of_another_configured_client()
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['aud' => 'our-ios-app'])]);
        config()->set('lighthouse-graphql-passport.social_client_ids', ['google' => ['our-ios-app']]);
        $this->createClient();
        $this->mockSocialiteUser(['id' => '1', 'name' => 'Jose', 'email' => 'jose@example.com'], ['email_verified' => true]);

        $this->assertNotNull($this->socialLogin('google')->json('data.socialLogin.access_token'));
    }

    public function test_it_accepts_a_facebook_token_of_the_configured_application()
    {
        Http::fake(['graph.facebook.com/debug_token*' => Http::response(['data' => ['app_id' => 'our-app', 'is_valid' => true]])]);
        $this->createClient();
        $this->mockSocialiteUser(['id' => '1', 'name' => 'Jose', 'email' => 'jose@example.com']);

        $this->assertNotNull($this->socialLogin('facebook')->json('data.socialLogin.access_token'));
    }

    private function mockSocialiteUser(array $attributes, array $raw = []): void
    {
        $user = (new \Laravel\Socialite\Two\User())->setRaw($raw)->map($attributes);
        Socialite::swap(Mockery::mock(\Laravel\Socialite\Contracts\Factory::class));
        Socialite::shouldReceive('driver->userFromToken')->andReturn($user);
    }
}
