<?php

namespace Joselfonseca\LighthouseGraphQLPassport\GraphQL\Mutations;

use Laravel\Passport\Passport;
use LogicException;

trait RevokesTokens
{
    /**
     * Revoke the access and refresh tokens of the user.
     *
     * @param  mixed  $user
     * @param  string|null  $exceptId  Access token to keep.
     * @return void
     */
    protected function revokeTokens($user, ?string $exceptId = null): void
    {
        if (! method_exists($user, 'tokens')) {
            return;
        }

        try {
            // Includes revoked access tokens, whose refresh token can still work.
            $ids = $user->tokens()
                ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
                ->pluck('id');
        } catch (LogicException $e) {
            // No passport guard uses this model, so it cannot have tokens.
            return;
        }

        foreach ($ids->chunk(500) as $chunk) {
            Passport::refreshToken()->newQuery()->whereIn('access_token_id', $chunk)->update(['revoked' => true]);
            Passport::token()->newQuery()->whereKey($chunk)->update(['revoked' => true]);
        }
    }
}
