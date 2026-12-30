<?php

namespace Joselfonseca\LighthouseGraphQLPassport\Social;

use Illuminate\Support\Facades\Http;
use Joselfonseca\LighthouseGraphQLPassport\Contracts\SocialTokenVerifier as SocialTokenVerifierContract;

/**
 * Asks the provider which application a token was issued for. Without this, a
 * token that a user gave to another application would log in as that user here.
 *
 * Only Google, Facebook and GitHub are checked. Applications that use another
 * provider can bind their own implementation of the contract.
 */
class SocialTokenVerifier implements SocialTokenVerifierContract
{
    public function verify(string $provider, string $token): bool
    {
        return match ($provider) {
            'google' => $this->verifyGoogle($token),
            'facebook' => $this->verifyFacebook($token),
            'github' => $this->verifyGithub($token),
            default => true,
        };
    }

    protected function verifyGoogle(string $token): bool
    {
        // The same endpoint accepts access tokens and ID tokens, which are JWTs.
        $type = substr_count($token, '.') === 2 && strlen($token) > 100 ? 'id_token' : 'access_token';
        $response = Http::get('https://oauth2.googleapis.com/tokeninfo', [$type => $token]);

        return $response->successful() && $this->isOurs('google', $response->json('aud'));
    }

    protected function verifyFacebook(string $token): bool
    {
        // Socialite checks the audience of Limited Login tokens itself, and the
        // endpoint below does not accept them.
        $header = json_decode(base64_decode(explode('.', $token)[0]), true);
        if (isset($header['kid'])) {
            return true;
        }

        $response = Http::get('https://graph.facebook.com/debug_token', [
            'input_token' => $token,
            'access_token' => config('services.facebook.client_id').'|'.config('services.facebook.client_secret'),
        ]);

        return $response->successful()
            && $response->json('data.is_valid') === true
            && $this->isOurs('facebook', $response->json('data.app_id'));
    }

    protected function verifyGithub(string $token): bool
    {
        // GitHub answers 404 when the token belongs to another application.
        $clientId = config('services.github.client_id');

        return Http::withBasicAuth((string) $clientId, (string) config('services.github.client_secret'))
            ->acceptJson()
            ->post("https://api.github.com/applications/{$clientId}/token", ['access_token' => $token])
            ->successful();
    }

    protected function isOurs(string $provider, mixed $clientId): bool
    {
        $accepted = array_filter([
            config("services.{$provider}.client_id"),
            ...config("lighthouse-graphql-passport.social_client_ids.{$provider}", []),
        ]);

        return in_array((string) $clientId, array_map('strval', $accepted), true);
    }
}
