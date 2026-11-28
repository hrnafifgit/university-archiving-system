<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = DB::select("SELECT table_name, table_type FROM information_schema.tables WHERE table_schema = 'public' ORDER BY table_name");

echo "\n================= UAS v2.0 Enterprise Database Tables ================\n";
$totalTables = 0;
foreach ($tables as $t) {
    $name = $t->table_name;
    $type = $t->table_type;
    $count = 0;
    if ($type === 'VIEW') {
        $countStr = "[VIEW]";
    } else {
        $count = DB::table($name)->count();
        $countStr = $count . " rows";
    }
    printf("%-35s | %-10s | %s\n", $name, $type, $countStr);
    $totalTables++;
}
echo "======================================================================\n";
echo "Total Tables / Views: " . $totalTables . "\n\n";

// Check seeded user
$user = DB::table('app_users')->first();
if ($user) {
    echo "Seeded Admin User: " . $user->username . " (Scope: " . $user->scope_level . ", Active: " . ($user->is_active ? 'Yes' : 'No') . ")\n";
}
$roles = DB::table('app_roles')->pluck('role_code')->toArray();
echo "Seeded Roles: " . implode(', ', $roles) . "\n";
$perms = DB::table('app_permissions')->count();
echo "Seeded Permissions Count: " . $perms . "\n";
