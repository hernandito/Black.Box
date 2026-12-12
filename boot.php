<?php
/**
 * Black Box — boot-time restore + crash forensics.
 * Run once per boot (the .plg install script calls it at the end, and unRAID
 * re-runs plugin installs on every boot).
 *
 * 1. If a connection is configured, re-mount the remote share and resume the
 *    rsyslog dual-write — so off-box logging comes back automatically.
 * 2. Decide whether the LAST shutdown was clean:
 *       marker present  -> clean  (consume it)
 *       marker absent    -> UNCLEAN crash  -> run forensics
 *    event/stopping_svcs writes the marker on an orderly shutdown.
 * 3. On an unclean boot: preserve the off-box pre-crash log, pattern-match the
 *    probable cause, save last-crash.json, and fire a native notification.
 */
require __DIR__ . '/bb-lib.php';

$cfg = bb_load();

/* ---- 0. migrate off the legacy /mnt/blackbox mount --------------------- */
bb_cleanup_legacy_mount();

/* ---- 1. mount the off-box share --------------------------------------- */
if ($cfg) {
    @mkdir(BB_MOUNT, 0755, true);
    if (!bb_is_mounted() && !empty($cfg['profile'])) {
        $auth = ['mode' => $cfg['mode'] ?? 'guest', 'user' => $cfg['user'] ?? '',
                 'pass' => '', 'domain' => $cfg['domain'] ?? ''];   // pass comes from BB_CREDS
        $src  = '//' . $cfg['host'] . '/' . $cfg['share'];
        bb_run('/sbin/mount -t cifs ' . bb_q($src) . ' ' . bb_q(BB_MOUNT)
             . ' -o ' . bb_q(bb_mount_opts($cfg['profile'], $auth)));
    }
}

bb_install_shutdown_hook();                 // marker on every orderly halt/reboot, array started or not

/* ---- 2. clean vs unclean ----------------------------------------------- */
// Absent marker = crash — but ONLY when we actually just booted. A mid-session
// plugin install/upgrade also runs boot.php (and the marker was consumed at the
// last real boot), so without the uptime guard every manual reinstall would cry
// "unclean shutdown". A genuine crash always re-runs this within seconds of boot.
$unclean = !is_file(BB_LOGMARK) && bb_uptime() < BB_BOOT_WINDOW;
@unlink(BB_LOGMARK);                       // consume the marker either way

/* ---- 3. forensics on an unclean boot ----------------------------------- */
if ($unclean && $cfg && bb_is_mounted()) {
    $name   = preg_replace('/[^\w\-]/', '', $cfg['server'] ?? 'tower');
    $remote = BB_MOUNT . '/' . $name . '-syslog.log';
    if (is_file($remote)) {
        // Preserve the pre-crash log so the live stream can't overwrite the evidence.
        // Compress it (these can be large) and keep only the most recent few.
        $stamp = date('Ymd-His');
        $saved = BB_MOUNT . '/' . $name . '-precrash-' . $stamp . '.log';
        @copy($remote, $saved);
        $gz = $saved . '.gz';
        $rc = 0; bb_run('/usr/bin/gzip -f ' . bb_q($saved), $rc);
        $preserved = ($rc === 0 && is_file($gz)) ? $gz : $saved;
        bb_prune_old(BB_MOUNT . '/' . $name . '-precrash-*.log*', BB_KEEP_PRECRASH);

        $tail = bb_tail($remote, 400);
        $diag = bb_diagnose($tail);
        $report = [
            'when'      => date('c'),
            'preserved' => $preserved,
            'cause'     => $diag['cause']   ?? 'Unclean shutdown (cause not auto-identified)',
            'detail'    => $diag['detail']  ?? 'The server did not shut down cleanly. The full pre-crash log was preserved off-box for review.',
            'evidence'  => $diag['evidence'] ?? array_slice($tail, -3),
        ];
        @file_put_contents(BB_BASE . '/last-crash.json', json_encode($report, JSON_PRETTY_PRINT));

        $ev = $report['evidence'] ? "\n" . implode("\n", $report['evidence']) : '';
        bb_notify('Unclean shutdown detected — ' . $report['cause'],
                  $report['detail'] . "\nPre-crash log preserved: " . $preserved . $ev,
                  'alert');
    }
} elseif ($unclean && $cfg) {
    bb_notify('Unclean shutdown detected',
              'The server did not shut down cleanly, but the off-box share was not mounted at boot so no pre-crash log could be preserved. Check the Black Box connection.',
              'alert');
}

/* ---- 4. resume off-box streaming --------------------------------------- */
// Only after the forensics above: seeding appends THIS boot's syslog to the off-box
// file, so diagnosing afterwards would read the new boot instead of the pre-crash tail.
if ($cfg && bb_is_mounted()) {
    bb_seed_offbox($cfg['server'] ?? 'tower');       // backfill boot history before live stream
    bb_write_rsyslog($cfg['server'] ?? 'tower');
    bb_write_logrotate($cfg['server'] ?? 'tower');   // size-cap the off-box log
    bb_sync_diagnostics();                           // mirror diagnostics bundles off-box
    bb_sync_flash_cron($cfg);                        // (re)install the ~weekly flash-backup cron if it is on (/etc is RAM)
    bb_flash_async();                                // full USB/flash backup if on and the newest is stale (background)
}

echo "black box boot: " . ($unclean ? "UNCLEAN" : "clean") . ", mounted=" . (bb_is_mounted() ? 'yes' : 'no') . "\n";
