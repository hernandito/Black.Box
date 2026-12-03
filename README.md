<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="branding/full%20logo-dark.png">
    <img src="branding/full%20logo-lite.png" alt="Black Box" width="440">
  </picture>
</p>

<p align="center">
  <b>An off-box flight recorder for unRAID.</b><br>
  Live-streams every syslog line to another computer on your LAN, so a hard crash can't erase the lines that explain&nbsp;why.
</p>

<p align="center">
  <img alt="unRAID 6.12+" src="https://img.shields.io/badge/unRAID-6.12%2B-f15a2c">
  <img alt="Proven on hardware" src="https://img.shields.io/badge/status-proven%20on%20hardware-2ea043">
  <img alt="No client software" src="https://img.shields.io/badge/remote%20agent-none-555">
  <img alt="License MIT" src="https://img.shields.io/badge/license-MIT-blue">
</p>

<p align="center">
  <a href="https://www.buymeacoffee.com/hernandito" target="_blank"><img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" alt="Buy Me a Coffee" width="122" height="34"></a>
</p>

---

## The problem

unRAID's live syslog lives in **RAM**. When the server reboots — or crashes — it's gone. The built-in "mirror to flash" option helps, but it's bare, and in a real crash the last writes can still be sitting in a buffer that never reaches the flash drive. So the lines that would tell you *why* the box went down are exactly the lines you lose.

## What Black Box does

Black Box leaves your flash mirror working **exactly as it does today**, and *also* mounts a shared folder on another computer on your LAN — Windows, macOS, or Linux — and has rsyslog write every log line straight onto it, **live**. There is **no agent to install** on that other machine; it's a plain SMB file share.

Every line is flushed off-box immediately (no async write buffer, `cifs cache=none`), so even a hard power loss leaves the pre-crash tail already safe on the other machine.

On the **next boot**, Black Box:

- detects whether the last shutdown was clean or not,
- preserves the compressed pre-crash log off-box,
- pattern-matches a **probable cause** (NVMe drop off the bus, SATA link reset, XFS shutdown, OOM-killer, MCE / thermal…),
- mirrors unRAID's own **diagnostics bundle** off-box too, and
- **notifies you** through unRAID's own alert agents (web, email, Discord, whatever you already use).

<p align="center">
  <img src="screenshots/live-status.png" alt="Black Box live status" width="820">
</p>

## How it works

```
 syslog ──▶ flash mirror (unchanged, unRAID native)
        │
        └──▶ off-box SMB share  ──▶  live log file (flushed per line)
                                 ├─▶ preserved pre-crash log  (on boot)
                                 ├─▶ crash diagnosis + cause  (on boot)
                                 ├─▶ mirrored diagnostics .zip (newest 10)
                                 └─▶ full USB boot-drive backup + rebuild guide (newest 2)
```

- **No remote agent.** unRAID mounts the remote shared folder; rsyslog writes the log file onto it. A slow or missing share never stalls logging.
- **Bounded storage.** The off-box log is size-capped by logrotate (25 MB × 5, compressed); pre-crash logs and diagnostics bundles are compressed and pruned. The share folder can't grow without limit.
- **Full history.** When streaming starts, the off-box log is seeded with the in-RAM syslog, so it matches **Tools → System Log** (boot sequence included) — not just the lines since you enabled it.

## Setup — a 4-step wizard

**Settings → Utilities → Black Box.** Pick your OS and the wizard walks you through sharing a folder on that machine, scanning for it, and testing the connection before it goes live.

<p align="center">
  <img src="screenshots/wizard-os.png" alt="Black Box setup wizard — pick your OS" width="820">
</p>

1. **Pick the OS** of the computer that will hold the logs.
2. Follow the **OS-specific mini-guide** to share a folder.
3. Enter the host + credentials and **scan for shares**.
4. **Write-test**, then go live.

The wizard negotiates the SMB dialect and security mode for you, and when a machine refuses guest logins (Windows 10/11 do, by default) it says so plainly, so you know to use a real username + password rather than guessing at a generic "could not connect".

## Crash forensics

After an unclean shutdown, the **Live** tab surfaces a crash card: when it happened, the preserved off-box log, and a best-effort cause with the matching evidence lines pulled straight from the log. unRAID fires a native notification at the same time.

## Flash (USB) backup & rebuild

unRAID boots from a USB flash drive — lose it and you lose your configuration **and** your license key. So Black Box also zips the **entire boot drive** to the same off-box share: once when you first connect, then roughly weekly, keeping the newest 2. Beside the zip it drops a plain-text **rebuild guide** with step-by-step instructions to recreate a bootable stick on Windows if the original ever dies.

It's a complete image by design — it includes the `config/` folder (disk assignments, keys) — so treat that share folder as sensitively as the flash drive itself. The **Live** tab shows the age and size of the latest backup.

> **No setup needed.** This runs automatically once off-box logging is live; there's nothing to configure. (Recovering the license onto a *new* stick still needs unRAID's one-click key transfer — the rebuild guide walks you through it.)

## Install

Black Box is a standard unRAID plugin.

**Community Applications** (once listed): search **Black Box** → Install.

**Plugin URL** (now): **Plugins → Install Plugin**, paste:

```
https://raw.githubusercontent.com/hernandito/Black.Box/main/blackbox.plg
```

It installs offline-safe — every file is cached on the flash drive under `/boot/config/plugins/blackbox/<version>/`, so a boot needs no internet after the first install. Requires unRAID **6.12+**.

## Files

| File | Role |
|------|------|
| `bb-lib.php` | SMB discovery + auth negotiation, mount, rsyslog dual-write, logrotate, diagnostics mirror, flash (USB) backup, crash diagnosis, native notify |
| `BlackBox.php` | AJAX endpoints: scan / test / apply / status / remove |
| `boot.php` | boot-time: restore mount, seed + resume streaming, unclean-shutdown forensics |
| `event/stopping_svcs` | writes the clean-shutdown marker on an orderly reboot |
| `BlackBox.page` · `.css` · `.js` | the wizard + live status UI |
| `blackbox.plg` | the plugin manifest (Community Applications install) |
| `branding/` | logo + icon masters and exports |

## Status

**Proven on real hardware** — unRAID 7.4.1 + a Windows 11 SMB share. Live capture (full `*.*` facility/priority parity with Tools → System Log), boot-history seeding, diagnostics mirroring, bounded storage, clean-shutdown detection, and crash forensics have all been validated end-to-end, including a clean-reboot test and a simulated-crash test. See [TESTING.md](TESTING.md) for the hands-on plan.

## Maintainers

Cut every release with `./release.sh` — see [RELEASING.md](RELEASING.md). A hand-edited
plg + plain `git push` silently breaks updates (unpushed tag / CRLF MD5 mismatch);
the script handles the MD5s, tag, and push for you.

## License

[MIT](LICENSE) © 2026 hernandito
