<?php
// V11 Phase 3 concurrency check (scratch MySQL/MariaDB ONLY). Adds allocate_oldest (F13) and RACE_ACCOUNT.
// for n in $(seq 1 10); do RACE_CONTACT=<id> RACE_ACCOUNT=<cash id> APP_ENV=testing DB_CONNECTION=mysql DB_DATABASE=<scratch> php verification/v11_phase3_race.php $PWD key-$n 300 & done; wait
// Usage: php race.php <app_path> <idempotency_key> <amount>
[$_, $base, $key, $amount] = $argv;
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$user = null;
$app->booted(function () use (&$user) {});
$req = Illuminate\Http\Request::create('/quick-receipt', 'POST', ['idempotency_key' => $key, 'contact_id' => (int)(getenv('RACE_CONTACT') ?: 1), 'amount' => $amount,
    'paid_on' => '2026-12-07', 'method' => 'cash', 'financial_account_id' => (int)(getenv('RACE_ACCOUNT') ?: 1), 'allocate_oldest' => 1]);
$app->instance('request', $req);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Auth::guard('web')->setUser(App\Models\User::where('email', 'acc@example.test')->first());
usleep(random_int(0, 2000));
$res = $kernel->handle($req);
echo $res->getStatusCode(), ' ', $res->headers->get('Location') ? 'redirect' : substr(strip_tags((string) $res->getContent()), 0, 80), "\n";
