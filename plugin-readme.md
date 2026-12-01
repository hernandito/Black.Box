**Black Box** — an off-box flight recorder for unRAID.

Live-streams every syslog line to another computer on your LAN (Windows, macOS or Linux) over a plain SMB share — no agent on the other machine — so a hard crash can't erase the lines that explain *why*. On the next boot it flags an unclean shutdown, preserves the pre-crash log, and pattern-matches a probable cause. It also mirrors your diagnostics bundles and backs up the whole USB boot drive off-box, with a rebuild guide. Set it up from **Settings → Utilities → Black Box**.
