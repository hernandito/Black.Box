<?php
/**
 * Black Box — AJAX dispatcher for the wizard.
 * Called by BlackBox.js:  POST /plugins/blackbox/BlackBox.php  with action=...
 * All responses are JSON.
 *
 *   action=scan    host, mode[, user, pass, domain]      -> list shares (+ which SMB profile worked)
 *   action=test    host, share, mode[, user, pass, ...]  -> mount + write-probe a chosen share
 *   action=apply   host, share, os, server, mode[, ...]  -> persist, mount, wire rsyslog dual-write
 *   action=status                                        -> current mount/stream status + tail
 *   action=remove                                        -> tear down (unmount, drop rsyslog action)
 */
require __DIR__ . '/bb-lib.php';
header('Content-Type: application/json');

$P = function (string $k, string $d = '') { return isset($_POST[$k]) ? (string)$_POST[$k] : $d; };
$auth = [
    'mode'   => $P('mode', 'guest') === 'user' ? 'user' : 'guest',
    'user'   => $P('user'),
    'pass'   => $P('pass'),
    'domain' => $P('domain'),
];
$action = $P('action');

switch ($action) {

case 'scan':
    echo json_encode(bb_smb_list($P('host'), $auth));
    break;

case 'test': {
    // Re-list to recover the profile that authenticates, then mount+write-test the chosen share.
    $list = bb_smb_list($P('host'), $auth);
    if (!$list['ok']) { echo json_encode(['ok' => false, 'stage' => 'auth', 'error' => $list['error'], 'raw' => $list['raw']]); break; }
    echo json_encode(bb_mount_and_test($P('host'), $P('share'), $list['profile'], $auth));
    break;
}

case 'apply': {
    $list = bb_smb_list($P('host'), $auth);
    if (!$list['ok']) { echo json_encode(['ok' => false, 'error' => $list['error']]); break; }
    $test = bb_mount_and_test($P('host'), $P('share'), $list['profile'], $auth);
    if (!$test['ok']) { echo json_encode(['ok' => false, 'error' => $test['error']]); break; }
    $server = $P('server', 'tower');
    bb_save([
        'host'    => bb_clean($P('host')),
        'share'   => bb_clean($P('share')),
        'os'      => $P('os'),
        'server'  => $server,
        'mode'    => $auth['mode'],
        'user'    => $auth['user'],
        'domain'  => $auth['domain'],
        'profile' => $list['profile'],
        'savedAt' => date('c'),
    ]);
    bb_seed_offbox($server);       // backfill current in-RAM syslog so it matches Tools>System Log
    $wrote = bb_write_rsyslog($server);
    bb_write_logrotate($server);   // cap the off-box log size
    bb_sync_diagnostics();         // mirror existing diagnostics bundles off-box now
    bb_write_flash_cron();         // install the ~weekly flash-backup cron
    bb_flash_async('bb_backup_flash');   // take a first full flash backup now (background)
    bb_notify('Off-box logging enabled',
              'Live syslog is now mirroring to \\\\' . $P('host') . '\\' . $P('share') . '.', 'normal');
    echo json_encode(['ok' => true, 'rsyslog' => $wrote, 'profile' => $list['profile']['label']]);
    break;
}

case 'status':
    echo json_encode(bb_status());
    break;

case 'remove':
    bb_remove_rsyslog();
    bb_remove_logrotate();
    bb_remove_flash_cron();
    bb_run('/sbin/umount ' . bb_q(BB_MOUNT));
    @rmdir(BB_MOUNT);
    bb_cleanup_legacy_mount();                 // tear down any pre-2026.12.01 /mnt/blackbox mount too
    @unlink(BB_CONF);
    @unlink(BB_CREDS);
    echo json_encode(['ok' => true]);
    break;

default:
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'unknown action']);
}
