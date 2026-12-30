<?php

namespace Joselfonseca\LighthouseGraphQLPassport\Contracts;

interface SocialTokenVerifier
{
    /**
     * Determine if a social token was issued for this application.
     */
    public function verify(string $provider, string $token): bool;
}
