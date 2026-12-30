<?php

namespace Joselfonseca\LighthouseGraphQLPassport\Tests\Integration\GraphQL\Mutations;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Joselfonseca\LighthouseGraphQLPassport\Events\ForgotPasswordRequested;
use Joselfonseca\LighthouseGraphQLPassport\Tests\TestCase;
use Joselfonseca\LighthouseGraphQLPassport\Tests\User;

class ForgotPasswordTest extends TestCase
{
    public function test_it_sends_recover_password_email()
    {
        Mail::fake();
        Notification::fake();
        Event::fake([ForgotPasswordRequested::class]);
        $this->createClient();
        $user = factory(User::class)->create();
        $response = $this->postGraphQL([
            'query' => 'mutation {
                forgotPassword(input: {
                    email: "jose@example.com"
                }) {
                    status
                    message
                }
            }',
        ]);
        $responseBody = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('forgotPassword', $responseBody['data']);
        $this->assertArrayHasKey('status', $responseBody['data']['forgotPassword']);
        $this->assertArrayHasKey('message', $responseBody['data']['forgotPassword']);
        $this->assertEquals('EMAIL_SENT', $responseBody['data']['forgotPassword']['status']);
        Notification::assertSentTo($user, ResetPassword::class);
        Event::assertDispatched(ForgotPasswordRequested::class, function (ForgotPasswordRequested $event) use ($user) {
            return $user->email === $event->email;
        });
    }

    public function test_it_answers_the_same_for_an_unknown_email()
    {
        Notification::fake();
        Event::fake([ForgotPasswordRequested::class]);
        factory(User::class)->create();

        $known = $this->forgotPassword('jose@example.com')->json();
        Event::assertDispatchedTimes(ForgotPasswordRequested::class, 1);
        $unknown = $this->forgotPassword('nonemail@example.com')->json();

        $this->assertSame('EMAIL_SENT', $known['data']['forgotPassword']['status']);
        $this->assertSame($known, $unknown);
        Notification::assertCount(1);
        Event::assertDispatchedTimes(ForgotPasswordRequested::class, 1);
    }

    public function test_it_answers_the_same_when_the_broker_throttles_a_known_email()
    {
        Notification::fake();
        factory(User::class)->create();

        $first = $this->forgotPassword('jose@example.com')->json();
        $second = $this->forgotPassword('jose@example.com')->json();

        $this->assertSame('EMAIL_SENT', $first['data']['forgotPassword']['status']);
        $this->assertSame($first, $second);
        Notification::assertCount(1);
    }

    private function forgotPassword(string $email)
    {
        return $this->postGraphQL([
            'query' => 'mutation { forgotPassword(input: { email: "'.$email.'" }) { status message } }',
        ]);
    }
}
