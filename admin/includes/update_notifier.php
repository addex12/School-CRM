<?php
/**
 * Admin update popup: checks for a newer GitHub commit and asks the admin to update.
 * Included from admin/includes/admin_sidebar.php so it appears on all admin pages.
 */
if (defined('APP_UPDATE_NOTIFIER_RENDERED')) {
    return;
}
define('APP_UPDATE_NOTIFIER_RENDERED', true);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (defined('BASE_URL')) {
    $updateNotifierBase = rtrim((string)BASE_URL, '/');
} else {
    $updateNotifierHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $updateNotifierHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $updateNotifierBase = ($updateNotifierHttps ? 'https' : 'http') . '://' . $updateNotifierHost;
}
if (function_exists('generateCsrfToken')) {
    $updateNotifierCsrf = generateCsrfToken();
} else {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $updateNotifierCsrf = (string)$_SESSION['csrf_token'];
}
$updateNotifierCheckUrl = $updateNotifierBase . '/admin/update_check.php';
$updateNotifierPageUrl = $updateNotifierBase . '/admin/updates.php';
?>
<style>
.crm-update-modal[hidden] { display: none !important; }
.crm-update-modal { position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center; padding: 18px; }
.crm-update-backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, .62); backdrop-filter: blur(2px); }
.crm-update-dialog { position: relative; width: min(520px, 100%); max-height: 92vh; overflow: auto; background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 24px 60px rgba(15, 23, 42, .32); font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #0f172a; }
.crm-update-x { position: absolute; top: 12px; right: 14px; border: 0; background: #f1f5f9; color: #475569; width: 32px; height: 32px; border-radius: 50%; font-size: 20px; line-height: 1; cursor: pointer; }
.crm-update-badge { display: inline-block; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #0f766e; background: #ccfbf1; border-radius: 999px; padding: 4px 10px; margin-bottom: 8px; }
.crm-update-dialog h3 { margin: 0 0 6px; font-size: 20px; }
.crm-update-summary { margin: 0 0 16px; color: #475569; font-size: 14px; line-height: 1.5; }
.crm-update-version { display: flex; align-items: stretch; gap: 10px; margin-bottom: 14px; flex-wrap: wrap; }
.crm-update-version > div:not(.crm-update-arrow) { flex: 1 1 160px; border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 10px; padding: 10px 12px; }
.crm-update-version span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; font-weight: 800; margin-bottom: 3px; }
.crm-update-version strong { display: block; font-size: 13px; word-break: break-word; }
.crm-update-arrow { display: flex; align-items: center; color: #94a3b8; font-size: 18px; }
.crm-update-msg { font-size: 13px; color: #334155; background: #f8fafc; border-left: 3px solid #0d9488; padding: 8px 10px; border-radius: 6px; margin-bottom: 14px; }
.crm-update-msg:empty { display: none; }
.crm-update-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.crm-btn { display: inline-block; border: 0; border-radius: 8px; padding: 10px 14px; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; }
.crm-btn-primary { background: linear-gradient(90deg, #0f766e, #115e59); color: #fff; }
.crm-btn-secondary { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; }
.crm-btn-ghost { background: transparent; color: #64748b; }
.crm-btn[disabled] { opacity: .65; cursor: wait; }
.crm-update-note { margin: 14px 0 0; font-size: 12px; color: #64748b; line-height: 1.5; }
.crm-update-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #ef4444; margin-left: 7px; vertical-align: middle; box-shadow: 0 0 0 3px rgba(239, 68, 68, .18); }
</style>
<div id="crmUpdateModal" class="crm-update-modal" hidden aria-hidden="true">
    <div class="crm-update-backdrop" data-update-close="1"></div>
    <div class="crm-update-dialog" role="dialog" aria-modal="true" aria-labelledby="crmUpdateTitle">
        <button type="button" class="crm-update-x" data-update-close="1" aria-label="Close update notice">&times;</button>
        <div class="crm-update-badge">System update</div>
        <h3 id="crmUpdateTitle">Update available</h3>
        <p id="crmUpdateSummary" class="crm-update-summary">A newer version of School CRM is available on GitHub.</p>
        <div class="crm-update-version">
            <div><span>Installed</span><strong id="crmUpdateCurrent">…</strong></div>
            <div class="crm-update-arrow"><i class="fas fa-arrow-right"></i></div>
            <div><span>Latest on GitHub</span><strong id="crmUpdateLatest">…</strong></div>
        </div>
        <div id="crmUpdateMessage" class="crm-update-msg"></div>
        <div class="crm-update-actions">
            <form method="post" action="<?= htmlspecialchars($updateNotifierPageUrl, ENT_QUOTES, 'UTF-8') ?>" id="crmUpdateForm">
                <input type="hidden" name="action" value="apply_update">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($updateNotifierCsrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="crm-btn crm-btn-primary" id="crmUpdateNowBtn">Update now</button>
            </form>
            <a class="crm-btn crm-btn-secondary" href="<?= htmlspecialchars($updateNotifierPageUrl, ENT_QUOTES, 'UTF-8') ?>">Details</a>
            <button type="button" class="crm-btn crm-btn-ghost" data-update-close="1">Remind me later</button>
        </div>
        <p class="crm-update-note">The update downloads from GitHub, backs up changed files, runs bundled database migrations and preserves your <code>.env</code>, uploads, backups and logs.</p>
    </div>
</div>
<script>
(function () {
    var checkUrl = <?= json_encode($updateNotifierCheckUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var modal = document.getElementById('crmUpdateModal');
    if (!modal) {
        return;
    }
    var storageKey = 'crm_update_dismissed';
    var currentSha = 'latest';
    var closeModal = function () {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
    };
    var openModal = function () {
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        var button = document.getElementById('crmUpdateNowBtn');
        if (button) {
            button.focus();
        }
    };
    modal.querySelectorAll('[data-update-close]').forEach(function (element) {
        element.addEventListener('click', function () {
            try {
                sessionStorage.setItem(storageKey, currentSha);
            } catch (error) {
                /* session storage may be unavailable */
            }
            closeModal();
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });
    var form = document.getElementById('crmUpdateForm');
    if (form) {
        form.addEventListener('submit', function () {
            var button = document.getElementById('crmUpdateNowBtn');
            if (button) {
                button.disabled = true;
                button.textContent = 'Updating…';
            }
        });
    }
    var markSidebar = function (hasUpdate) {
        var link = document.querySelector('.adugna-sidebar a[data-page="updates.php"]');
        if (!link) {
            return;
        }
        var existing = link.querySelector('.crm-update-dot');
        if (hasUpdate && !existing) {
            var dot = document.createElement('span');
            dot.className = 'crm-update-dot';
            dot.setAttribute('aria-label', 'Update available');
            link.appendChild(dot);
        } else if (!hasUpdate && existing) {
            existing.remove();
        }
    };
    if (window.location.pathname.indexOf('/updates.php') !== -1) {
        return;
    }
    fetch(checkUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('Update check failed');
            }
            return response.json();
        })
        .then(function (data) {
            if (!data || !data.update_available) {
                markSidebar(false);
                return;
            }
            markSidebar(true);
            currentSha = data.latest && data.latest.short ? data.latest.short : 'latest';
            var currentBox = document.getElementById('crmUpdateCurrent');
            var latestBox = document.getElementById('crmUpdateLatest');
            var messageBox = document.getElementById('crmUpdateMessage');
            var summaryBox = document.getElementById('crmUpdateSummary');
            if (currentBox) {
                currentBox.textContent = data.local ? String(data.local.short || '') + (data.local.message ? ' · ' + data.local.message : '') : 'Not tracked yet';
            }
            if (latestBox) {
                latestBox.textContent = data.latest ? String(data.latest.short || '') + (data.latest.date ? ' · ' + String(data.latest.date).slice(0, 10) : '') : '—';
            }
            if (messageBox) {
                messageBox.textContent = data.latest && data.latest.message ? '“' + data.latest.message + '”' : '';
            }
            if (summaryBox) {
                summaryBox.textContent = data.local_unknown
                    ? 'Version tracking is not initialized yet. Sync your site to the latest GitHub version to start receiving automatic update notices.'
                    : 'A newer School CRM version is available on GitHub. Update now to get the latest features and fixes.';
            }
            var dismissed = '';
            try {
                dismissed = sessionStorage.getItem(storageKey) || '';
            } catch (error) {
                dismissed = '';
            }
            if (dismissed !== currentSha) {
                openModal();
            }
        })
        .catch(function () {
            /* Offline or GitHub unavailable: keep the admin UI quiet. */
        });
})();
</script>
