<?php

namespace Joselfonseca\LighthouseGraphQLPassport\Tests\Integration\GraphQL\Mutations;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Joselfonseca\LighthouseGraphQLPassport\Tests\TestCase;
use Joselfonseca\LighthouseGraphQLPassport\Tests\User;

/**
 * Class ResetPassword.
 */
class ResetPasswordTest extends TestCase
{
    public function test_it_resets_a_password_for_user(): void
    {
        $this->createClient();
        $user = factory(User::class)->create();

        $token = Password::createToken($user);

        $response = $this->postGraphQL([
            'query' => 'mutation UpdateForgottenPassword(
                    $email: String!
                    $token: String!
                    $password: String!
                    $confirmPassword: String!
                ) {
                updateForgottenPassword(input: {
                    email: $email
                    token: $token
                    password: $password
                    password_confirmation: $confirmPassword
                }) {
                    status
                    message
                }
            }',
            'variables' => [
                'email' => $user->email,
                'token' => $token,
                'password' => 'test1234',
                'confirmPassword' => 'test1234',
            ],
        ]);

        $responseBody = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('updateForgottenPassword', $responseBody['data']);
        $this->assertArrayHasKey('status', $responseBody['data']['updateForgottenPassword']);
        $this->assertArrayHasKey('message', $responseBody['data']['updateForgottenPassword']);
        $this->assertEquals('PASSWORD_UPDATED', $responseBody['data']['updateForgottenPassword']['status']);
        $this->assertEquals(
            version_compare($this->app->version(), '10.0.0', '>=')
                ? 'Your password has been reset.'
                : 'Your password has been reset!',
            $responseBody['data']['updateForgottenPassword']['message'],
        );

        $user = User::find($user->id);
        $this->assertTrue(Hash::check('test1234', $user->password));
    }

    public function test_it_throws_validation_error_on_error(): void
    {
        $this->createClient();
        $user = factory(User::class)->create();

        $token = Password::createToken($user);

        $response = $this->postGraphQL([
            'query' => 'mutation UpdateForgottenPassword(
                    $email: String!
                    $token: String!
                    $password: String!
                    $confirmPassword: String!
                ) {
                updateForgottenPassword(input: {
                    email: $email
                    token: $token
                    password: $password
                    password_confirmation: $confirmPassword
                }) {
                    status
                    message
                }
            }',
            'variables' => [
                'email' => $user->email,
                'token' => 'wrongToken',
                'password' => 'test1234',
                'confirmPassword' => 'test1234',
            ],
        ]);

        $responseBody = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('errors', $responseBody);
        $this->assertEquals('An error has occurred while resetting the password', $responseBody['errors'][0]['message']);
    }

    public function test_it_revokes_the_tokens_of_the_user(): void
    {
        $this->createClient();
        $user = factory(User::class)->create();
        $tokens = $this->login($user->email, '123456789qq');
        $other = factory(User::class)->create(['email' => 'other@example.com']);
        $this->login($other->email, '123456789qq');

        $this->postGraphQL([
            'query' => 'mutation {
                updateForgottenPassword(input: {
                    email: "'.$user->email.'"
                    token: "'.Password::createToken($user).'"
                    password: "test1234"
                    password_confirmation: "test1234"
                }) {
                    status
                }
            }',
        ])->assertJsonPath('data.updateForgottenPassword.status', 'PASSWORD_UPDATED');

        $this->assertSame(0, $user->tokens()->where('revoked', false)->count());
        $this->assertSame(1, $other->tokens()->where('revoked', false)->count());
        $this->refreshToken($tokens['refresh_token'])
            ->assertJsonPath('errors.0.message', 'Authentication exception');
    }
}
