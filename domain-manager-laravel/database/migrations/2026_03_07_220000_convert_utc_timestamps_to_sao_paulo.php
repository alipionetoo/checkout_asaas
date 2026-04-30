<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private string $sourceTimezone = 'UTC';
    private string $targetTimezone = 'America/Sao_Paulo';

    private function convertColumns(string $table, array $columns): void {
        foreach ($columns as $column) {
            DB::statement(sprintf(
                'UPDATE %s SET %s = CASE WHEN %s IS NULL THEN NULL ELSE (%s AT TIME ZONE %s AT TIME ZONE %s) END',
                $table,
                $column,
                $column,
                $column,
                DB::getPdo()->quote($this->sourceTimezone),
                DB::getPdo()->quote($this->targetTimezone),
            ));
        }
    }

    public function up(): void {
        $tables = [
            'users' => ['email_verified_at', 'created_at', 'updated_at'],
            'password_reset_tokens' => ['created_at'],
            'tenants' => ['created_at', 'updated_at'],
            'tenant_secrets' => ['created_at', 'updated_at'],
            'modules' => ['created_at', 'updated_at'],
            'webhook_events' => ['created_at', 'updated_at'],
            'checkout_sessions' => ['created_at', 'updated_at'],
            'request_nonces' => ['created_at', 'updated_at'],
            'personal_access_tokens' => ['last_used_at', 'expires_at', 'created_at', 'updated_at'],
            'tenant_customers' => ['created_at', 'updated_at'],
            'tenant_services' => ['created_at', 'updated_at'],
        ];

        foreach ($tables as $table => $columns) {
            $this->convertColumns($table, $columns);
        }
    }

    public function down(): void {
        $tables = [
            'users' => ['email_verified_at', 'created_at', 'updated_at'],
            'password_reset_tokens' => ['created_at'],
            'tenants' => ['created_at', 'updated_at'],
            'tenant_secrets' => ['created_at', 'updated_at'],
            'modules' => ['created_at', 'updated_at'],
            'webhook_events' => ['created_at', 'updated_at'],
            'checkout_sessions' => ['created_at', 'updated_at'],
            'request_nonces' => ['created_at', 'updated_at'],
            'personal_access_tokens' => ['last_used_at', 'expires_at', 'created_at', 'updated_at'],
            'tenant_customers' => ['created_at', 'updated_at'],
            'tenant_services' => ['created_at', 'updated_at'],
        ];

        foreach ($tables as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement(sprintf(
                    'UPDATE %s SET %s = CASE WHEN %s IS NULL THEN NULL ELSE (%s AT TIME ZONE %s AT TIME ZONE %s) END',
                    $table,
                    $column,
                    $column,
                    $column,
                    DB::getPdo()->quote($this->targetTimezone),
                    DB::getPdo()->quote($this->sourceTimezone),
                ));
            }
        }
    }
};
