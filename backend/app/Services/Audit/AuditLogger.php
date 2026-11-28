<?php

namespace App\Services\Audit;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    /** Attributes never written to the audit log. */
    private const REDACT = ['password', 'remember_token', 'two_factor_secret', 'otp_hash', 'vote_token_hash'];

    public function __construct(private readonly ?Request $request = null) {}

    public function log(
        string $action,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        ?AdminUser $admin = null,
    ): AdminAuditLog {
        $request = $this->request ?? request();
        $admin ??= $request?->user();

        return AdminAuditLog::query()->create([
            'admin_user_id' => $admin instanceof AdminUser ? $admin->id : null,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 500) ?: null,
        ]);
    }

    /** Logs only the attributes that actually changed on a model that was just saved. */
    public function logChanges(string $action, Model $model, array $original): ?AdminAuditLog
    {
        $changes = array_diff_key($model->getChanges(), array_flip(['updated_at', 'created_at']));
        if (! $changes) {
            return null;
        }

        return $this->log($action, $model, array_intersect_key($original, $changes), $changes);
    }

    private function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::REDACT));
    }
}
