# Black Box — authentication test plan

The one real unknown is **how unRAID authenticates to the remote machine's SMB
share**. Windows, macOS and Linux each negotiate SMB differently (protocol
version, security mode, guest-vs-user). This doc is the hands-on plan to run on
Tower once it's back up, to find the combination that works and bake it into the
wizard. Do these on the unRAID console (or SSH `root@192.168.0.201`).

The code already walks a matrix automatically (`bb_smb_profiles()` in
`bb-lib.php`): SMB3→SMB2.1→SMB3+NTLMv2→SMB1. These manual steps confirm *which*
rung actually wins so we can make it the default and shorten the wizard.

---

## 0. Prereqs on the Windows box (your case: no login password)

Your Windows account has **no password**. Modern Windows refuses guest/empty-
password SMB by default, so the first thing to learn is whether that's true here.

- Make a folder, e.g. `C:\unraid-logs`, and share it (Properties → Sharing →
  Share → add your user → **Read/Write**).
- Note the share name (last path segment of `\\PC\unraid-logs`).

Two ways to make auth work if empty-password is refused (we'll test which you need):
- **(A) Set a password** on the Windows account (simplest, most reliable), or
- **(B) Re-enable insecure guest** (not recommended, but good to know it's the cause):
  `gpedit` → Computer Config → Admin Templates → Network → Lanman Workstation →
  *Enable insecure guest logons* = Enabled. We will NOT ship this; we'll detect
  the refusal and recommend (A).

---

## 1. Can we even see the shares? (`smbclient -L`)

From the unRAID shell, try guest first, then user:

```
# guest / no password
smbclient -L //192.168.0.72 -N

# with a user account (prompts for password)
smbclient -L //192.168.0.72 -U yourusername
```

What to record:
- **Works, lists `unraid-logs`** → note whether it was `-N` or `-U`. That decides
  the wizard default (guest vs user).
- `NT_STATUS_LOGON_FAILURE` → wrong user/pass.
- `NT_STATUS_ACCOUNT_RESTRICTION` / guest disabled → empty-password is blocked →
  you need a Windows password (path A). **This is the most likely result.**
- `protocol negotiation failed` → add `-m SMB3` / `-m SMB2` and retry to find the
  dialect the peer speaks.

## 2. Which SMB dialect? (feeds `vers=` for the mount)

```
smbclient -L //192.168.0.72 -U you -m SMB3
smbclient -L //192.168.0.72 -U you -m SMB2
```
Note the highest one that connects. Windows 10/11 and macOS want SMB3; only old
NAS need SMB1. Whatever wins here is the `vers=` the mount should pin.

## 3. Mount + WRITE test (the real gate)

Listing shares ≠ being able to write the log. Prove the write:

```
mkdir -p /var/lib/blackbox
# user account:
mount -t cifs //192.168.0.72/unraid-logs /var/lib/blackbox \
  -o username=you,password=PASS,vers=3.0,uid=0,gid=0,file_mode=0644,dir_mode=0755,soft
echo "black box write test $(date)" > /var/lib/blackbox/.bbtest && cat /var/lib/blackbox/.bbtest && rm /var/lib/blackbox/.bbtest
umount /var/lib/blackbox
```
- Mount fails → read the error; map it against `bb_explain_smb_error()`.
- Mount OK but `Permission denied` on write → the share is Read-only for this user
  → fix the share's permission to Read/Write on the Windows side.
- Write OK → **this exact `-o` string is what the wizard should save.** Record
  `vers=` and whether `sec=` had to be set (`sec=ntlmssp` default; some need `ntlmv2`).

Guest variant to try (expect it to fail on default Win11):
```
mount -t cifs //192.168.0.72/unraid-logs /var/lib/blackbox -o guest,vers=3.0,soft
```

## 4. Does rsyslog actually write to the mount?

With the share mounted, drop the action config and restart rsyslog:
```
php /usr/local/emhttp/plugins/blackbox/boot.php      # or let the wizard Apply do it
logger "black box test line"
tail -n 5 /var/lib/blackbox/tower-syslog.log             # should show the test line
```
Watch for: does unRAID's `rc.rsyslogd restart` keep our `/etc/rsyslog.d/blackbox.conf`
drop-in, or does it regenerate `rsyslog.conf` and ignore `/etc/rsyslog.d/`? If the
drop-in is ignored, we switch to appending our action into unRAID's own
`/etc/rsyslog.conf` via a managed block instead. **Confirm this on hardware.**

## 5. Survive-the-reboot test (the whole point)

1. Confirm lines are landing in the remote file.
2. `reboot` unRAID normally → `event/stopping_svcs` should write
   `/boot/config/plugins/blackbox/last-clean-shutdown`.
3. After boot: the remote log should still exist AND resume. `last-crash.json`
   should NOT appear (clean shutdown consumed the marker).
4. Simulate a crash: pull power (or `echo c > /proc/sysrq-trigger`). On next boot,
   `last-crash.json` should appear with a diagnosed cause and a
   `tower-precrash-*.log` preserved on the share, plus a native notification.

---

## What to bring back here after testing

Jot these down and we fold them into the wizard as the defaults:
1. Guest or user? (expected: **user**, because of the no-password block)
2. Winning `vers=` (expected: `3.0`) and any `sec=` needed.
3. Did the share need Read/**Write** set explicitly? (expected: yes)
4. Did rsyslog honor `/etc/rsyslog.d/blackbox.conf`? (if not → managed-block plan)
5. Did a clean reboot keep + resume the log, and did a simulated crash produce a
   preserved pre-crash log + diagnosis?

Everything above maps 1:1 to functions in `bb-lib.php`, so whatever we learn, the
change is small and local.
