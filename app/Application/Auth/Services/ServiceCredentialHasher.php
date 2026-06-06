<?php

namespace App\Application\Auth\Services;

use Illuminate\Support\Facades\Hash;

class ServiceCredentialHasher
{
    public function hash(string $secret): string
    {
        return Hash::make($this->material($secret));
    }

    public function verify(string $secret, string $hash): bool
    {
        return Hash::check($this->material($secret), $hash);
    }

    public function hint(string $secret): string
    {
        return '...'.substr($secret, -8);
    }

    private function material(string $secret): string
    {
        $pepper = (string) config('app_auth.service_secret_pepper', '');

        if ($pepper === '') {
            return $secret;
        }

        return hash_hmac('sha256', $secret, $pepper);
    }
}
