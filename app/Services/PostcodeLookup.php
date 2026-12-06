<?php

namespace App\Services;

interface PostcodeLookup
{
    /** @return array{postcode: string, latitude: float, longitude: float} */
    public function lookup(string $postcode): array;
}
