<?php
/**
 * V11-F62–F68/F90 — subscriptions policy.
 *
 * SAFE DEFAULTS: nothing restricts a customer until the owner approves a policy and turns it on.
 *   enforcement = off        → statuses, alerts and history only. No customer is ever blocked.
 *   enforcement = read_only  → after the grace period (or on administrative suspension/cancellation)
 *                              the company can still sign in, READ and EXPORT everything, but cannot
 *                              create or change records (HTTP 402). Data is never deleted or locked.
 * A full lock-out is deliberately not offered here (F67: no data destruction, export must remain).
 */
return [
    'enforcement' => env('SUBSCRIPTION_ENFORCEMENT', 'off'),          // off | read_only
    'plan_module_gating' => (bool) env('SUBSCRIPTION_PLAN_GATING', false), // plan decides optional modules
    'alert_days' => (int) env('SUBSCRIPTION_ALERT_DAYS', 30),
    'default_grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 14),
    // Edition of THIS deployment: saas (hosted by ASAB SOFT) or installed (customer server, needs a signed licence file).
    'edition' => env('ASAB_EDITION', 'saas'),
    'license_path' => env('ASAB_LICENSE_PATH', storage_path('app/license/asab-license.json')),
    // Ed25519 public key (base64) of ASAB SOFT's licence signer. The PRIVATE key never ships with the product.
    'license_public_key' => env('ASAB_LICENSE_PUBLIC_KEY', ''),
];
