<?php
/**
 * Black Box — shared helpers.
 *
 * Crash-proof live syslog mirroring to another computer on the LAN via a plain
 * SMB share, with NO client software on that machine. unRAID keeps its own flash
 * mirror exactly as today AND live-streams every syslog line to the remote share,
 * so a reboot or hard crash can't erase what's already off-box.
 *
 * Dependency-free beyond what unRAID already ships:
 *   - smbclient / mount.cifs  (Samba — present on unRAID)
 *   - rsyslogd                (present on unRAID; it already writes the syslog)
 *   - php-cli                 (present)
 *
 * THE OPEN QUESTION this code is built to answer on real hardware:
 *   "How do we authenticate to the remote machine's share?"
 * Windows / macOS / Linux each negotiate SMB differently (protocol version,
 * security mode, guest-vs-user). bb_smb_negotiate() walks a matrix of options
 * and reports the FIRST combination that actually works, so the wizard can save
 * it. See TESTING.md for the full plan.
 */

define('BB_NAME',    'blackbox');
define('BB_BASE',    '/boot/config/plugins/blackbox');       // persistent config on flash
define('BB_CONF',    BB_BASE . '/config.json');              // saved connection
define('BB_CREDS',   BB_BASE . '/creds');                    // cifs credentials file (chmod 600)
define('BB_MOUNT',   '/var/lib/blackbox');                   // where the remote share is mounted (deliberately NOT under /mnt)
define('BB_MOUNT_LEGACY', '/mnt/blackbox');                  // pre-2026.12.01 location — migrated away from (see bb_cleanup_legacy_mount)
define('BB_RSYSLOG', '/etc/rsyslog.d/blackbox.conf');        // our rsyslog action drop-in
define('BB_LOGROTATE','/etc/logrotate.d/blackbox');          // size-cap for the off-box log
define('BB_KEEP_DIAG',    10);                               // diagnostics zips kept off-box
define('BB_KEEP_PRECRASH', 5);                               // preserved pre-crash logs kept
define('BB_KEEP_FLASH',    2);                               // full flash backups kept off-box
define('BB_FLASH_MAXAGE', 7 * 86400);                        // refresh the flash backup if older than this (~weekly)
define('BB_FLASHCRON', '/etc/cron.daily/blackbox-flash');    // flash-backup trigger (RAM; recreated each boot)
define('BB_STATE',   '/var/local/emhttp/blackbox.state');    // runtime status (RAM; cheap to read)
define('BB_LOGMARK', BB_BASE . '/last-clean-shutdown');      // forensics: clean-shutdown marker
define('BB_BOOT_WINDOW', 600);                               // sec: an absent marker only counts as a crash this soon after boot (a mid-session reinstall has high uptime → not a crash)
define('BB_SHUTDOWN_RC', '/etc/rc.d/rc.local_shutdown');   // unRAID runs this on EVERY orderly halt/reboot (rc.0/rc.6)
define('BB_NOTIFY',  '/usr/local/emhttp/webGui/scripts/notify'); // native unRAID agent

/* smbclient wants host\user; keep names tame so shell-quoting stays simple. */
function bb_clean(string $s): string {
    return trim(preg_replace('/[^\w .\-\\\\\/$]/', '', $s));
}

/* Safe single-quote for the shell (we never interpolate raw user text). */
function bb_q(string $s): string {
    return "'" . str_replace("'", "'\\''", $s) . "'";
}

function bb_run(string $cmd, int &$rc = null): string {
    $out = [];
    @exec($cmd . ' 2>&1', $out, $rc);
    return implode("\n", $out);
}

/* ---- the SMB option matrix we probe (most-modern first) ----------------- */
/* Each profile is what mount.cifs / smbclient need to agree with the peer. */
function bb_smb_profiles(): array {
    return [
        // vers=3 = "SMB3.0 or later": the kernel offers 3.0, 3.02 and 3.1.1 and takes the
        // highest the server allows (a pinned 3.0 fails on servers that require 3.1.1).
        ['label' => 'SMB3 (modern Win/macOS/Samba)', 'vers' => '3',   'sec' => 'ntlmssp'],
        ['label' => 'SMB2.1',                        'vers' => '2.1', 'sec' => 'ntlmssp'],
        ['label' => 'SMB3 + NTLMv2',                 'vers' => '3',   'sec' => 'ntlmv2'],
        ['label' => 'SMB1/CIFS (legacy NAS only)',   'vers' => '1.0', 'sec' => 'ntlm'],
    ];
}

/**
 * List the shares a host is offering, using smbclient -L.
 * $auth = ['mode'=>'guest'] OR ['mode'=>'user','user'=>..,'pass'=>..,'domain'=>..]
 * Returns ['ok'=>bool,'shares'=>[names],'profile'=>matched,'raw'=>text,'error'=>text].
 *
 * This is the wizard's "Scan for shared folders" button.
 */
function bb_smb_list(string $host, array $auth): array {
    $host = bb_clean($host);
    foreach (bb_smb_profiles() as $p) {
        if ($auth['mode'] === 'guest') {
            $cred = '-N';                                  // no password / anonymous
        } else {
            $u = bb_clean($auth['user'] ?? '');
            $d = bb_clean($auth['domain'] ?? '');
            // smbclient reads the password from the PASSWD env to keep it off the argv/ps list.
            putenv('PASSWD=' . ($auth['pass'] ?? ''));
            $cred = '-U ' . bb_q(($d ? "$d\\" : '') . $u);
        }
        // Map our vers to a protocol token smbclient actually accepts
        // ('SMB30'/'SMB21' are rejected with a warning; valid are SMB3/SMB2/NT1).
        $proto = ['3' => 'SMB3', '2.1' => 'SMB2', '1.0' => 'NT1'][$p['vers']] ?? 'SMB3';
        // For SMB3 also raise the minimum to SMB3_00 (smbclient's default minimum is
        // SMB2_02), so the scan only succeeds where the vers=3 mount can succeed too.
        $min = ($proto === 'SMB3') ? ' --option=' . bb_q('client min protocol=SMB3_00') : '';
        $cmd = '/usr/bin/smbclient -L ' . bb_q('//' . $host)
             . ' ' . $cred
             . ' -m ' . bb_q($proto) . $min
             . ' 2>&1';
        $rc  = 0;
        $out = bb_run($cmd, $rc);
        putenv('PASSWD');                                  // clear it immediately
        $shares = bb_parse_shares($out);
        if ($shares !== null) {
            return ['ok' => true, 'shares' => $shares, 'profile' => $p, 'raw' => $out, 'error' => ''];
        }
        // Remember the most telling error to surface if nothing works.
        $lastRaw = $out;
    }
    return ['ok' => false, 'shares' => [], 'profile' => null, 'raw' => $lastRaw ?? '',
            'error' => bb_explain_smb_error($lastRaw ?? '')];
}

/* Parse `smbclient -L` output into a list of real (non-admin) share names, or null on failure. */
function bb_parse_shares(string $out): ?array {
    if (!preg_match('/Sharename\s+Type\s+Comment/i', $out)) return null; // auth/connect failed
    $shares = [];
    $in = false;
    foreach (preg_split('/\R/', $out) as $line) {
        if (preg_match('/^\s*Sharename\s+Type/i', $line)) { $in = true; continue; }
        if ($in) {
            if (preg_match('/^\s*-+\s+-+/', $line)) continue;      // the ---- rule
            if (trim($line) === '') break;                         // table ended
            if (preg_match('/^\s*(\S+)\s+(Disk|IPC|Printer)/i', $line, $m)) {
                $name = $m[1];
                if (strtolower($m[2]) !== 'disk') continue;        // skip IPC$/printers
                if (substr($name, -1) === '$')    continue;        // skip admin shares (C$, ADMIN$)
                $shares[] = $name;
            }
        }
    }
    return $shares;
}

/* Turn a raw smbclient failure into something a human can act on in the wizard. */
function bb_explain_smb_error(string $out): string {
    $o = strtolower($out);
    // --- mount.cifs (errno) failures: the Test/Apply step mounts the share ---
    if (strpos($o, 'mount error(13)') !== false || strpos($o, 'permission denied') !== false)
        return 'The remote machine rejected the sign-in: wrong username or password, or the shared folder is Read-only for this user. Re-check the password you set for the account, and that the share grants it Read/Write. (A blank/guest login is refused by Windows.)';
    if (strpos($o, 'mount error(2)') !== false || strpos($o, 'no such file or directory') !== false || strpos($o, 'bad unc') !== false)
        return 'That share name was not found on the host. Re-scan and pick the exact shared-folder name (avoid names with spaces).';
    if (strpos($o, 'mount error(112)') !== false || strpos($o, 'host is down') !== false)
        return 'The host is not answering SMB. Check it is powered on and file sharing is enabled.';
    if (strpos($o, 'mount error(115)') !== false || strpos($o, 'operation now in progress') !== false
        || strpos($o, 'connection timed out') !== false)
        return 'Could not reach SMB on that host (timed out). Check the IP and that port 445 is open (firewall).';
    if (strpos($o, 'mount error(95)') !== false || strpos($o, 'not supported') !== false)
        return 'The host refused the SMB dialect we offered. It may require a different SMB version.';
    // --- smbclient (NT_STATUS) failures: the scan step ---
    if (strpos($o, 'nt_status_logon_failure') !== false)
        return 'Username or password was rejected. Double-check them on the remote machine.';
    if (strpos($o, 'nt_status_account_restriction') !== false
        || (strpos($o, 'guest') !== false && strpos($o, 'disabled') !== false))
        return 'The remote machine refused a guest/no-password login. Windows 10/11 block this by default — create a simple user account and use a password.';
    if (strpos($o, 'nt_status_connection_refused') !== false
        || (strpos($o, 'connection to') !== false && strpos($o, 'failed') !== false))
        return 'Could not reach SMB on that host. Is file sharing turned on, the host reachable, and port 445 open (no firewall block)?';
    if (strpos($o, 'nt_status_host_unreachable') !== false || strpos($o, 'no route') !== false)
        return 'Host unreachable. Check the IP/hostname and that both machines are on the same network.';
    if (strpos($o, 'protocol negotiation') !== false)
        return 'SMB protocol mismatch — the remote only speaks an older/newer dialect than we tried.';
    return 'Could not connect. See the raw output for details.';
}

/* ---- mount / write-test / apply ---------------------------------------- */

/* Username, password and domain must be single-line: mount.cifs reads them from a
   "key=value" file, one per line. */
function bb_auth_valid(array $auth): bool {
    foreach (['user', 'pass', 'domain'] as $k) {
        if (preg_match('/[\r\n\0]/', (string)($auth[$k] ?? ''))) return false;
    }
    return true;
}

/* Write the cifs credentials file (0600) that mount.cifs reads — keeps secrets off the mount argv. */
function bb_write_creds(array $auth): void {
    if ($auth['mode'] === 'guest') { @unlink(BB_CREDS); return; }
    // One value per line: a line break inside a value would add its own line to the file.
    // BlackBox.php already refuses such input (bb_auth_valid); this is the backstop.
    $one = fn($v) => str_replace(["\r", "\n", "\0"], '', (string)$v);
    $txt  = 'username=' . $one($auth['user'] ?? '') . "\n";
    $txt .= 'password=' . $one($auth['pass'] ?? '') . "\n";
    if (!empty($auth['domain'])) $txt .= 'domain=' . $one($auth['domain']) . "\n";
    @file_put_contents(BB_CREDS, $txt);
    @chmod(BB_CREDS, 0600);
}

/* Build the -o option string for mount.cifs from a negotiated profile + auth. */
function bb_mount_opts(array $profile, array $auth): string {
    $o = ['uid=0', 'gid=0', 'file_mode=0644', 'dir_mode=0755', 'nounix',
          'vers=' . $profile['vers'], 'sec=' . $profile['sec'],
          // cache=none: push every write straight to the remote, no client write-back
          // cache — so the pre-crash tail is already off-box when a crash hits.
          'cache=none'];
    if ($auth['mode'] === 'guest') $o[] = 'guest';
    else                           $o[] = 'credentials=' . BB_CREDS;
    if (!empty($auth['domain']))   $o[] = 'domain=' . bb_clean($auth['domain']);
    // soft so a dropped peer can't wedge logging in uninterruptible-sleep.
    $o[] = 'soft'; $o[] = 'noserverino';
    return implode(',', $o);
}

/**
 * Mount //host/share at BB_MOUNT and write a probe file. Returns ok + detail.
 * This is the wizard's "Test" button: proves auth AND write permission before saving.
 */
function bb_mount_and_test(string $host, string $share, array $profile, array $auth): array {
    @mkdir(BB_MOUNT, 0755, true);
    bb_run('/sbin/umount ' . bb_q(BB_MOUNT));              // ensure clean slate
    bb_write_creds($auth);
    $src  = '//' . bb_clean($host) . '/' . bb_clean($share);
    $cmd  = '/sbin/mount -t cifs ' . bb_q($src) . ' ' . bb_q(BB_MOUNT)
          . ' -o ' . bb_q(bb_mount_opts($profile, $auth));
    $rc = 0; $out = bb_run($cmd, $rc);
    if ($rc !== 0) {
        return ['ok' => false, 'stage' => 'mount', 'error' => bb_explain_smb_error($out), 'raw' => $out];
    }
    $probe = BB_MOUNT . '/.blackbox-write-test';
    $ok    = @file_put_contents($probe, "black box write test " . date('c') . "\n") !== false;
    @unlink($probe);
    if (!$ok) {
        return ['ok' => false, 'stage' => 'write',
                'error' => 'Mounted, but could not WRITE to the share. On the remote machine give this user Read/Write (not just Read) permission on the shared folder.',
                'raw' => ''];
    }
    return ['ok' => true, 'stage' => 'done', 'error' => '', 'raw' => $out];
}

/* ---- rsyslog dual-write ------------------------------------------------- */

/**
 * Write the rsyslog drop-in that mirrors EVERY message to a file on the mounted share,
 * on top of unRAID's existing flash mirror (which we never touch). Uses an async queue
 * so a slow/absent share never blocks the logging pipeline.
 */
function bb_write_rsyslog(string $serverName): bool {
    $name = preg_replace('/[^\w\-]/', '', $serverName ?: 'tower');
    $file = BB_MOUNT . '/' . $name . '-syslog.log';
    $conf = <<<CONF
# Black Box — live off-box syslog mirror (managed file; edits here are overwritten).
# The queue settings sit INSIDE action(): rsyslog ignores legacy \$ActionQueue... lines
# for action() objects and applies them to the next legacy action instead.
# In-memory queue of its own, so a slow or hung share only holds up this action;
# when it is full, new lines for the share are dropped at once (timeoutEnqueue 0)
# instead of holding up the main queue, /var/log/syslog and the flash mirror.
*.* action(type="omfile" file="$file"
           flushOnTXEnd="on" asyncWriting="off"
           queue.type="LinkedList" queue.size="20000"
           queue.dequeueBatchSize="1" queue.timeoutEnqueue="0"
           queue.timeoutShutdown="1000" queue.timeoutActionCompletion="1000"
           action.resumeRetryCount="-1" action.resumeInterval="5")
CONF;
    $ok = @file_put_contents(BB_RSYSLOG, $conf . "\n") !== false;
    bb_run('/etc/rc.d/rc.rsyslogd restart');   // pick up the drop-in
    return $ok;
}

function bb_remove_rsyslog(): void {
    @unlink(BB_RSYSLOG);
    bb_run('/etc/rc.d/rc.rsyslogd restart');
}

/**
 * Seed the off-box log with the in-RAM syslog that predates our live stream, so the
 * off-box file matches Tools > System Log (boot sequence included) instead of only
 * showing messages since rsyslog last (re)started. Appends just the part of
 * /var/log/syslog not already at the tail of the off-box file, so nothing is
 * duplicated: on a fresh enable it copies the whole buffer; on a new boot the old
 * tail won't match so the whole new-boot buffer is added; mid-session only the gap.
 * Call this BEFORE bb_write_rsyslog().
 */
function bb_seed_offbox(string $serverName): void {
    if (!bb_is_mounted()) return;
    $src = '/var/log/syslog';
    if (!is_file($src)) return;
    $name  = preg_replace('/[^\w\-]/', '', $serverName ?: 'tower');
    $file  = BB_MOUNT . '/' . $name . '-syslog.log';
    $lines = @file($src, FILE_IGNORE_NEW_LINES);
    if (!$lines) return;
    $start = 0;
    if (is_file($file) && @filesize($file) > 0) {
        $last = rtrim((string)bb_run('/usr/bin/tail -n 1 ' . bb_q($file)), "\r\n");
        if ($last !== '') {
            for ($i = count($lines) - 1; $i >= 0; $i--) {
                if ($lines[$i] === $last) { $start = $i + 1; break; }
            }
        }
    }
    if ($start < count($lines)) {
        @file_put_contents($file, implode("\n", array_slice($lines, $start)) . "\n", FILE_APPEND);
    }
}

/* ---- retention: keep the off-box folder from growing unbounded ----------- */

/**
 * Size-cap the live off-box log. We drop a logrotate config into /etc/logrotate.d
 * (which unRAID's own daily logrotate cron already includes), so no extra cron is
 * needed. copytruncate keeps rsyslog's open file descriptor valid over cifs
 * (logrotate copies then truncates in place rather than renaming the inode).
 * Footprint cap: ~25M live + 5 compressed rotations.
 */
function bb_write_logrotate(string $serverName): void {
    $name = preg_replace('/[^\w\-]/', '', $serverName ?: 'tower');
    $file = BB_MOUNT . '/' . $name . '-syslog.log';
    $conf = <<<CONF
$file {
    size 25M
    rotate 5
    compress
    delaycompress
    copytruncate
    missingok
    notifempty
}
CONF;
    @file_put_contents(BB_LOGROTATE, $conf . "\n");
}

function bb_remove_logrotate(): void { @unlink(BB_LOGROTATE); }

/* Keep only the newest $keep files matching $glob (by mtime); delete the rest. */
function bb_prune_old(string $glob, int $keep): void {
    $files = glob($glob);
    if (!$files || count($files) <= $keep) return;
    usort($files, fn($a, $b) => @filemtime($b) <=> @filemtime($a));   // newest first
    foreach (array_slice($files, $keep) as $f) @unlink($f);
}

/**
 * Mirror unRAID's diagnostics bundles off-box. A diagnostics zip is the full
 * crash snapshot (SMART reports, dmesg, config, hardware inventory) — a superset
 * of the live syslog — and unRAID auto-saves one to /boot/logs on an unclean boot.
 * We copy any not already on the share (so this boot's crash zip lands off-box,
 * surviving even a flash wipe), then cap how many we keep.
 */
function bb_sync_diagnostics(int $keep = BB_KEEP_DIAG): void {
    if (!bb_is_mounted()) return;
    foreach (glob('/boot/logs/*diagnostics*.zip') ?: [] as $z) {
        $dest = BB_MOUNT . '/' . basename($z);
        if (!is_file($dest)) { @copy($z, $dest); @touch($dest, @filemtime($z) ?: time()); }
    }
    bb_prune_old(BB_MOUNT . '/*diagnostics*.zip', $keep);   // newest by original mtime
}

/* ---- flash (USB boot device) backup ------------------------------------- */

/**
 * Mirror the whole unRAID flash (/boot) off-box as a single .zip, so a dead USB
 * can be rebuilt in Windows: unzip onto a FAT32 stick and run make_bootable.bat.
 *
 * This image is INTENTIONALLY NOT sanitized (user's explicit choice for a home
 * LAN): it contains config/, which includes the license .key, the SMB creds this
 * plugin uses, and any VPN/SSH keys. Anything on the share is readable by the LAN.
 * The page says so, and the admin can turn the backup off (config "flashBackup":
 * false, see bb_flash_enabled); off means no cron, no backup at boot or on apply.
 * The ONLY things excluded are dead weight, never secrets:
 *   - previous/   the previous unRAID version's OS files (useless for a rebuild)
 *   - logs/       diagnostics we already mirror separately; not needed to boot
 *   - *.REC, System Volume Information/  filesystem/Windows junk
 * Plugin package caches under config/plugins are KEPT, so an offline rebuild can
 * reinstall plugins without internet.
 *
 * zip streams straight onto the share (no multi-GB RAM/temp copy); we write to a
 * .part file and rename on success so a partial archive never looks complete.
 * Returns the saved path, or null if nothing was written.
 */
function bb_backup_flash(string $serverName, int $keep = BB_KEEP_FLASH): ?string {
    if (!bb_is_mounted() || !is_dir('/boot')) return null;
    $name  = preg_replace('/[^\w\-]/', '', $serverName ?: 'tower');
    $dest  = BB_MOUNT . '/' . $name . '-flash-' . date('Ymd-Hi') . '.zip';
    $part  = $dest . '.part';
    @unlink($part);
    $cmd = 'cd /boot && /usr/bin/zip -r -q -X ' . bb_q($part) . ' . '
         . '-x "previous/*" "previous" "logs/*" "System Volume Information/*" "*.REC"';
    $rc = 0; bb_run($cmd, $rc);                       // rc 0 = ok; 12 = nothing to add
    if (!is_file($part) || @filesize($part) < 1048576) { @unlink($part); return null; }
    if (!@rename($part, $dest)) { @copy($part, $dest); @unlink($part); }
    bb_write_flash_readme($name);
    bb_prune_old(BB_MOUNT . '/' . $name . '-flash-*.zip', $keep);
    return is_file($dest) ? $dest : null;
}

/* The flash backup is on unless the admin turned it off (a config without the key → on,
   so existing installs keep their backups). */
function bb_flash_enabled(?array $cfg = null): bool {
    $cfg = $cfg ?? bb_load();
    return ($cfg['flashBackup'] ?? true) !== false;
}

/* Install or remove the flash-backup cron to match the setting. */
function bb_sync_flash_cron(?array $cfg = null): void {
    if (bb_flash_enabled($cfg)) bb_write_flash_cron(); else bb_remove_flash_cron();
}

/* Run a flash backup only if the newest one is missing or older than BB_FLASH_MAXAGE. */
function bb_backup_flash_if_due(string $serverName): ?string {
    if (!bb_is_mounted() || !bb_flash_enabled()) return null;
    $name = preg_replace('/[^\w\-]/', '', $serverName ?: 'tower');
    $newest = 0;
    foreach (glob(BB_MOUNT . '/' . $name . '-flash-*.zip') ?: [] as $f) {
        $newest = max($newest, @filemtime($f) ?: 0);
    }
    if ($newest && (time() - $newest) < BB_FLASH_MAXAGE) return null;   // fresh enough
    return bb_backup_flash($serverName);
}

/**
 * Spawn a flash-backup in the background. A full flash zip over cifs (cache=none)
 * can take minutes, so boot/apply must not block on it. $fn is a bb_* function
 * name that takes the server string; the server is read from config in the child.
 */
function bb_flash_async(string $fn = 'bb_backup_flash_if_due'): void {
    if (!preg_match('/^bb_backup_flash(_if_due)?$/', $fn)) return;      // allow-list
    if (!bb_flash_enabled()) return;                                     // turned off on the page
    $code = 'require "/usr/local/emhttp/plugins/blackbox/bb-lib.php"; '
          . '$c=bb_load(); ' . $fn . '($c["server"]??"tower");';
    bb_run('nohup /usr/bin/php -r ' . bb_q($code) . ' >/dev/null 2>&1 &');
}

/* Drop the cron.daily trigger (checks staleness, so it effectively runs ~weekly).
   /etc is RAM, so boot.php recreates this each boot. */
function bb_write_flash_cron(): void {
    $s = <<<'SH'
#!/bin/bash
# Black Box — off-box flash backup (managed; recreated each boot). Backs up only
# when the newest off-box flash zip is older than ~a week (see BB_FLASH_MAXAGE).
/usr/bin/php -r 'require "/usr/local/emhttp/plugins/blackbox/bb-lib.php"; $c=bb_load(); bb_backup_flash_if_due($c["server"]??"tower");' >/dev/null 2>&1
SH;
    @file_put_contents(BB_FLASHCRON, $s . "\n");
    @chmod(BB_FLASHCRON, 0755);
}

function bb_remove_flash_cron(): void { @unlink(BB_FLASHCRON); }

/* Newest off-box flash backup: ['when'=>unix ts (0 if none), 'size'=>bytes]. */
function bb_flash_last(string $serverName): array {
    $name = preg_replace('/[^\w\-]/', '', $serverName ?: 'tower');
    $when = 0; $size = 0;
    if (bb_is_mounted()) {
        foreach (glob(BB_MOUNT . '/' . $name . '-flash-*.zip') ?: [] as $f) {
            $m = @filemtime($f) ?: 0;
            if ($m > $when) { $when = $m; $size = (int)@filesize($f); }
        }
    }
    return ['when' => $when, 'size' => $size];
}

/* Write the plain-text rebuild guide next to the flash zips on the share. */
function bb_write_flash_readme(string $name): void {
    if (!bb_is_mounted()) return;
    $ver = 'unknown';
    if (is_file('/etc/unraid-version')) {
        $v = @parse_ini_file('/etc/unraid-version');
        if (!empty($v['version'])) $ver = $v['version'];
    }
    $when = date('Y-m-d H:i');
    $txt = <<<TXT
BLACK BOX — unRAID FLASH (USB) REBUILD GUIDE
============================================
Server : $name
unRAID : $ver   (this is the version the backup was taken from)
Backed : $when

WHAT THIS IS
------------
"$name-flash-YYYYMMDD-HHMM.zip" is a full copy of this server's unRAID USB boot
drive (/boot). With it you can rebuild the boot stick in Windows if the USB dies.
It is a COMPLETE image (it includes your config/ with the license key and saved
passwords), minus only dead weight: the previous unRAID version, the logs/ folder
(diagnostics are mirrored separately as *-diagnostics-*.zip), and filesystem junk.

ONE THING YOU MUST KNOW FIRST
-----------------------------
The unRAID license is locked to the USB stick's hardware GUID. A NEW stick has a
NEW GUID, so copying the key file alone will NOT license it. After rebuilding you
do a free, one-click KEY TRANSFER to move your license to the new stick:
  unRAID GUI -> Tools -> Registration -> "Replace Key" / key management,
  or sign in at https://unraid.net (Connect / My Servers) and transfer the key.
Your config/ folder is what makes the new stick "your server" (array slot
assignments, shares, Docker/VM configs) — that is restored by this backup.

REBUILD IN WINDOWS (self-contained — recommended)
-------------------------------------------------
1. Get a good-quality USB stick (name brand, 32 GB or less works best; cheap
   no-name sticks often share GUIDs and fail licensing).
2. Format it FAT32, and set its volume label to:  UNRAID
3. Extract the ENTIRE contents of the newest "$name-flash-*.zip" to the ROOT of
   the stick (you should see EFI, bzimage, bzroot, config, make_bootable.bat, etc.
   directly on the stick — not inside a sub-folder).
4. Right-click "make_bootable.bat" -> Run as administrator. This installs the
   bootloader. (If Windows guards it, that's fine — it just makes the stick
   bootable.)
5. Safely eject. Put it in the server and boot from USB.
6. The server comes up unlicensed/Trial at first -> do the KEY TRANSFER above.
7. BEFORE starting the array, confirm the disk assignments look right (they are
   restored from config/super.dat). Then start the array as normal.

ALTERNATIVE (fresh OS + your config)
------------------------------------
If step 4 won't cooperate, use the official "unRAID USB Creator" for Windows to
write unRAID $ver to the stick, then copy the "config" folder out of the zip over
the stick's "config" folder, and continue from step 5.

Keep this stick (or this backup) somewhere safe. Questions: the unRAID forum and
docs at https://docs.unraid.net cover USB replacement in detail.
TXT;
    // Windows-friendly line endings for Notepad.
    @file_put_contents(BB_MOUNT . '/' . $name . '-FLASH-REBUILD-README.txt',
                       str_replace("\n", "\r\n", $txt) . "\r\n");
}

/* Orderly halt/reboot with the array STOPPED fires no emhttp event, so event/stopping_svcs
 * never runs and the next boot would report a crash. unRAID runs rc.local_shutdown from
 * rc.0/rc.6 on every orderly halt/reboot, array started or not. /etc is RAM, so the line is
 * re-added on every boot; the tag keeps it from being added twice. */
function bb_install_shutdown_hook(): void {
    $rc = @file_get_contents(BB_SHUTDOWN_RC);
    if ($rc === false || strpos($rc, '# blackbox-clean-marker') !== false) return;
    $add = "\n# blackbox-clean-marker: orderly halt/reboot (array started or not)\n"
         . '[ -d ' . BB_BASE . ' ] && date -Iseconds > ' . BB_LOGMARK . "\n";
    @file_put_contents(BB_SHUTDOWN_RC, rtrim($rc, "\n") . "\n" . $add);
}

/* ---- status ------------------------------------------------------------- */

function bb_is_mounted(): bool {
    return strpos(bb_run('/bin/mount'), ' ' . BB_MOUNT . ' ') !== false;
}

/**
 * Migrate off the old /mnt/blackbox location. Earlier versions mounted the share
 * under /mnt, which puts a foreign cifs mount inside unRAID's array namespace: it
 * can surface alongside real shares and, if the remote goes away, block a clean
 * array stop — ironically causing the kind of unclean shutdown this plugin exists
 * to capture. We now mount under BB_MOUNT (outside /mnt). Tear down any leftover
 * legacy mount and remove its empty mountpoint. Lazy umount so a stale/hung remote
 * can't wedge us; safe to call on every boot and on remove.
 */
/* Seconds since boot. Lets boot.php tell a real boot-time run (low uptime) from a
 * mid-session plugin reinstall/upgrade (high uptime). Unknown → large, so we never
 * cry "crash" on a manual install. */
function bb_uptime(): float {
    $u = @file_get_contents('/proc/uptime');
    return ($u !== false && $u !== '') ? (float)strtok($u, ' ') : PHP_FLOAT_MAX;
}

function bb_cleanup_legacy_mount(): void {
    if (strpos(bb_run('/bin/mount'), ' ' . BB_MOUNT_LEGACY . ' ') !== false) {
        bb_run('/sbin/umount '  . bb_q(BB_MOUNT_LEGACY) . ' 2>/dev/null');
        bb_run('/sbin/umount -l ' . bb_q(BB_MOUNT_LEGACY) . ' 2>/dev/null'); // lazy fallback if busy
    }
    @rmdir(BB_MOUNT_LEGACY);   // only succeeds when empty (i.e. unmounted)
}

/* A compact runtime status blob for the live tab. */
function bb_status(): array {
    $cfg = bb_load();
    $name   = preg_replace('/[^\w\-]/', '', $cfg['server'] ?? 'tower');
    $remote = BB_MOUNT . '/' . $name . '-syslog.log';
    $mounted = bb_is_mounted();
    $bytes   = ($mounted && is_file($remote)) ? (int)@filesize($remote) : 0;
    $tail    = ($mounted && is_file($remote)) ? bb_tail($remote, 12) : [];
    return [
        'configured' => file_exists(BB_CONF),
        'host'       => $cfg['host'] ?? '',
        'share'      => $cfg['share'] ?? '',
        'user'       => $cfg['user'] ?? '',      // Windows/SMB account the mount authenticates as
        'mode'       => $cfg['mode'] ?? '',       // 'user' or 'guest'
        'os'         => $cfg['os'] ?? '',
        'mounted'    => $mounted,
        'remoteFile' => $remote,
        'bytes'      => $bytes,
        'tail'       => $tail,
        'profile'    => $cfg['profile']['label'] ?? '',
        'lastCrash'  => bb_last_crash(),
        'flash'      => bb_flash_last($cfg['server'] ?? 'tower'),
        'flashOn'    => bb_flash_enabled($cfg),
    ];
}

/* The most recent crash diagnosis written by boot.php, or null. */
function bb_last_crash(): ?array {
    $f = BB_BASE . '/last-crash.json';
    if (!is_file($f)) return null;
    return json_decode(@file_get_contents($f), true) ?: null;
}

/**
 * Pattern-match the tail of a syslog for a probable crash cause.
 * Signatures are ordered most-specific first; the first hit wins.
 * The headline set is drawn from the user's own Nov-2026 Tower crash
 * (NVMe dropped off the bus -> XFS shutdown -> abrupt power loss) plus
 * the usual unRAID killers. Returns ['cause','detail','evidence'] or null.
 */
function bb_diagnose(array $lines): ?array {
    // Each rule is matched per line, and only against kernel lines (" kernel: "), so
    // daemon chatter that merely mentions a word (autotweak "Set nvme4 APST ... Timeout",
    // rc.mcelog "MCElog daemon... Started", emhttpd "shcmd ... shutdown") is not
    // taken for a fault.
    $k = ' kernel: ';
    $sig = [
        ['/ kernel: .*(nvme\S*: .*(timeout|controller is down|not ready|resetting|reset controller|request disconnect|frozen state|failure state|removing)|i\/o error,? dev nvme|aer: .*(subordinate device reset failed|device recovery failed|uncorrectable \(fatal\)))/',
         'NVMe / PCIe device fault',
         'An NVMe drive or its PCIe link stopped responding (controller reset, link failure or I/O timeout). Check the slot, power and the drive; on a pool the other members may keep the data available.'],
        ['/ kernel: .*xfs \([^)]*\): .*(corruption|shut ?down|metadata i\/o error|log i\/o error)/',
         'Filesystem forced offline',
         'XFS took the filesystem offline after I/O errors — usually a symptom of the drive or controller below it failing, not the cause.'],
        ['/ kernel: .*(ata\d+(\.\d+)?: .*(hard resetting link|failed command|frozen|link is slow)|md: disk\d+ (read|write) error)/',
         'SATA link / drive error',
         'A SATA link kept resetting or a command failed — suspect that drive, its cable, or a backplane/HBA port.'],
        ['/( kernel: .*(mce: \[hardware error\]|machine check|thermal event|temperature above threshold)|mcelog: .*hardware event)/',
         'CPU / hardware (MCE) or thermal event',
         'The CPU reported a machine-check or thermal event — check cooling and seating; recurring MCEs point at CPU/VRM/RAM.'],
        ['/ kernel: .*(squashfs error|fat-fs \([^)]*\): .*(error|bread))/',
         'Boot flash (USB) read errors',
         'The kernel could not read the USB boot flash (squashfs/FAT read errors), typical when the stick drops off USB. The server then fails slowly; check the stick and use a USB 2/3 port without a hub.'],
        ['/ kernel: (out of memory: killed process|kernel panic - not syncing: (system is deadlocked on memory|out of memory))/',
         'Out of memory',
         'The kernel OOM-killer ran for the whole host — RAM ran out. Check Docker/VM memory limits and recent additions.'],
        ['/ kernel: .*(btrfs (error|critical)|btrfs: error|ext4-fs error|forced readonly)/',
         'Pool/filesystem error',
         'A btrfs/ext4 pool reported errors and may have gone read-only — scrub the pool and check the member drives.'],
        ['/ kernel: memory cgroup out of memory: killed process/',
         'Container memory limit reached',
         'A container hit its own memory limit and the kernel killed a process inside it. The host itself had memory, so this alone does not explain a crash.'],
    ];
    foreach ($sig as [$re, $cause, $detail]) {
        $ev = [];
        foreach (array_reverse($lines) as $l) {
            if ($l !== '' && (strpos($l, $k) !== false || stripos($l, 'mcelog:') !== false)) {
                if (preg_match($re, strtolower($l))) { $ev[] = $l; if (count($ev) >= 3) break; }
            }
        }
        if ($ev) return ['cause' => $cause, 'detail' => $detail, 'evidence' => array_reverse($ev)];
    }
    return null;
}

function bb_tail(string $file, int $n): array {
    $out = bb_run('/usr/bin/tail -n ' . (int)$n . ' ' . bb_q($file));
    return $out === '' ? [] : preg_split('/\R/', $out);
}

/* ---- config persistence (never store the password in config.json) ------- */

function bb_load(): array {
    if (!file_exists(BB_CONF)) return [];
    return json_decode(@file_get_contents(BB_CONF), true) ?: [];
}

function bb_save(array $cfg): bool {
    unset($cfg['pass']);                      // password lives only in BB_CREDS (0600)
    @mkdir(BB_BASE, 0755, true);
    return @file_put_contents(BB_CONF, json_encode($cfg, JSON_PRETTY_PRINT)) !== false;
}

/* ---- native notification ------------------------------------------------ */

function bb_notify(string $subj, string $desc, string $sev = 'warning'): void {
    if (!is_file(BB_NOTIFY)) return;
    bb_run(BB_NOTIFY . ' -e ' . bb_q('Black Box')
         . ' -s ' . bb_q($subj) . ' -d ' . bb_q($desc)
         . ' -i ' . bb_q($sev) . ' -l ' . bb_q('/Settings/BlackBox'));
}
