<?php
/**
 * Admin Read-Only AI Status & Metadata Log (GET /admin/ai).
 * Displays configuration status, today's usage metrics, and the last 20 metadata-only requests.
 * Never displays API keys, prompts, or AI outputs.
 *
 * @var array $user
 * @var string $activeAdminNav
 * @var bool $aiEnabledFlag
 * @var bool $aiReady
 * @var string $modelName
 * @var int $dailyBudget
 * @var int $requestsToday
 * @var int $errorsToday
 * @var int $avgLatencyMs
 * @var array $recentRequests
 * @var bool $tableError
 */
$activeAdminNav = $activeAdminNav ?? 'ai';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">AI assistant status</h1>
                <p class="tc-page-subtitle mb-0">Read-only overview of AI availability, daily usage, and metadata logs (no keys or prompts stored).</p>
            </div>
            <div class="tc-page-actions">
                <button
                    type="button"
                    id="adminTestAiBtn"
                    class="btn btn-primary tc-touch-btn"
                    data-test-url="<?= e(url('admin/ai/test')) ?>"
                >
                    <i class="bi bi-plug me-1" aria-hidden="true"></i>Test connection
                </button>
            </div>
        </header>

        <div id="adminAiTestResult" class="alert tc-alert d-none mb-4" role="status" aria-live="polite"></div>

        <?php if ($tableError): ?>
            <div class="alert tc-alert tc-alert-warning mb-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body">
                    Unable to load <code>ai_requests</code> metrics. Ensure <code>database/ai.sql</code> has been imported.
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4">
                <div class="tc-stat h-100 <?= $aiReady ? 'tc-stat-success' : '' ?>">
                    <div class="tc-stat-value"><?= $aiEnabledFlag ? 'Yes' : 'No' ?></div>
                    <div class="tc-stat-label">AI enabled<?= $aiEnabledFlag && !$aiReady ? ' (missing config)' : '' ?></div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat h-100">
                    <div class="tc-stat-value fs-5 text-break"><?= e($modelName) ?></div>
                    <div class="tc-stat-label">Model</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat h-100">
                    <div class="tc-stat-value"><?= (int) $requestsToday ?> <span class="fs-6 text-muted fw-normal">/ <?= (int) $dailyBudget ?></span></div>
                    <div class="tc-stat-label">Requests today</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat h-100 <?= $errorsToday > 0 ? 'tc-stat-warning' : '' ?>">
                    <div class="tc-stat-value"><?= (int) $errorsToday ?></div>
                    <div class="tc-stat-label">Errors / blocked today</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat h-100">
                    <div class="tc-stat-value"><?= (int) $avgLatencyMs ?> <span class="fs-6 fw-normal text-muted">ms</span></div>
                    <div class="tc-stat-label">Average latency (today)</div>
                </div>
            </div>
        </div>

        <div class="tc-card">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <h2 class="h5 mb-0">Last 20 requests (metadata only)</h2>
                <span class="badge text-bg-secondary">Read-only</span>
            </div>

            <?php if (empty($recentRequests)): ?>
                <p class="text-muted mb-0">No AI requests logged yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Time (UTC)</th>
                                <th scope="col">User ID</th>
                                <th scope="col">Feature</th>
                                <th scope="col">Status</th>
                                <th scope="col">Latency</th>
                                <th scope="col">In / Out chars</th>
                                <th scope="col">Error code</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentRequests as $row): ?>
                                <?php
                                $status = (string) ($row['status'] ?? 'fallback');
                                $badgeClass = match ($status) {
                                    'ok' => 'text-bg-success',
                                    'error' => 'text-bg-danger',
                                    'blocked' => 'text-bg-warning',
                                    default => 'text-bg-secondary',
                                };
                                ?>
                                <tr>
                                    <td>#<?= (int) ($row['id'] ?? 0) ?></td>
                                    <td class="text-nowrap small text-muted"><?= e((string) ($row['created_at'] ?? '')) ?></td>
                                    <td><?= $row['user_id'] !== null ? '#' . (int) $row['user_id'] : '<span class="text-muted">Guest</span>' ?></td>
                                    <td><code><?= e((string) ($row['feature'] ?? '')) ?></code></td>
                                    <td><span class="badge <?= $badgeClass ?>"><?= e($status) ?></span></td>
                                    <td class="text-nowrap"><?= (int) ($row['latency_ms'] ?? 0) ?> ms</td>
                                    <td class="text-nowrap small"><?= (int) ($row['input_chars'] ?? 0) ?> / <?= (int) ($row['output_chars'] ?? 0) ?></td>
                                    <td>
                                        <?php if (!empty($row['error_code'])): ?>
                                            <code><?= e((string) $row['error_code']) ?></code>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<script src="<?= e(asset('js/admin-ai.js')) ?>" defer></script>
