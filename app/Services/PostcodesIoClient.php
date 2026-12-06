<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PostcodesIoClient implements PostcodeLookup
{
    public function lookup(string $postcode): array
    {
        $postcode = strtoupper(preg_replace('/\s+/', '', $postcode));

        if (! preg_match('/\A(?:[A-Z]{1,2}[0-9][0-9A-Z]?|GIR)[0-9][A-Z]{2}\z/', $postcode)) {
            throw ValidationException::withMessages(['postcode' => 'Enter a full UK postcode.']);
        }

        try {
            $response = Http::acceptJson()->connectTimeout(2)->timeout(5)
                ->get('https://api.postcodes.io/postcodes/'.$postcode);
        } catch (ConnectionException) {
            abort(503, 'Postcode lookup is temporarily unavailable. Try again shortly.');
        }

        if ($response->notFound()) {
            throw ValidationException::withMessages(['postcode' => 'We couldn’t find that postcode. Check it and try again.']);
        }

        abort_unless($response->successful(), 503, 'Postcode lookup is temporarily unavailable. Try again shortly.');

        $location = $response->json('result');
        abort_unless(is_string($location['postcode'] ?? null), 503, 'Postcode lookup is temporarily unavailable. Try again shortly.');

        if (! is_numeric($location['latitude'] ?? null) || ! is_numeric($location['longitude'] ?? null)) {
            throw ValidationException::withMessages(['postcode' => 'This postcode has no location for distance search.']);
        }

        return [
            'postcode' => $location['postcode'],
            'latitude' => (float) $location['latitude'],
            'longitude' => (float) $location['longitude'],
        ];
    }
}
