<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\CsrfGuard;
use App\Models\ApiKey;
use App\Models\Database;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\HmacClient;
use App\Services\SessionManager;
use PDO;
use Throwable;

/**
 * Administrative telemetry, audit logs, user role management, API key issuance/revocation,
 * and Python AI worker health monitoring.
 */
final class AdminController
{
    private PDO $db;
    private User $users;
    private ApiKey $apiKeys;
    private SessionManager $session;
    private AuditLogger $audit;

    public function __construct()
    {
        $this->db = Database::connection();
        $this->users = new User($this->db);
        $this->apiKeys = new ApiKey($this->db);
        $this->session = new SessionManager();
        $this->audit = new AuditLogger($this->db);
    }

    public function index(Request $request): never
    {
        $auth = $this->session->currentAuth();

        $auditStmt = $this->db->query(
            'SELECT sal.id, sal.event_type, sal.severity, sal.target_uuid, sal.ip_address,
                    sal.details, sal.created_at, u.email AS actor_email
             FROM security_audit_logs sal
             LEFT JOIN users u ON u.id = sal.user_id
             ORDER BY sal.created_at DESC
             LIMIT 100'
        );
        $auditLogs = $auditStmt ? $auditStmt->fetchAll() : [];

        $queueStatsStmt = $this->db->query(
            'SELECT status, COUNT(*) AS cnt FROM scan_jobs GROUP BY status'
        );
        $queueStats = [];
        if ($queueStatsStmt) {
            foreach ($queueStatsStmt->fetchAll() as $row) {
                $queueStats[(string) $row['status']] = (int) $row['cnt'];
            }
        }

        $aiHealth = ['reachable' => false, 'status' => 'unreachable', 'details' => null];
        try {
            $resp = (new HmacClient())->request('GET', '/health');
            $aiHealth = [
                'reachable' => $resp['status'] === 200,
                'status' => $resp['status'] === 200 ? 'healthy' : 'degraded',
                'details' => $resp['body'],
            ];
        } catch (Throwable $e) {
            $aiHealth['details'] = ['error' => $e->getMessage()];
        }

        Response::view('admin/audit', [
            'title' => 'Admin Telemetry & Audit — Deepfake Shield',
            'auth' => $auth,
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'users' => $this->users->listAll(100),
            'apiKeys' => $this->apiKeys->listAll(),
            'auditLogs' => $auditLogs,
            'queueStats' => $queueStats,
            'aiHealth' => $aiHealth,
            'issuedApiKey' => $this->session->consumeFlash('issued_api_key'),
            'flashSuccess' => $this->session->consumeFlash('success'),
            'flashError' => $this->session->consumeFlash('error'),
        ]);
    }

    public function createApiKey(Request $request): never
    {
        $auth = $this->session->currentAuth();
        $targetUuid = trim((string) $request->input('user_uuid', ''));
        $label = trim((string) $request->input('label', 'External Integration'));
        $rateLimit = max(1, min(600, (int) $request->input('rate_limit_per_min', 60)));

        $targetUser = $targetUuid !== '' ? $this->users->findByUuid($targetUuid) : $this->users->findById((int) $auth['user_id']);
        if ($targetUser === null) {
            $this->session->setFlash('error', 'Target user account not found.');
            Response::redirect('/admin');
        }

        $issued = $this->apiKeys->issue((int) $targetUser['id'], $label, $rateLimit);
        $this->audit->log('ADMIN_API_KEY_ISSUED', 'INFO', (int) $auth['user_id'], (string) $targetUser['user_uuid'], [
            'prefix' => $issued['prefix'],
            'label' => $label,
        ]);

        $this->session->setFlash('issued_api_key', $issued['plaintext_key']);
        $this->session->setFlash('success', 'API key issued. Copy it now—it will never be displayed again.');
        Response::redirect('/admin');
    }

    public function revokeApiKey(Request $request): never
    {
        $auth = $this->session->currentAuth();
        $keyId = (int) $request->input('key_id', 0);

        if ($keyId > 0 && $this->apiKeys->revoke($keyId)) {
            $this->audit->log('ADMIN_API_KEY_REVOKED', 'WARN', (int) $auth['user_id'], null, ['key_id' => $keyId]);
            $this->session->setFlash('success', 'API key revoked.');
        } else {
            $this->session->setFlash('error', 'Unable to revoke specified API key.');
        }

        Response::redirect('/admin');
    }

    public function updateUser(Request $request): never
    {
        $auth = $this->session->currentAuth();
        $userUuid = trim((string) $request->input('user_uuid', ''));
        $role = trim((string) $request->input('role', 'user'));
        $isActive = (string) $request->input('is_active', '1') === '1';

        if ($userUuid === (string) $auth['user_uuid'] && (!$isActive || $role !== 'admin')) {
            $this->session->setFlash('error', 'Administrators cannot demote or deactivate their own active session.');
            Response::redirect('/admin');
        }

        if ($this->users->updateRoleAndStatus($userUuid, $role, $isActive)) {
            $this->audit->log('ADMIN_USER_UPDATED', 'WARN', (int) $auth['user_id'], $userUuid, [
                'role' => $role,
                'is_active' => $isActive,
            ]);
            $this->session->setFlash('success', 'User privileges updated.');
        } else {
            $this->session->setFlash('error', 'Failed to update user record.');
        }

        Response::redirect('/admin');
    }
}
