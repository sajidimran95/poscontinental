<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sales App (v1.1) permissions for the sales_rep role and its users:
 *  - Sales Orders: view / create+edit after submission / delete (New, not invoiced)
 *  - Customers + Invoices: view (checkout, open invoices, invoice PDF)
 *  - Team Chat: view + send (chat screen, push / sound notifications)
 *
 * Roles or users with NULL / empty permissions already have full access and are left alone.
 * "Create channels & add members" (team.chat_manage) and price override are NOT granted —
 * give those per role in Settings → Roles if wanted.
 */
return new class extends Migration
{
    private const GRANTS = [
        'sales.orders.view',
        'sales.orders.edit',
        'sales.orders.delete',
        'sales.customers.view',
        'sales.invoices.view',
        'team.chat.view',
        'team.chat.edit',
    ];

    /** Manual "off" switches that would block the grants above. */
    private const OFF = ['sales.orders.off', 'sales.customers.off', 'sales.invoices.off', 'team.chat.off'];

    public function up(): void
    {
        $roleIds = DB::table('roles')
            ->where(function ($q) {
                $q->whereRaw('LOWER(name) = ?', ['sales_rep'])
                    ->orWhereRaw('LOWER(label) LIKE ?', ['sales rep%'])
                    ->orWhereRaw('LOWER(label) LIKE ?', ['sales representative%']);
            })
            ->pluck('id');

        if ($roleIds->isEmpty()) {
            return;
        }

        foreach (DB::table('roles')->whereIn('id', $roleIds)->get(['id', 'permissions']) as $role) {
            $updated = $this->withGrants($role->permissions);
            if ($updated !== null) {
                DB::table('roles')->where('id', $role->id)->update(['permissions' => $updated, 'updated_at' => now()]);
            }
        }

        foreach (DB::table('users')->whereIn('role_id', $roleIds)->get(['id', 'permissions']) as $user) {
            $updated = $this->withGrants($user->permissions);
            if ($updated !== null) {
                DB::table('users')->where('id', $user->id)->update(['permissions' => $updated]);
            }
        }
    }

    public function down(): void
    {
        // Permissions may have been edited by hand since; leave them.
    }

    /** JSON with the grants added, or null when nothing needs to change (or access is already full). */
    private function withGrants(?string $json): ?string
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $list = json_decode($json, true);
        if (! is_array($list) || $list === []) {
            return null;
        }

        $before = $list;
        $list = array_values(array_filter($list, fn ($p) => ! in_array($p, self::OFF, true)));
        foreach (self::GRANTS as $grant) {
            if (! in_array($grant, $list, true)) {
                $list[] = $grant;
            }
        }

        return $list === $before ? null : json_encode($list, JSON_UNESCAPED_SLASHES);
    }
};
