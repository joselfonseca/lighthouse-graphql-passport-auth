<?php

namespace Joselfonseca\LighthouseGraphQLPassport;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Joselfonseca\LighthouseGraphQLPassport\Contracts\SocialTokenVerifier;
use Joselfonseca\LighthouseGraphQLPassport\Models\SocialProvider;
use Laravel\Socialite\Facades\Socialite;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * Trait HasSocialLogin.
 */
trait HasSocialLogin
{
    public function socialProviders()
    {
        return $this->hasMany(SocialProvider::class);
    }

    /**
     * @param  Request  $request
     * @return mixed
     *
     * @throws OAuthServerException
     */
    public static function byOAuthToken(Request $request)
    {
        $provider = Str::lower($request->get('provider'));

        if (! app(SocialTokenVerifier::class)->verify($provider, $request->get('token'))) {
            throw new OAuthServerException('The token was not issued for this application.', 6, 'invalid_social_token', 401);
        }

        $userData = Socialite::driver($provider)->userFromToken($request->get('token'));

        $user = static::whereHas('socialProviders', function ($query) use ($provider, $userData) {
            $query->where('provider', $provider)->where('provider_id', $userData->getId());
        })->first();

        if (! $user) {
            $user = static::findOrCreateForSocialUser($provider, $userData);
            SocialProvider::create([
                'user_id' => $user->id,
                'provider' => $provider,
                'provider_id' => $userData->getId(),
            ]);
        }
        Auth::setUser($user);

        return $user;
    }

    /**
     * @param  string  $provider
     * @param  \Laravel\Socialite\Contracts\User  $userData
     * @return static
     *
     * @throws OAuthServerException
     */
    protected static function findOrCreateForSocialUser(string $provider, $userData)
    {
        $email = $userData->getEmail();
        $verified = $email && static::socialEmailIsVerified($provider, $userData);
        $user = $email ? static::where('email', $email)->first() : null;

        if ($user) {
            // Matching emails prove nothing unless both sides verified them:
            // either account could belong to somebody else.
            if (! $verified || ! $user->email_verified_at) {
                throw new OAuthServerException(
                    'An account with this email already exists and cannot be linked automatically.',
                    6,
                    'account_not_linked',
                    401
                );
            }

            return $user;
        }

        $user = static::create([
            'name' => $userData->getName(),
            'email' => $email,
            'uuid' => Str::uuid(),
            'password' => Hash::make(Str::random(16)),
        ]);

        if ($verified) {
            // Not mass assignable on the default user model.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    /**
     * Whether the provider verified the email. Override it for providers that
     * report this in another way.
     *
     * @param  string  $provider
     * @param  \Laravel\Socialite\Contracts\User  $userData
     * @return bool
     */
    protected static function socialEmailIsVerified(string $provider, $userData): bool
    {
        // Socialite only returns the verified primary email of a GitHub user.
        if ($provider === 'github') {
            return true;
        }

        return filter_var($userData->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
