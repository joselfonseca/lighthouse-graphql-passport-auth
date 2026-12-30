<?php

namespace Joselfonseca\LighthouseGraphQLPassport\GraphQL\Mutations;

use GraphQL\Type\Definition\ResolveInfo;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Joselfonseca\LighthouseGraphQLPassport\Exceptions\ValidationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Class VerifyEmail.
 */
class VerifyEmail extends BaseAuthResolver
{
    /**
     * @param  $rootValue
     * @param  array  $args
     * @param  \Nuwave\Lighthouse\Support\Contracts\GraphQLContext|null  $context
     * @param  \GraphQL\Type\Definition\ResolveInfo|null  $resolveInfo
     * @return array
     *
     * @throws \Exception
     */
    public function resolve($rootValue, array $args, ?GraphQLContext $context = null, ?ResolveInfo $resolveInfo = null)
    {
        $email = $this->getEmailFromToken($args['token']);
        $model = $this->makeAuthModelInstance();

        try {
            $user = $model->where('email', $email)->firstOrFail();
            $user->markEmailAsVerified();
            event(new Verified($user));
            Auth::setUser($user);
            $tokens = $user->getTokens();
            $tokens['user'] = $user;

            return $tokens;
        } catch (ModelNotFoundException $e) {
            throw $this->invalidToken();
        }
    }

    /**
     * @param  string  $token
     * @return string
     *
     * @throws ValidationException
     */
    protected function getEmailFromToken(string $token): string
    {
        $decodedToken = json_decode(base64_decode($token), true);

        try {
            $email = decrypt($decodedToken['hash'] ?? '');
            $expiration = decrypt($decodedToken['expiration'] ?? '');
        } catch (DecryptException $e) {
            throw $this->invalidToken();
        }

        if (
            ! is_array($expiration)
            || $expiration['email'] !== $email
            || Carbon::parse($expiration['expires_at']) < now()
        ) {
            throw $this->invalidToken();
        }

        return $email;
    }

    protected function invalidToken(): ValidationException
    {
        return new ValidationException([
            'token' => __('The token is invalid'),
        ], 'Validation Error');
    }
}
