<?php
/** V11 Phase 3 — platform security switches (safe defaults; enable after enrolment). */
return [
    // F85: when true, the platform owner must have TOTP MFA before using the platform console.
    'enforce_owner_mfa' => (bool) env('ASAB_ENFORCE_OWNER_MFA', false),
];
