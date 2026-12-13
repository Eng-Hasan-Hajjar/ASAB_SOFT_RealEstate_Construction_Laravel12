<?php
namespace App\Services\Assistant;

/**
 * Turns a normalized question into an intent + concepts. Implementations ONLY classify text; they never
 * see company data and never produce SQL. Facts, money and permissions stay in the Laravel backend.
 */
interface IntentProvider
{
    /** @return array{intent:string,confidence:float,concepts:array<string,bool>}|null null = not understood */
    public function classify(string $normalized, array $concepts): ?array;
}
