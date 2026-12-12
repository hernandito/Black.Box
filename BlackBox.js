/* Black Box — wizard + live status renderer. No framework. */
(function () {
  "use strict";
  var boot = window.__bbBoot || {};
  var EP   = window.__bbEndpoint || "/plugins/blackbox/BlackBox.php";
  var app  = document.getElementById("bb-app");

  var OS = {
    win:   { nm: "Windows",      ico: "\u229E" },   // ⊞
    mac:   { nm: "macOS",        ico: "\uF8FF".normalize ? "\u2318" : "Mac" }, // ⌘
    linux: { nm: "Linux",        ico: "\u2399" }
  };
  // Real OS brand logos as inline SVG (offline-safe, no CDN). Monochrome via
  // currentColor so each follows the skin / selected-state color. Windows = the
  // 4-pane mark; Apple + Linux (Tux) paths from Simple Icons (MIT). These override
  // the placeholder glyphs in the literal above.
  OS.win.ico =
    '<svg viewBox="0 0 24 24" aria-hidden="true">' +
    '<rect x="1" y="1" width="9.8" height="9.8" rx="1.2" fill="currentColor"/>' +
    '<rect x="13.2" y="1" width="9.8" height="9.8" rx="1.2" fill="currentColor"/>' +
    '<rect x="1" y="13.2" width="9.8" height="9.8" rx="1.2" fill="currentColor"/>' +
    '<rect x="13.2" y="13.2" width="9.8" height="9.8" rx="1.2" fill="currentColor"/></svg>';
  OS.mac.ico =
    '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701"/></svg>';
  OS.linux.ico =
    '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12.504 0c-.155 0-.315.008-.48.021-4.226.333-3.105 4.807-3.17 6.298-.076 1.092-.3 1.953-1.05 3.02-.885 1.051-2.127 2.75-2.716 4.521-.278.832-.41 1.684-.287 2.489a.424.424 0 00-.11.135c-.26.268-.45.6-.663.839-.199.199-.485.267-.797.4-.313.136-.658.269-.864.68-.09.189-.136.394-.132.602 0 .199.027.4.055.536.058.399.116.728.04.97-.249.68-.28 1.145-.106 1.484.174.334.535.47.94.601.81.2 1.91.135 2.774.6.926.466 1.866.67 2.616.47.526-.116.97-.464 1.208-.946.587-.003 1.23-.269 2.26-.334.699-.058 1.574.267 2.577.2.025.134.063.198.114.333l.003.003c.391.778 1.113 1.132 1.884 1.071.771-.06 1.592-.536 2.257-1.306.631-.765 1.683-1.084 2.378-1.503.348-.199.629-.469.649-.853.023-.4-.2-.811-.714-1.376v-.097l-.003-.003c-.17-.2-.25-.535-.338-.926-.085-.401-.182-.786-.492-1.046h-.003c-.059-.054-.123-.067-.188-.135a.357.357 0 00-.19-.064c.431-1.278.264-2.55-.173-3.694-.533-1.41-1.465-2.638-2.175-3.483-.796-1.005-1.576-1.957-1.56-3.368.026-2.152.236-6.133-3.544-6.139zm.529 3.405h.013c.213 0 .396.062.584.198.19.135.33.332.438.533.105.259.158.459.166.724 0-.02.006-.04.006-.06v.105a.086.086 0 01-.004-.021l-.004-.024a1.807 1.807 0 01-.15.706.953.953 0 01-.213.335.71.71 0 00-.088-.042c-.104-.045-.198-.064-.284-.133a1.312 1.312 0 00-.22-.066c.05-.06.146-.133.183-.198.053-.128.082-.264.088-.402v-.02a1.21 1.21 0 00-.061-.4c-.045-.134-.101-.2-.183-.333-.084-.066-.167-.132-.267-.132h-.016c-.093 0-.176.03-.262.132a.8.8 0 00-.205.334 1.18 1.18 0 00-.09.4v.019c.002.089.008.179.02.267-.193-.067-.438-.135-.607-.202a1.635 1.635 0 01-.018-.2v-.02a1.772 1.772 0 01.15-.768c.082-.22.232-.406.43-.533a.985.985 0 01.594-.2zm-2.962.059h.036c.142 0 .27.048.399.135.146.129.264.288.344.465.09.199.14.4.153.667v.004c.007.134.006.2-.002.266v.08c-.03.007-.056.018-.083.024-.152.055-.274.135-.393.2.012-.09.013-.18.003-.267v-.015c-.012-.133-.04-.2-.082-.333a.613.613 0 00-.166-.267.248.248 0 00-.183-.064h-.021c-.071.006-.13.04-.186.132a.552.552 0 00-.12.27.944.944 0 00-.023.33v.015c.012.135.037.2.08.334.046.134.098.2.166.268.01.009.02.018.034.024-.07.057-.117.07-.176.136a.304.304 0 01-.131.068 2.62 2.62 0 01-.275-.402 1.772 1.772 0 01-.155-.667 1.759 1.759 0 01.08-.668 1.43 1.43 0 01.283-.535c.128-.133.26-.2.418-.2zm1.37 1.706c.332 0 .733.065 1.216.399.293.2.523.269 1.052.468h.003c.255.136.405.266.478.399v-.131a.571.571 0 01.016.47c-.123.31-.516.643-1.063.842v.002c-.268.135-.501.333-.775.465-.276.135-.588.292-1.012.267a1.139 1.139 0 01-.448-.067 3.566 3.566 0 01-.322-.198c-.195-.135-.363-.332-.612-.465v-.005h-.005c-.4-.246-.616-.512-.686-.71-.07-.268-.005-.47.193-.6.224-.135.38-.271.483-.336.104-.074.143-.102.176-.131h.002v-.003c.169-.202.436-.47.839-.601.139-.036.294-.065.466-.065zm2.8 2.142c.358 1.417 1.196 3.475 1.735 4.473.286.534.855 1.659 1.102 3.024.156-.005.33.018.513.064.646-1.671-.546-3.467-1.089-3.966-.22-.2-.232-.335-.123-.335.59.534 1.365 1.572 1.646 2.757.13.535.16 1.104.021 1.67.067.028.135.06.205.067 1.032.534 1.413.938 1.23 1.537v-.043c-.06-.003-.12 0-.18 0h-.016c.151-.467-.182-.825-1.065-1.224-.915-.4-1.646-.336-1.77.465-.008.043-.013.066-.018.135-.068.023-.139.053-.209.064-.43.268-.662.669-.793 1.187-.13.533-.17 1.156-.205 1.869v.003c-.02.334-.17.838-.319 1.35-1.5 1.072-3.58 1.538-5.348.334a2.645 2.645 0 00-.402-.533 1.45 1.45 0 00-.275-.333c.182 0 .338-.03.465-.067a.615.615 0 00.314-.334c.108-.267 0-.697-.345-1.163-.345-.467-.931-.995-1.788-1.521-.63-.4-.986-.87-1.15-1.396-.165-.534-.143-1.085-.015-1.645.245-1.07.873-2.11 1.274-2.763.107-.065.037.135-.408.974-.396.751-1.14 2.497-.122 3.854a8.123 8.123 0 01.647-2.876c.564-1.278 1.743-3.504 1.836-5.268.048.036.217.135.289.202.218.133.38.333.59.465.21.201.477.335.876.335.039.003.075.006.11.006.412 0 .73-.134.997-.268.29-.134.52-.334.74-.4h.005c.467-.135.835-.402 1.044-.7zm2.185 8.958c.037.6.343 1.245.882 1.377.588.134 1.434-.333 1.791-.765l.211-.01c.315-.007.577.01.847.268l.003.003c.208.199.305.53.391.876.085.4.154.78.409 1.066.486.527.645.906.636 1.14l.003-.007v.018l-.003-.012c-.015.262-.185.396-.498.595-.63.401-1.746.712-2.457 1.57-.618.737-1.37 1.14-2.036 1.191-.664.053-1.237-.2-1.574-.898l-.005-.003c-.21-.4-.12-1.025.056-1.69.176-.668.428-1.344.463-1.897.037-.714.076-1.335.195-1.814.12-.465.308-.797.641-.984l.045-.022zm-10.814.049h.01c.053 0 .105.005.157.014.376.055.706.333 1.023.752l.91 1.664.003.003c.243.533.754 1.064 1.189 1.637.434.598.77 1.131.729 1.57v.006c-.057.744-.48 1.148-1.125 1.294-.645.135-1.52.002-2.395-.464-.968-.536-2.118-.469-2.857-.602-.369-.066-.61-.2-.723-.4-.11-.2-.113-.602.123-1.23v-.004l.002-.003c.117-.334.03-.752-.027-1.118-.055-.401-.083-.71.043-.94.16-.334.396-.4.69-.533.294-.135.64-.202.915-.47h.002v-.002c.256-.268.445-.601.668-.838.19-.201.38-.336.663-.336zm7.159-9.074c-.435.201-.945.535-1.488.535-.542 0-.97-.267-1.28-.466-.154-.134-.28-.268-.373-.335-.164-.134-.144-.333-.074-.333.109.016.129.134.199.2.096.066.215.2.36.333.292.2.68.467 1.167.467.485 0 1.053-.267 1.398-.466.195-.135.445-.334.648-.467.156-.136.149-.267.279-.267.128.016.034.134-.147.332a8.097 8.097 0 01-.69.468zm-1.082-1.583V5.64c-.006-.02.013-.042.029-.05.074-.043.18-.027.26.004.063 0 .16.067.15.135-.006.049-.085.066-.135.066-.055 0-.092-.043-.141-.068-.052-.018-.146-.008-.163-.065zm-.551 0c-.02.058-.113.049-.166.066-.047.025-.086.068-.14.068-.05 0-.13-.02-.136-.068-.01-.066.088-.133.15-.133.08-.031.184-.047.259-.005.019.009.036.03.03.05v.02h.003z"/></svg>';

  // OS-specific "create a share" mini-guides.
  var GUIDE = {
    win: {
      title: "Create a shared folder on Windows",
      steps: [
        "Make a folder for the logs, e.g. <code>C:\\unraid-logs</code>.",
        "Right-click it \u2192 <b>Properties</b> \u2192 <b>Sharing</b> tab \u2192 <b>Share\u2026</b>",
        "Add your user account, set its permission to <b>Read/Write</b>, click <b>Share</b>.",
        "Note the path it shows, e.g. <code>\\\\PC-NAME\\unraid-logs</code> \u2014 the last part is the share name."
      ],
      warn: "Windows 10/11 block passwordless (guest) sharing by default. Use a Windows user account with a password below \u2014 it's the reliable path. Your Windows sign-in PIN is not the account password; set/confirm the account password if unsure."
    },
    mac: {
      title: "Create a shared folder on macOS",
      steps: [
        "<b>System Settings</b> \u2192 <b>General</b> \u2192 <b>Sharing</b> \u2192 turn on <b>File Sharing</b>.",
        "Click <b>+</b> under Shared Folders and add a folder for the logs.",
        "Select it, set your user to <b>Read & Write</b>.",
        "Click the <b>Options\u2026</b> button and tick <b>Share files and folders using SMB</b>, then enable your account."
      ],
      warn: "macOS requires a user + password for SMB; there is no guest write path. Use your Mac account below."
    },
    linux: {
      title: "Create a Samba share on Linux",
      steps: [
        "Install Samba: <code>sudo apt install samba</code> (or your distro's package).",
        "Make a folder: <code>mkdir -p /srv/unraid-logs</code>.",
        "Add to <code>/etc/samba/smb.conf</code>: a <code>[unraid-logs]</code> block with <code>path=/srv/unraid-logs</code>, <code>writable=yes</code>, <code>valid users=&lt;you&gt;</code>.",
        "Set an SMB password: <code>sudo smbpasswd -a &lt;you&gt;</code>, then <code>sudo systemctl restart smbd</code>."
      ],
      warn: "A valid SMB user + password (smbpasswd) is the reliable path. Guest writes need extra smb.conf tuning and are off by default on most distros."
    }
  };

  // Wizard state
  var S = {
    step: 1,
    os: (boot.config && boot.config.os) || "win",
    host: (boot.config && boot.config.host) || "",
    mode: (boot.config && boot.config.mode) || "user",
    user: (boot.config && boot.config.user) || "",
    pass: "",
    domain: (boot.config && boot.config.domain) || "",
    shares: [],
    share: (boot.config && boot.config.share) || "",
    server: (boot.hostname) || "tower",
    flash: !(boot.config && boot.config.flashBackup === false),   // weekly USB flash backup (on unless turned off)
    busy: false,
    banner: null,        // {ok:bool, msg:string}
    scanned: false
  };

  function el(tag, cls, html) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (html != null) e.innerHTML = html;
    return e;
  }

  function post(action, extra) {
    var body = new URLSearchParams();
    body.set("action", action);
    body.set("csrf_token", boot.csrf || "");
    Object.keys(extra || {}).forEach(function (k) { body.set(k, extra[k]); });
    return fetch(EP, { method: "POST", body: body, headers: { "Accept": "application/json" } })
      .then(function (r) { return r.json(); });
  }

  function authFields() {
    return { host: S.host, mode: S.mode, user: S.user, pass: S.pass, domain: S.domain };
  }

  /* ---------- views ---------- */

  function header() {
    var h = el("div", "bb-head");
    var dark = app && app.classList.contains("bb-dark");
    var mark = el("img", "bb-mark");
    mark.src = "/plugins/blackbox/" + (dark ? "black-box-icon-dark.png" : "black-box-icon.png");
    mark.alt = "Black.Box";
    h.appendChild(mark);
    var t = el("div");
    // Wordmark typed in Arial Black (see .bb-title); "Box" carries the brand orange.
    t.appendChild(el("div", "bb-title", "Black.<span class=\"bb-box\">Box</span>"));
    t.appendChild(el("div", "bb-sub",
      "Live off-box syslog mirroring. Your flash mirror keeps working exactly as today \u2014 Black Box also streams every line to another computer on your network, so a reboot or crash can\u2019t erase the evidence."));
    h.appendChild(t);
    return h;
  }

  function stepper() {
    var names = ["Destination", "Create share", "Connect & test", "Live"];
    var s = el("div", "bb-steps");
    names.forEach(function (nm, i) {
      var n = i + 1;
      var cls = "bb-step" + (n === S.step ? " on" : (n < S.step ? " done" : ""));
      var st = el("div", cls);
      st.appendChild(el("span", "n", n < S.step ? "\u2713" : String(n)));
      st.appendChild(el("span", null, nm));
      st.onclick = function () { if (n < S.step) { S.step = n; render(); } };
      s.appendChild(st);
    });
    return s;
  }

  function banner() {
    if (!S.banner) return null;
    var b = el("div", "bb-banner " + (S.banner.ok ? "ok" : "err"));
    b.appendChild(el("span", "fi", S.banner.ok ? "\u2713" : "\u26A0"));
    b.appendChild(el("span", null, S.banner.msg));
    return b;
  }

  function stepDestination() {
    var p = el("div", "bb-panel");
    p.appendChild(el("h2", null, "Which computer will keep the logs?"));
    p.appendChild(el("div", "lede", "Pick the machine you\u2019ll stream to. We\u2019ll show you how to share a folder on it \u2014 no software to install there."));
    var grid = el("div", "bb-os");
    Object.keys(OS).forEach(function (k) {
      var b = el("button", S.os === k ? "sel" : null);
      b.appendChild(el("div", "ico", OS[k].ico));
      b.appendChild(el("div", "nm", OS[k].nm));
      b.appendChild(el("div", "dt", "SMB share"));
      b.onclick = function () { S.os = k; render(); };
      grid.appendChild(b);
    });
    p.appendChild(grid);
    p.appendChild(actions([null, { label: "Next", primary: true, go: function () { S.step = 2; render(); } }]));
    return p;
  }

  function stepGuide() {
    var g = GUIDE[S.os];
    var p = el("div", "bb-panel");
    p.appendChild(el("h2", null, g.title));
    p.appendChild(el("div", "lede", "Do this once on the " + OS[S.os].nm + " machine, then continue."));
    var box = el("div", "bb-guide");
    var ol = el("ol");
    g.steps.forEach(function (s) { ol.appendChild(el("li", null, s)); });
    box.appendChild(ol);
    p.appendChild(box);
    p.appendChild(el("div", "bb-note warn", "\u26A0\u00A0 " + g.warn));
    p.appendChild(actions([
      { label: "Back", go: function () { S.step = 1; render(); } },
      { label: "I\u2019ve created the share", primary: true, go: function () { S.step = 3; render(); } }
    ]));
    return p;
  }

  function stepConnect() {
    var p = el("div", "bb-panel");
    p.appendChild(el("h2", null, "Connect to the " + OS[S.os].nm + " machine"));
    p.appendChild(el("div", "lede", "Enter the machine\u2019s name or IP, then scan for the folders it\u2019s sharing and pick one. We\u2019ll test that we can write to it before saving."));

    p.appendChild(field("Host name or IP", "host", "text", "e.g. 192.168.0.72 or PC-NAME"));

    // auth mode
    var lab = el("label"); lab.textContent = "Sign-in"; lab.style.cssText = "display:block;font-size:12px;font-weight:600;color:var(--mut);text-transform:uppercase;letter-spacing:.04em;margin:12px 0 5px";
    p.appendChild(lab);
    var radio = el("div", "bb-radio");
    [["user", "Username + password (recommended)"], ["guest", "No password / guest"]].forEach(function (m) {
      var r = el("label", S.mode === m[0] ? "sel" : null, "<span>\u25CF</span> " + m[1]);
      r.onclick = function () { S.mode = m[0]; render(); };
      radio.appendChild(r);
    });
    p.appendChild(radio);

    if (S.mode === "user") {
      var row = el("div", "bb-row");
      row.appendChild(field("Username", "user", "text", "Windows/Mac/Linux account"));
      row.appendChild(field("Password", "pass", "password", ""));
      p.appendChild(row);
      p.appendChild(field("Domain / workgroup (optional)", "domain", "text", "WORKGROUP"));
    } else {
      p.appendChild(el("div", "bb-note warn", "\u26A0\u00A0 Most modern systems refuse guest writes. If the scan fails, switch to username + password."));
    }

    // scan button + results
    var scanBtn = { label: "Scan for shared folders", primary: true, busy: S.busy,
      go: function () { doScan(); } };
    p.appendChild(actions([{ label: "Back", go: function () { S.step = 2; render(); } }, scanBtn]));

    if (S.shares.length) {
      p.appendChild(el("div", "lede", "<b>Shared folders on " + esc(S.host) + ":</b> pick where the log should live."));
      var list = el("div", "bb-shares");
      S.shares.forEach(function (sh) {
        var b = el("button", S.share === sh ? "sel" : null);
        b.appendChild(el("span", "fi", "\uD83D\uDCC1"));
        b.appendChild(el("span", null, esc(sh)));
        b.onclick = function () { S.share = sh; render(); };
        list.appendChild(b);
      });
      p.appendChild(list);
    } else if (S.scanned && !S.busy) {
      p.appendChild(el("div", "lede", "No shares found. Check the guide in the previous step, then scan again."));
    }

    var bn = banner(); if (bn) p.appendChild(bn);

    if (S.share) {
      p.appendChild(flashChoice());
      p.appendChild(actions([null, { label: "Test & continue", primary: true, busy: S.busy,
        go: function () { doTest(); } }]));
    }
    return p;
  }

  function stepLive() {
    var st = boot.status || {};
    var p = el("div");

    // crash card
    if (st.lastCrash) {
      var c = el("div", "bb-crash");
      c.appendChild(el("h3", null, "\u26A0 Last boot followed an unclean shutdown"));
      c.appendChild(el("div", "det", "<b>Probable cause: " + esc(st.lastCrash.cause) + "</b><br>" + esc(st.lastCrash.detail)));
      if (st.lastCrash.evidence && st.lastCrash.evidence.length)
        c.appendChild(el("div", "ev", esc(st.lastCrash.evidence.join("\n"))));
      if (st.lastCrash.preserved)
        c.appendChild(el("div", "bb-note", "Pre-crash log preserved off-box: " + esc(st.lastCrash.preserved)));
      p.appendChild(c);
    }

    // status tiles
    var grid = el("div", "bb-stat");
    grid.appendChild(tile("Off-box streaming", (st.mounted
      ? "<span class='bb-dot on'></span>Live" : "<span class='bb-dot off'></span>Not mounted")));
    var destV = esc((st.host || "?") + " \u2192 " + (st.share || "?"));
    var acct  = st.user ? esc(st.user) : (st.mode === "guest" ? "guest" : "");
    if (acct) destV += "<span class='bb-tsub'>as " + acct + "</span>";
    grid.appendChild(tile("Destination", destV));
    grid.appendChild(tile("Mirrored so far", fmtBytes(st.bytes || 0)));
    grid.appendChild(tile("SMB profile", esc(st.profile || "\u2014")));
    var fb = st.flash || {};
    var flashOn = st.flashOn !== false;
    var fbV = !flashOn ? "<span class='bb-dot off'></span>Off"
      : (fb.when ? fmtAgo(fb.when) + " \u00b7 " + fmtBytes(fb.size || 0)
                 : "<span class='bb-dot off'></span>none yet");
    if (!flashOn && fb.when) fbV += "<span class='bb-tsub'>last one " + fmtAgo(fb.when) + ", still on the share</span>";
    grid.appendChild(tile("USB flash backup", fbV));
    p.appendChild(grid);
    if (flashOn) p.appendChild(el("div", "bb-note warn bb-flashnote", "\u26a0\u00a0 " + FLASH_SECRETS));

    // flow
    var f = el("div", "bb-flow");
    f.appendChild(el("span", "node", "syslog"));
    f.appendChild(el("span", "arr", "\u2192"));
    f.appendChild(el("span", "node", "flash mirror (as today)"));
    f.appendChild(el("span", "arr", "\u2192"));
    f.appendChild(el("span", "node live", st.mounted ? "off-box share (live)" : "off-box share (down)"));
    p.appendChild(f);

    // live tail
    var panel = el("div", "bb-panel");
    panel.appendChild(el("h2", null, "Live log"));
    panel.appendChild(el("div", "lede", "Streaming to <code>" + esc(st.remoteFile || "") + "</code> on the remote machine."));
    var tail = el("div", "bb-tail");
    tail.innerHTML = (st.tail && st.tail.length)
      ? st.tail.map(function (l) {
          return /error|fail|nvme|xfs|reset|critical|machine check/i.test(l)
            ? "<span class='hot'>" + esc(l) + "</span>" : esc(l);
        }).join("\n")
      : "(waiting for the first lines\u2026)";
    panel.appendChild(tail);
    p.appendChild(panel);

    p.appendChild(actions([
      { label: "Reconfigure", go: function () { S.step = 1; S.shares = []; S.scanned = false; render(); } },
      { label: "Refresh", go: function () { refreshStatus(); } },
      { label: flashOn ? "Turn off flash backup" : "Turn on flash backup", go: function () { doFlash(!flashOn); } },
      { label: "Stop & remove", danger: true, go: function () { doRemove(); } }
    ]));
    return p;
  }

  /* ---------- helpers ---------- */

  var FLASH_SECRETS = "The USB flash backup is a full copy of the boot drive. It includes your Unraid license key, " +
    "the password Black Box uses for this share, any SSH or WireGuard keys, and other plugins’ saved passwords. " +
    "Anyone who can open the share can read it.";

  // Setup step: the "also back up the flash drive" choice, on by default.
  function flashChoice() {
    var w = el("label", "bb-check");
    var box = el("input");
    box.type = "checkbox"; box.checked = S.flash;
    box.onchange = function () { S.flash = box.checked; };
    w.appendChild(box);
    var t = el("span");
    t.appendChild(el("b", null, "Also back up the USB flash drive"));
    t.appendChild(document.createTextNode(" to this share, about once a week (the newest 2 are kept), " +
      "with a guide to rebuild the stick on Windows."));
    t.appendChild(el("small", null, FLASH_SECRETS + " You can turn this off later."));
    w.appendChild(t);
    return w;
  }

  function field(label, key, type, ph) {
    var w = el("div", "bb-field");
    w.appendChild(el("label", null, label));
    var i = el("input");
    i.type = type; i.value = S[key] || ""; i.placeholder = ph || "";
    i.oninput = function () { S[key] = i.value; };
    w.appendChild(i);
    return w;
  }

  function tile(k, v) {
    var t = el("div", "bb-tile");
    t.appendChild(el("div", "k", k));
    t.appendChild(el("div", "v", v));
    return t;
  }

  function actions(list) {
    var a = el("div", "bb-actions");
    list.forEach(function (b) {
      if (!b) { a.appendChild(el("span", null, "")).style.flex = "1"; return; }
      var cls = "bb-btn" + (b.primary ? " primary" : "") + (b.danger ? " danger" : "") + (b.ghost ? " ghost" : "");
      var btn = el("button", cls, (b.busy ? "<span class='spin'></span>" : "") + b.label);
      if (b.busy || S.busy) btn.setAttribute("disabled", "");
      btn.onclick = b.go;
      a.appendChild(btn);
    });
    return a;
  }

  function esc(s) { return String(s == null ? "" : s).replace(/[&<>]/g, function (c) {
    return { "&": "&amp;", "<": "&lt;", ">": "&gt;" }[c]; }); }

  function fmtBytes(n) {
    if (!n) return "0 B";
    var u = ["B", "KB", "MB", "GB"], i = 0;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return (i ? n.toFixed(1) : n) + " " + u[i];
  }

  function fmtAgo(ts) {
    var s = Math.max(0, Math.floor(Date.now() / 1000 - ts));
    if (s < 90) return "just now";
    var m = Math.round(s / 60); if (m < 90) return m + "m ago";
    var h = Math.round(m / 60); if (h < 36) return h + "h ago";
    return Math.round(h / 24) + "d ago";
  }

  /* ---------- actions ---------- */

  function doScan() {
    if (!S.host) { S.banner = { ok: false, msg: "Enter the host name or IP first." }; return render(); }
    S.busy = true; S.banner = null; render();
    post("scan", authFields()).then(function (r) {
      S.busy = false; S.scanned = true;
      if (r.ok) { S.shares = r.shares || []; S.banner = { ok: true, msg: "Connected via " + (r.profile ? r.profile.label : "SMB") + ". Found " + S.shares.length + " shared folder(s)." }; }
      else { S.shares = []; S.banner = { ok: false, msg: r.error || "Scan failed." }; }
      render();
    }).catch(function () { S.busy = false; S.banner = { ok: false, msg: "Request failed." }; render(); });
  }

  function doTest() {
    S.busy = true; S.banner = null; render();
    post("test", Object.assign(authFields(), { share: S.share })).then(function (r) {
      S.busy = false;
      if (r.ok) { S.banner = null; doApply(); }
      else { S.banner = { ok: false, msg: (r.stage === "write" ? "" : "") + (r.error || "Test failed.") }; render(); }
    }).catch(function () { S.busy = false; S.banner = { ok: false, msg: "Request failed." }; render(); });
  }

  function doApply() {
    S.busy = true; render();
    post("apply", Object.assign(authFields(), { share: S.share, os: S.os, server: S.server, flash: S.flash ? "1" : "0" }))
      .then(function (r) {
        S.busy = false;
        if (r.ok) { refreshStatus(4); }
        else { S.banner = { ok: false, msg: r.error || "Could not enable." }; render(); }
      }).catch(function () { S.busy = false; S.banner = { ok: false, msg: "Request failed." }; render(); });
  }

  function doRemove() {
    if (!confirm("Stop off-box streaming and remove the saved connection? The flash mirror keeps working.")) return;
    S.busy = true; render();
    post("remove", {}).then(function () {
      S.busy = false; boot.status = { configured: false }; boot.config = {};
      S.step = 1; S.shares = []; S.scanned = false; S.share = ""; render();
    });
  }

  function doFlash(on) {
    var msg = on
      ? "Turn on the weekly USB flash backup?\n\n" + FLASH_SECRETS + "\n\nIf the newest backup is over a week old, one starts now."
      : "Turn off the weekly USB flash backup?\n\nBackups already on the share stay there. Delete them on the other computer if you don’t want them.";
    if (!confirm(msg)) return;
    S.busy = true; render();
    post("flash", { on: on ? "1" : "0" }).then(function (r) {
      S.busy = false;
      if (r.ok) { boot.status = r.status; S.flash = on; if (boot.config) boot.config.flashBackup = on; }
      else alert(r.error || "Could not change the setting.");
      render();
    }).catch(function () { S.busy = false; alert("Request failed."); render(); });
  }

  function refreshStatus(goStep) {
    post("status", {}).then(function (st) {
      boot.status = st;
      if (goStep) S.step = goStep;
      render();
    });
  }

  /* ---------- top-level render ---------- */

  function render() {
    app.innerHTML = "";
    app.appendChild(header());

    var configured = boot.status && boot.status.configured;
    // If already set up and not mid-reconfigure, jump to the live view.
    if (configured && S.step < 4 && !S._reconf) S.step = 4;

    if (S.step === 4 && configured) {
      app.appendChild(stepper());
      app.appendChild(stepLive());
      return;
    }
    S._reconf = true;
    app.appendChild(stepper());
    if (S.step === 1) app.appendChild(stepDestination());
    else if (S.step === 2) app.appendChild(stepGuide());
    else if (S.step === 3) app.appendChild(stepConnect());
    else app.appendChild(stepLive());
  }

  render();
})();
