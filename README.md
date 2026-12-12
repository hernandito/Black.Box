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
  <img alt="Community Applications" src="https://img.shields.io/badge/Community%20Applications-listed-d45e0b">
  <img alt="unRAID 6.12+" src="https://img.shields.io/badge/unRAID-6.12%2B-f15a2c">
  <img alt="Proven on hardware" src="https://img.shields.io/badge/status-proven%20on%20hardware-2ea043">
  <img alt="No client software" src="https://img.shields.io/badge/remote%20agent-none-555">
  <img alt="License MIT" src="https://img.shields.io/badge/license-MIT-blue">
</p>

<p align="center">
  <a href="https://www.buymeacoffee.com/hernandito" target="_blank"><img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" alt="Buy Me a Coffee" width="122" height="34"></a>
</p>

---

<p align="center">
  <img src="screenshots/live-status.png" alt="Black Box live status: streaming off-box, the destination share, and the live log" width="900">
</p>

## What it is

unRAID's live syslog lives in **RAM**. When the server reboots or crashes, it's gone. The built-in "mirror to flash" option helps, but in a real crash the last writes can still be sitting in a buffer that never reaches the flash drive. So the lines that would tell you *why* the box went down are exactly the lines you lose.

Black Box leaves your flash mirror working **exactly as it does today**, and *also* mounts a shared folder on another computer on your LAN (Windows, macOS or Linux) and writes every log line straight onto it, **live**. There is **no agent to install** on that other machine: it's a plain SMB file share. Every line is flushed off-box immediately, so even a hard power loss leaves the pre-crash tail already safe on the other machine.

**Support:** [GitHub issues](https://github.com/hernandito/Black.Box/issues)

## Features

- **Live off-box log.** Every syslog line is written to the share as it happens (no async write buffer, `cifs cache=none`), with full facility/priority parity with **Tools → System Log**.
- **Crash forensics on the next boot.** Black Box detects whether the last shutdown was clean. After an unclean one, the **Live** tab shows a crash card: when it happened, the preserved pre-crash log, and a best-effort **probable cause** (NVMe drop off the bus, SATA link reset, XFS shutdown, OOM-killer, MCE / thermal…) with the matching evidence lines pulled from the log.
- **Native alerts.** A crash is reported through unRAID's own notifications: web, email, Discord, whatever you already use.
- **Diagnostics off-box.** unRAID's diagnostics bundles (SMART, dmesg, config) are mirrored to the share, so they survive even a flash failure. The newest 10 are kept.
- **Flash (USB) backup and rebuild guide (optional, on by default).** The whole boot drive is zipped to the share when you first connect, then roughly weekly, keeping the newest 2. Beside it sits a plain-text guide to rebuild a bootable stick on Windows if the original dies. It's a complete image by design, so it **includes secrets**: your Unraid license key, the password Black Box uses for the share, any SSH or WireGuard keys, and other plugins' saved passwords. Anyone who can open the share can read it, so treat that share as carefully as the flash drive itself. Untick it during setup, or use **Turn off flash backup** on the Live tab; backups already on the share are left for you to delete.
- **Full history.** When streaming starts, the off-box log is seeded with the in-RAM syslog, so it matches **Tools → System Log**, boot sequence included, not just the lines since you enabled it.
- **Bounded storage.** The off-box log is size-capped by logrotate (25 MB × 5, compressed); pre-crash logs and diagnostics are compressed and pruned. The share can't grow without limit.
- **Clear connection errors.** Mount failures are explained in plain language (wrong password, share read-only, share not found, host unreachable, Windows refusing guest logins) instead of a generic "could not connect".

## Setup: a 4-step wizard

**Settings → Utilities → Black Box.** Pick your OS and the wizard walks you through sharing a folder on that machine, scanning for it, and testing the connection before it goes live.

<p align="center">
  <img src="screenshots/wizard-os.png" alt="Black Box setup wizard: pick the computer that will keep the logs" width="900">
</p>

1. **Pick the OS** of the computer that will hold the logs.
2. Follow the **OS-specific mini-guide** to share a folder.
3. Enter the host and credentials and **scan for shares**.
4. **Write-test**, then go live.

The wizard negotiates the SMB dialect and security mode for you.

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

- **No remote agent.** unRAID mounts the remote shared folder (at `/var/lib/blackbox`, outside the array's `/mnt`); rsyslog writes the log file onto it.
- **Never in the way.** A slow or missing share never stalls logging on the server, and the mount can't block a clean array stop.
- **Survives reboots.** unRAID reinstalls plugins at boot; Black Box then restores the mount, resumes streaming and runs the crash check.

## Install

Black Box is a standard unRAID plugin.

**Community Applications:** search **Black Box** → Install.

**Plugin URL:** **Plugins → Install Plugin**, paste:

```
https://raw.githubusercontent.com/hernandito/Black.Box/main/blackbox.plg
```

Then open **Settings → Utilities → Black Box** and follow the wizard. It installs offline-safe: every file is cached on the flash drive under `/boot/config/plugins/blackbox/<version>/`, so a boot needs no internet after the first install. Requires unRAID **6.12+**.

Your saved connection lives in `/boot/config/plugins/blackbox/` and survives reboots and upgrades. Removing the plugin stops streaming but keeps that saved connection, and never touches the logs already on the remote share.

## Files

| File | Role |
|------|------|
| `bb-lib.php` | SMB discovery + auth negotiation, mount, rsyslog dual-write, logrotate, diagnostics mirror, flash (USB) backup, crash diagnosis, native notify |
| `BlackBox.php` | AJAX endpoints: scan / test / apply / status / remove |
| `boot.php` | boot-time: restore mount, seed + resume streaming, unclean-shutdown forensics |
| `event/stopping_svcs` | writes the clean-shutdown marker on an orderly reboot |
| `BlackBox.page` · `.css` · `.js` | the wizard + live status UI |
| `blackbox.plg` | the plugin manifest: version, release notes, install steps |
| `.github/workflows/release.yml` | releases on every push: MD5s, version tag |
| `branding/` | logo and icon masters |

## Status

**Proven on real hardware**: unRAID + a Windows 11 SMB share. Live capture, boot-history seeding, diagnostics mirroring, bounded storage, clean-shutdown detection and crash forensics have all been validated end-to-end, including a clean-reboot test and a simulated-crash test. See [TESTING.md](TESTING.md) for the hands-on plan.

## Maintainers

Releasing is just: edit, bump the version and add release notes in `blackbox.plg`, push. GitHub's release workflow refreshes the MD5s and tags the version; pull once afterwards. See [RELEASING.md](RELEASING.md).

## Also by hernandito

[Plugin Deck](https://github.com/hernandito/plugin.deck) · [Script Deck](https://github.com/hernandito/script.deck) · [unCommander](https://github.com/hernandito/unCommander) · [Drive Placement](https://github.com/hernandito/Drive.Placement) · [Quick Favorites](https://github.com/hernandito/quick.favorites)

## License

[MIT](LICENSE) © 2026 hernandito
