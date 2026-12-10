/* Soft Signal interactions: calm, role-aware, privacy-preserving UI behaviors with no backend claims. */
(function () {
  const assets = {
    hero: "/manus-storage/safesphere-hero-connection_9320af10.png",
    guardian: "/manus-storage/safesphere-guardian-signal_bdbe0a85.png",
    sos: "/manus-storage/safesphere-sos-location_fb7a655f.png",
    logo: "/manus-storage/safesphere-orbit-shield_0f205bd5.png"
  };

  const state = {
    role: null,
    view: "login",
    notificationsOpen: false,
    notificationCount: 2,
    sosSent: false,
    reportSubmitted: false,
    reportReason: "",
    friends: [
      { name: "Rahul Mehta", initials: "RM", className: "", status: "Online", approved: true },
      { name: "Ananya Rao", initials: "AR", className: "a2 avatar-offline", status: "Last active 18 min ago", approved: true },
      { name: "Mira Shah", initials: "MS", className: "a3", status: "Online", approved: true }
    ],
    requests: [
      { id: "dhiya", name: "Dhiya Patel", initials: "DP", className: "a4", note: "Wants to connect with you", verification: "Verified account" },
      { id: "kabir", name: "Kabir Singh", initials: "KS", className: "a2 avatar-offline", note: "Wants to connect with you", verification: "Verified through class roster" }
    ],
    messages: [
      { author: "Rahul", text: "Hey! Did you finish the homework?", time: "7:35 PM", you: false },
      { author: "You", text: "Almost! I’m doing question 4.", time: "7:36 PM", you: true },
      { author: "Rahul", text: "Same. I can send you my notes after dinner.", time: "7:38 PM", you: false }
    ]
  };

  // Demo links such as ?role=guardian&view=Safety allow each prototype area to be opened directly.
  const demoParams = new URLSearchParams(window.location.search);
  if (["child", "guardian", "emergency"].includes(demoParams.get("role"))) {
    state.role = demoParams.get("role");
    state.view = demoParams.get("view") || (state.role === "guardian" ? "Overview" : state.role === "child" ? "Home" : "Emergency");
  }

  const app = document.getElementById("app");
  const modalRoot = document.getElementById("modal-root");

  function icon(name, className = "") {
    const paths = {
      shield: '<path d="M12 3.2 19 6v5.1c0 4.4-3 7.9-7 9.7-4-1.8-7-5.3-7-9.7V6l7-2.8Z"/><path d="m8.8 11.9 2.1 2.1 4.5-4.7"/>',
      home: '<path d="m3.5 10.4 8.5-7 8.5 7v9.1a1.5 1.5 0 0 1-1.5 1.5H5a1.5 1.5 0 0 1-1.5-1.5v-9.1Z"/><path d="M9.2 21v-6h5.6v6"/>',
      chat: '<path d="M20.5 11.3a8 8 0 0 1-8.4 7.9 8.7 8.7 0 0 1-3-.6L4 20l1.5-4.1a7.6 7.6 0 0 1-1.1-4 8 8 0 0 1 8.4-7.9 8 8 0 0 1 7.7 7.3Z"/><path d="M8 11.8h.01M12 11.8h.01M16 11.8h.01"/>',
      users: '<path d="M16 20v-1.5a4.5 4.5 0 0 0-4.5-4.5h-4A4.5 4.5 0 0 0 3 18.5V20"/><circle cx="9.5" cy="7" r="3.2"/><path d="M17 10a3.1 3.1 0 0 0 0-6.1M21 20v-1.5a4.5 4.5 0 0 0-3-4.2"/>',
      file: '<path d="M14 2.8H6.5A1.5 1.5 0 0 0 5 4.3v15.4a1.5 1.5 0 0 0 1.5 1.5h11a1.5 1.5 0 0 0 1.5-1.5V8.3L14 2.8Z"/><path d="M14 2.8v5.5h5M8.4 13.5h7.2M8.4 17h5.1"/>',
      user: '<circle cx="12" cy="7.5" r="3.5"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>',
      bell: '<path d="M18 9a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M9.8 21h4.4"/>',
      arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
      chevron: '<path d="m9 18 6-6-6-6"/>',
      check: '<path d="m5 12 4.2 4.2L19.5 6"/>',
      alert: '<path d="M10.3 4.1 2.8 17.2A2 2 0 0 0 4.5 20h15a2 2 0 0 0 1.7-2.8L13.7 4.1a2 2 0 0 0-3.4 0Z"/><path d="M12 8.6v4.6M12 16.4h.01"/>',
      sos: '<path d="M12 21a8.7 8.7 0 0 0 8.7-8.7C20.7 7.5 16.8 3.4 12 3.4S3.3 7.5 3.3 12.3A8.7 8.7 0 0 0 12 21Z"/><path d="M12 7.7v5.1M12 16h.01"/>',
      plus: '<path d="M12 5v14M5 12h14"/>',
      send: '<path d="m21 3-7.7 18-3.7-7.3L3 10.3 21 3Z"/><path d="m9.6 13.7 4.6-4.5"/>',
      paperclip: '<path d="m9.5 12.5 5.8-5.8a3.2 3.2 0 1 1 4.5 4.5l-7.5 7.5A5 5 0 1 1 5.2 11l7-7"/>',
      smile: '<circle cx="12" cy="12" r="9"/><path d="M8.2 14.8c1.8 1.8 5.8 1.8 7.6 0M8.5 9.4h.01M15.5 9.4h.01"/>',
      more: '<circle cx="5" cy="12" r="1" fill="currentColor"/><circle cx="12" cy="12" r="1" fill="currentColor"/><circle cx="19" cy="12" r="1" fill="currentColor"/>',
      download: '<path d="M12 3v12M7.5 10.8 12 15.3l4.5-4.5M5 20h14"/>',
      upload: '<path d="M12 16V4M7.5 8.5 12 4l4.5 4.5M5 20h14"/>',
      clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
      activity: '<path d="M3 12h4l2.2-6 4.1 12 2.3-6H21"/>',
      lock: '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
      map: '<path d="m9 18-6 3V6l6-3 6 3 6-3v15l-6 3-6-3Z"/><path d="M9 3v15M15 6v15"/>',
      settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.7l.1.1-2.1 2.1-.1-.1a1.6 1.6 0 0 0-1.7-.3 1.6 1.6 0 0 0-1 1.5v.2h-3v-.2a1.6 1.6 0 0 0-1-1.5 1.6 1.6 0 0 0-1.7.3l-.1.1L7 16.8l.1-.1a1.6 1.6 0 0 0 .3-1.7 1.6 1.6 0 0 0-1.5-1H5.7v-3h.2a1.6 1.6 0 0 0 1.5-1 1.6 1.6 0 0 0-.3-1.7L7 8.2 9.1 6l.1.1a1.6 1.6 0 0 0 1.7.3 1.6 1.6 0 0 0 1-1.5v-.2h3v.2a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.7-.3l.1-.1 2.1 2.1-.1.1a1.6 1.6 0 0 0-.3 1.7 1.6 1.6 0 0 0 1.5 1h.2v3h-.2a1.6 1.6 0 0 0-1.5 1Z"/>',
      logout: '<path d="M10 17l5-5-5-5M15 12H3M21 19V5a2 2 0 0 0-2-2h-6"/>',
      eye: '<path d="M2.6 12s3.4-6 9.4-6 9.4 6 9.4 6-3.4 6-9.4 6-9.4-6-9.4-6Z"/><circle cx="12" cy="12" r="2.5"/>',
      phone: '<path d="M7.2 3.5 4.7 5.2c-.7.5-.9 1.5-.5 2.3 2.8 5.9 6.5 9.5 12.3 12.3.8.4 1.8.2 2.3-.5l1.7-2.5-4.1-3.1-1.9 1.3c-1.8-.9-3.6-2.7-4.5-4.5l1.3-1.9-3.1-4.1Z"/>',
      x: '<path d="m6 6 12 12M18 6 6 18"/>',
      info: '<circle cx="12" cy="12" r="9"/><path d="M12 10.6v5M12 8h.01"/>'
    };
    return `<svg class="icon ${className}" aria-hidden="true" viewBox="0 0 24 24">${paths[name] || paths.info}</svg>`;
  }

  function brand(dark = false) {
    return `<div class="brand ${dark ? "brand-on-dark" : ""}"><img src="${assets.logo}" alt="" /><span>Safe<b>Sphere</b></span></div>`;
  }

  function avatar(initials, className = "") { return `<span class="avatar ${className}" aria-hidden="true">${initials}</span>`; }
  function verified() { return `<span class="verified">${icon("shield", "icon-sm")} Verified</span>`; }
  function chip(kind, text, iconName = "") { return `<span class="chip chip-${kind}">${iconName ? icon(iconName, "icon-sm") : ""}${text}</span>`; }

  function toast(title, text) {
    const root = document.getElementById("toast-root");
    const item = document.createElement("div");
    item.className = "toast";
    item.innerHTML = `${icon("check")}<div><strong>${title}</strong><span>${text}</span></div>`;
    root.appendChild(item);
    setTimeout(() => item.remove(), 3900);
  }

  function closeModal() { modalRoot.innerHTML = ""; }
  function notify(kind = "info") { state.notificationCount = kind === "sos" ? 3 : 2; }

  function loginView() {
    app.innerHTML = `
      <section class="auth-page">
        <div class="auth-visual">
          ${brand(true)}
          <div class="auth-copy">
            <div class="eyebrow">Private communication, supported safety</div>
            <h1 class="h1">A safer way for young people to connect.</h1>
            <p>Guardian-approved contacts, meaningful safety signals, and private conversations that still belong to the child.</p>
          </div>
          <img class="auth-art" src="${assets.hero}" alt="Two children using devices within an illustrated protective communication sphere." />
          <div class="privacy-promise">${icon("lock")}<span><strong>Your privacy matters.</strong><br />SafeSphere shares safety signals and activity summaries, not unrestricted private chats.</span></div>
        </div>
        <div class="auth-form">
          <div class="auth-box">
            <div class="eyebrow">Welcome back</div>
            <h2 class="h2">Sign in to your safe space.</h2>
            <p>Use a demo role to explore the frontend prototype.</p>
            <form id="login-form">
              <div class="field"><label for="email">Email or username</label><input id="email" autocomplete="username" placeholder="alex@example.com" /></div>
              <div class="field"><label for="password">Password</label><input id="password" type="password" autocomplete="current-password" placeholder="••••••••" /></div>
              <div class="auth-options"><label class="check"><input type="checkbox" checked /> Remember me</label><a href="#" data-toast="Password reset links are a demo-only interaction.">Forgot password?</a></div>
              <button class="btn btn-primary" type="submit">Sign in ${icon("arrow", "icon-sm")}</button>
            </form>
            <div class="divider">or explore as</div>
            <div class="demo-label">Demo roles</div>
            <div class="demo-grid">
              <button class="demo-role" data-role="child">${icon("user")}<span>Child<br />Demo</span></button>
              <button class="demo-role" data-role="guardian">${icon("shield")}<span>Guardian<br />Demo</span></button>
              <button class="demo-role" data-role="emergency">${icon("sos")}<span>Emergency<br />Contact</span></button>
            </div>
            <p class="auth-foot">New to SafeSphere? <a href="#" data-toast="Account creation is not connected in this frontend prototype.">Create an account</a></p>
          </div>
        </div>
      </section>`;
  }

  const childNav = [
    ["home", "Home", "Home"], ["chat", "Chats", "Chats"], ["users", "Friends", "Friends"], ["file", "Files", "Files"], ["user", "Profile", "Profile"], ["shield", "Safety", "Safety"]
  ];
  const guardianNav = [
    ["home", "Overview", "Overview"], ["users", "Friend Requests", "Requests"], ["activity", "Activity", "Activity"], ["shield", "Safety Center", "Safety"], ["clock", "Screen Time", "Screen Time"], ["phone", "Emergency Contacts", "Contacts"], ["settings", "Settings", "Settings"]
  ];

  function navMarkup(items, active, cls = "") {
    return `<nav class="${cls}">${items.map(([ic, label, view]) => `<button class="nav-item ${active === view ? "active" : ""}" data-view="${view}">${icon(ic)}<span>${label}</span></button>`).join("")}</nav>`;
  }

  function shell(page, body) {
    const guardian = state.role === "guardian";
    const items = guardian ? guardianNav : childNav;
    const profileName = guardian ? "Priya Sharma" : "Alex Sharma";
    const profileInitials = guardian ? "PS" : "AS";
    const roleLabel = guardian ? "Guardian account" : "Child account";
    app.innerHTML = `
      <section class="app-shell ${guardian ? "guardian-shell" : "child-shell"}">
        <aside class="side-rail">
          ${brand(true)}
          <div class="rail-kicker">${guardian ? "Family safety brief" : "Messages & sharing"}</div>
          ${navMarkup(items, page, "nav-list")}
          <div class="rail-bottom">
            <div class="rail-protection">${icon("shield", "icon-sm")}<strong>${guardian ? "Privacy-preserving oversight" : "Verified connections"}</strong><span>${guardian ? "Signals, not private messages" : "Safety options live in every chat"}</span></div>
            <div class="profile-row">${avatar(profileInitials, guardian ? "avatar-parent" : "")}<div><strong>${profileName}</strong><span>${roleLabel}</span></div><button class="logout" title="Log out" aria-label="Log out" data-action="logout">${icon("logout", "icon-sm")}</button></div>
          </div>
        </aside>
        <div class="main-stage">
          <header class="topbar">
            <div class="topbar-intro"><div class="topbar-brand">${brand(false)}</div><span>${guardian ? "Family safety brief" : "Chats, friends, and homework in one place."}</span></div>
            <div class="topbar-actions"><button class="icon-button" aria-label="Open notifications" data-action="notifications">${icon("bell")} ${state.notificationCount ? '<i class="notification-dot"></i>' : ""}</button>${avatar(profileInitials, guardian ? "avatar-parent" : "")}</div>
          </header>
          <main class="stage-content">${body}</main>
        </div>
        ${navMarkup(guardian ? items.slice(0, 5) : [items[0], items[1], items[2], items[3], items[5]], page, "mobile-nav")}
      </section>`;
    if (state.notificationsOpen) openNotificationPanel();
  }

  function pageHead(eyebrow, title, description, actions = "") {
    return `<div class="page-head"><div><div class="eyebrow">${eyebrow}</div><h1 class="h1">${title}</h1><p>${description}</p></div>${actions ? `<div class="right-actions">${actions}</div>` : ""}</div>`;
  }

  function childHome() {
    shell("Home", `
      ${pageHead("Friday, 23 August", "Good evening, Alex", "You have 3 conversations waiting for you.", '<button class="btn btn-primary" data-view="Chats">'+icon("chat", "icon-sm")+' Open chats</button>')}
      <section class="conversation-hub"><div class="hub-copy"><div class="eyebrow">Your circle</div><h2 class="h2">A few people are around.</h2><p>Pick up a conversation, share a homework file, or say hello.</p></div><div class="hub-people"><div class="hub-orbit orbit-one"></div><div class="hub-orbit orbit-two"></div><div class="hub-person hub-person-r">${avatar("RM", "")}</div><div class="hub-person hub-person-a">${avatar("AR", "a2 avatar-offline")}</div><div class="hub-person hub-person-m">${avatar("MS", "a3")}</div><span class="hub-presence">${icon("chat", "icon-sm")} 3 chats ready</span></div></section>
      <div class="child-home-grid">
        <section class="card section-card home-message-card"><div class="card-heading"><div><h2 class="h2">Chats</h2><span class="muted">Pick up where you left off.</span></div><button class="btn-quiet" data-view="Chats">See all ${icon("arrow", "icon-sm")}</button></div><div class="conversation-list">${conversationRows()}</div></section>
        <aside class="home-side-stack">
          <section class="card section-card compact-request"><div class="card-heading"><div><div class="eyebrow">Friend request</div><h2 class="h3" style="margin-top:5px">Dhiya wants to connect</h2></div>${chip("teal", "New")}</div><div class="request-mini"><div class="request-mini-top">${avatar("DP", "a4")}<div><strong>Dhiya Patel</strong><p>Class 8 · Northbridge School</p><span class="verified">${icon("shield", "icon-sm")} Verified account</span></div></div><div class="mini-actions"><button class="btn btn-teal" data-request="dhiya" data-decision="accept">Accept</button><button class="btn btn-outline" data-request="dhiya" data-decision="decline">Decline</button></div><button class="btn-quiet request-more" data-action="friend-options" data-request="dhiya">More options ${icon("more", "icon-sm")}</button></div></section>
          <div class="quick-actions home-quick"><button class="quick-action" data-view="Friends"><span class="qa-icon">${icon("users", "icon-sm")}</span><strong>Friends</strong><span>See who’s online.</span></button><button class="quick-action" data-view="Files"><span class="qa-icon">${icon("file", "icon-sm")}</span><strong>Files</strong><span>Homework & notes.</span></button></div>
          <div class="subtle-protection">${icon("shield", "icon-sm")}<span><strong>Verified connections</strong> · Safety controls are available inside each chat.</span></div>
        </aside>
      </div>`);
  }

  function conversationRows() {
    const lines = [
      ["RM", "", "Rahul", "Hey! Did you finish the homework?", "2 min ago"], ["AR", "a2 avatar-offline", "Ananya", "I sent you the notes!", "15 min ago"], ["MS", "a3", "Mira", "The project outline looks good.", "Yesterday"]
    ];
    return lines.map(([initials, cl, name, preview, time]) => `<button class="conversation" data-view="Chats">${avatar(initials, cl)}<div class="conv-text"><div class="conv-name">${name} ${name !== "Mira" ? verified() : ""}</div><div class="conv-preview">${preview}</div></div><span class="conv-time">${time}</span></button>`).join("");
  }

  function childChats() {
    shell("Chats", `
      ${pageHead("Messages", "Chats", "Stay in touch, share homework, and pick up the conversation.")}
      <section class="chat-layout">
        <aside class="chat-list"><h2 class="h3">Messages</h2>${conversationRows().replaceAll('data-view="Chats"', 'data-chat="rahul"').replace('class="conversation"', 'class="conversation active"')}</aside>
        <div class="chat-panel">
          <div class="chat-header"><button class="icon-button" aria-label="Back to home" data-view="Home">${icon("chevron", "icon-sm")}</button>${avatar("RM", "")}<div class="chat-header-title"><strong>Rahul Mehta</strong><span><i class="status-dot"></i> Verified contact · Online</span></div><button class="icon-button" aria-label="Safety and help" title="Safety & Help" data-action="chat-safety">${icon("shield", "icon-sm")}</button></div>
          <div class="chat-stream" id="chat-stream"><div class="date-line">Today</div>${renderMessages()}</div>
          <form class="chat-compose" id="message-form"><button class="compose-icon" type="button" aria-label="Attach a file" data-action="attachments">${icon("paperclip", "icon-sm")}</button><button class="compose-icon" type="button" aria-label="Choose an emoji" data-toast="Emoji choices are simulated in this prototype.">${icon("smile", "icon-sm")}</button><input id="message-input" autocomplete="off" aria-label="Type a message" placeholder="Type a message…" /><button class="send-button" type="submit" aria-label="Send message">${icon("send", "icon-sm")}</button></form>
        </div>
      </section>`);
  }

  function renderMessages() {
    return state.messages.map(m => `<div class="message-line ${m.you ? "you" : ""}"><div class="message-bubble">${escapeHtml(m.text)}<span class="message-time">${m.time}</span></div></div>`).join("");
  }

  function childFriends() {
    shell("Friends", `
      ${pageHead("Your people", "Friends", "See who is online and manage new connection requests.", '<button class="btn btn-primary" data-toast="Adding a friend is a simulated action in this prototype.">'+icon("plus", "icon-sm")+' Add a friend</button>')}
      <section class="people-grid">${state.friends.map(friend => `<article class="card person-card"><div class="person-top">${avatar(friend.initials, friend.className)}${chip("safe", friend.status, "activity")}</div><h3 class="h3">${friend.name}</h3><p>Connected on SafeSphere</p>${verified()}<button class="btn btn-outline" data-view="Chats">${icon("chat", "icon-sm")} Send message</button></article>`).join("")}</section>
      <section class="card section-card" style="margin-top:22px"><div class="card-heading"><div><div class="eyebrow">New connections</div><h2 class="h2" style="margin-top:6px">Friend requests</h2></div>${chip("teal", state.requests.length + " pending")}</div><div class="request-grid">${requestCards(false)}</div></section>`);
  }

  function requestCards(guardian) {
    if (!state.requests.length) return '<div class="muted">There are no pending requests right now.</div>';
    return state.requests.map(r => `<article class="card request-card"><div class="request-main">${avatar(r.initials, r.className)}<div><h3 class="h3">${r.name}</h3><p>${r.note}</p></div></div><div class="request-status">${icon("shield", "icon-sm")} ${r.verification}</div><div class="mini-actions"><button class="btn btn-teal" data-request="${r.id}" data-decision="accept">Accept</button><button class="btn btn-outline" data-request="${r.id}" data-decision="decline">Decline</button></div><button class="btn-quiet request-more" data-action="friend-options" data-request="${r.id}">More options ${icon("more", "icon-sm")}</button></article>`).join("");
  }

  function childSafety() {
    shell("Safety", `
      ${pageHead("Privacy & support", "Safety settings", "Personal choices and privacy information for your account.")}
      <div class="safety-layout"><div><section class="card section-card"><div class="eyebrow">In a conversation</div><h2 class="h2" style="margin-top:6px">Help is right where you need it.</h2><p class="muted">Open the shield in any chat to report, block, get safety help, or begin an emergency SOS flow.</p><button class="btn btn-teal" data-view="Chats">${icon("chat", "icon-sm")} Open a chat</button></section><section class="card section-card"><div class="card-heading"><div><div class="eyebrow">Account choices</div><h2 class="h2" style="margin-top:5px">Control who can reach you.</h2></div></div><div class="report-stack"><button class="report-option" data-toast="Blocked users are a demo-only list in this prototype."><span>${icon("x", "icon-sm")} Blocked users</span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-toast="Privacy preferences are a demo-only interaction."><span>${icon("lock", "icon-sm")} Privacy preferences</span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-toast="Emergency contact management is available in a future connected version."><span>${icon("phone", "icon-sm")} Emergency contacts</span>${icon("chevron", "icon-sm")}</button></div></section></div><aside><section class="card section-card"><div class="card-heading"><h2 class="h3">Trust indicators</h2>${chip("safe", "Enabled")}</div><div class="protection-checks"><div>${icon("check", "icon-sm")} Verified account badges</div><div>${icon("check", "icon-sm")} Contextual chat controls</div><div>${icon("check", "icon-sm")} Private conversations stay private</div></div></section><section class="card section-card"><img src="${assets.guardian}" alt="Abstract illustration representing privacy-preserving safety support." style="width:100%;border-radius:14px 14px 14px 4px;background:#eaf4fa" /><div class="eyebrow" style="margin-top:15px">A privacy reminder</div><h2 class="h3" style="margin-top:5px">Guardians do not browse your chats.</h2><p class="muted" style="font-size:12px;margin-bottom:0">Safety events are high-level signals; the conversation content stays private.</p></section></aside></div>`);
  }

  function childFiles() {
    const files = [["file", "", "Mathematics Homework.pdf", "Rahul · Today"], ["file", "ppt", "Science Project.pptx", "Ananya · Yesterday"], ["map", "img", "Physics Diagram.png", "Rahul · 2 days ago"]];
    shell("Files", `${pageHead("Safe educational collaboration", "Files & homework", "Share and receive study materials with approved contacts.", '<button class="btn btn-primary" data-toast="File upload is simulated; no files are sent from this prototype.">'+icon("upload", "icon-sm")+' Upload a file</button>')}<section class="card section-card"><div class="card-heading"><div><h2 class="h2">Recent files</h2><span class="muted">All sharing stays within approved connections.</span></div>${chip("safe", "Protected sharing", "shield")}</div><div class="file-list">${files.map(([ic, cl, title, sub]) => `<div class="file-row"><div class="file-symbol ${cl}">${icon(ic)}</div><div class="file-meta"><strong>${title}</strong><span>${sub}</span></div><div class="file-actions"><button class="icon-button" aria-label="Preview ${title}" data-toast="Preview is a demo-only action.">${icon("eye", "icon-sm")}</button><button class="icon-button" aria-label="Download ${title}" data-toast="Download is a demo-only action.">${icon("download", "icon-sm")}</button></div></div>`).join("")}</div></section>`);
  }

  function childProfile() {
    shell("Profile", `${pageHead("Your account", "Profile & settings", "Choose how your SafeSphere feels and who can help in an emergency.")}<div class="guardian-lower"><section class="card section-card"><div style="display:flex;gap:14px;align-items:center">${avatar("AS", "")}<div><h2 class="h2">Alex Sharma</h2><p class="muted" style="margin:3px 0 0">Child account · Protected</p></div>${chip("safe", "Account secure", "lock")}</div><div class="report-stack" style="margin-top:22px">${["Profile", "Privacy", "Notifications", "Blocked users", "Emergency contacts", "Safety preferences"].map(x => `<button class="report-option" data-toast="${x} settings are a prototype placeholder."><span>${icon(x === "Privacy" ? "lock" : x === "Notifications" ? "bell" : x === "Emergency contacts" ? "phone" : "settings", "icon-sm")} ${x}</span>${icon("chevron", "icon-sm")}</button>`).join("")}</div></section><aside class="card section-card"><div class="eyebrow">Your safety choices</div><h2 class="h2" style="margin-top:6px">Help should never be hard to find.</h2><p class="muted">You can update emergency contacts with your guardian, adjust notifications, or visit the Safety Center whenever something feels uncomfortable.</p><button class="btn btn-teal" data-view="Safety">${icon("shield", "icon-sm")} Open Safety Center</button></aside></div>`);
  }

  function guardianOverview() {
    shell("Overview", `
      ${pageHead("Friday, 23 August", "Good evening, Mrs. Sharma", "Here’s Alex’s privacy-preserving safety overview.", '<button class="btn btn-outline" data-view="Safety">'+icon("shield", "icon-sm")+' Review safety center</button>')}
      <div class="guardian-main"><section class="metric-grid">${metric("clock", "Screen time", "3h 42m", "12% this week", false)}${metric("users", "Approved contacts", "8", "1 pending", false)}${metric("shield", "Safety events", state.reportSubmitted ? "3" : "2", state.reportSubmitted ? "New report received" : "Needs attention", true)}${metric("sos", "Emergency alerts", state.sosSent ? "1" : "0", state.sosSent ? "New alert" : "This week", state.sosSent)}</section>
      <div class="guardian-overview-grid"><section class="card chart-card"><div class="card-heading"><div><h2 class="h2">Weekly activity</h2><p>Private message content is not included in this overview.</p></div>${chip("teal", "7-day view", "activity")}</div><div class="bar-chart">${[[42,"Mon"],[64,"Tue"],[57,"Wed"],[76,"Thu"],[68,"Fri"],[38,"Sat"],[32,"Sun"]].map(([v, day], i) => `<div class="bar-group ${i===4 ? "today" : ""}"><span class="bar-value">${Math.round(v/20)}h ${v%20}m</span><i class="bar" style="height:${v}%"></i><span>${day}</span></div>`).join("")}</div></section><section class="card section-card"><div class="card-heading"><div><h2 class="h2">Activity summary</h2><span class="muted">A short, useful brief</span></div></div><div class="activity-feed">${activity("check", "New friend request", "Dhiya requested to connect with Alex", false)}${activity("file", "2 files shared", "Approved study materials exchanged", false)}${activity("clock", "3h 42m screen time", "Within the family’s weekly target", false)}${state.reportSubmitted ? activity("alert", "User report received", "Alex submitted a ${state.reportReason.toLowerCase()} report", true) : activity("alert", "Safety event detected", "A high-level concern requires review", true)}</div></section></div>
      <div class="guardian-lower"><section class="card section-card"><div class="card-heading"><div><div class="eyebrow">Actionable safety signal</div><h2 class="h2" style="margin-top:5px">One event needs your attention.</h2></div><button class="btn-quiet" data-view="Safety">See all ${icon("arrow", "icon-sm")}</button></div><div class="event-strip"><div class="event-icon">${icon("alert")}</div><div><strong>Potential grooming pattern</strong><span>Today, 7:42 PM · Review recommended</span></div></div><p class="muted" style="font-size:12px;line-height:1.55">SafeSphere would explain the high-level contextual safety signal without exposing Alex’s private conversation content.</p><button class="btn btn-outline" data-action="event-detail">View safety signal</button></section><aside class="card privacy-panel"><h2 class="h3">Privacy-Preserving Protection</h2><p>Guardians receive meaningful safety signals and activity summaries—not unrestricted chat access.</p><div class="privacy-flow"><div>Private conversation</div>${icon("arrow", "icon-sm")}<div>Safety signal</div></div></aside></div></div>`);
  }

  function metric(ic, label, value, trend, attention) { return `<article class="card metric-card"><div class="metric-label">${icon(ic, "icon-sm")}${label}</div><div class="metric-value">${value}</div><div class="metric-trend ${attention ? "attention" : ""}">${attention ? icon("alert", "icon-sm") : icon("check", "icon-sm")}${trend}</div></article>`; }
  function activity(ic, title, desc, warn) { return `<div class="activity-item"><div class="activity-icon ${warn ? "warn" : ""}">${icon(ic, "icon-sm")}</div><div><strong>${title}</strong><span>${desc}</span></div></div>`; }

  function guardianRequests() {
    shell("Requests", `${pageHead("Safety review queue", "Contact checks", "Normal friend requests are accepted or declined in Alex’s app. This area shows the separate verification state when attention is needed.")}<section class="card section-card"><div class="card-heading"><div><h2 class="h2">Verification status</h2><span class="muted">Review only the safety context, never private conversation content.</span></div>${chip("teal", state.requests.length + " to review")}</div>${state.requests.length ? state.requests.map(r => `<article class="guardian-request"><div>${avatar(r.initials, r.className)}</div><div><h3 class="h3">${r.name}</h3><p>Alex received a connection request.</p><div class="request-detail">${icon("shield", "icon-sm")} ${r.verification} · no private messages shown</div></div><div class="mini-actions"><button class="btn btn-teal" data-toast="Verification review is a demo-only action.">Review status</button><button class="btn btn-outline" data-toast="Contact restriction is a demo-only action.">Restrict</button></div></article>`).join("") : '<p class="muted">No verification reviews are waiting right now.</p>'}</section>`);
  }

  function guardianActivity() {
    shell("Activity", `${pageHead("Family brief", "Activity", "A clear record of safe, approved activity—without private messages.")}<div class="guardian-overview-grid"><section class="card chart-card"><div class="card-heading"><div><h2 class="h2">Weekly activity</h2><p>Screen time and approved connection activity.</p></div>${chip("teal", "Alex")}</div><div class="bar-chart">${[[48,"Mon"],[55,"Tue"],[62,"Wed"],[81,"Thu"],[67,"Fri"],[45,"Sat"],[35,"Sun"]].map(([v, day]) => `<div class="bar-group"><span class="bar-value">${Math.round(v/20)}h</span><i class="bar" style="height:${v}%"></i><span>${day}</span></div>`).join("")}</div></section><section class="card section-card"><div class="card-heading"><h2 class="h2">Recent activity</h2></div><div class="activity-feed">${activity("users", "Contact approved", "Rahul remains an approved contact", false)}${activity("file", "File shared", "Science Project.pptx sent to Ananya", false)}${activity("shield", "Protection active", "No change to Alex’s privacy preferences", false)}${activity("alert", "Safety event", "A contextual safety signal was raised", true)}</div></section></div>`);
  }

  function guardianSafety() {
    const userReport = state.reportSubmitted ? `<article class="card event-card"><div class="severity-mark medium">${icon("alert", "icon-sm")}</div><div><h3>User report: ${state.reportReason}</h3><p>Submitted by Alex · Safety team review pending · Conversation content remains private</p></div>${chip("amber", "Attention")}<button class="btn btn-outline" data-toast="The report details are intentionally high-level in this guardian view.">Review summary</button></article>` : "";
    shell("Safety", `${pageHead("Privacy-preserving intelligence", "Safety Center", "Review meaningful safety signals and choose the next appropriate step.", '<button class="btn btn-outline" data-action="event-detail">'+icon("eye", "icon-sm")+' How signals work</button>')}<div class="event-list"><article class="card event-card"><div class="severity-mark">${icon("alert", "icon-sm")}</div><div><h3>Potential grooming concern</h3><p>Detected today, 7:42 PM · Verified contact · Requires review</p></div>${chip("coral", "Requires review")}<button class="btn btn-outline" data-action="event-detail">Review event</button></article>${userReport}<article class="card event-card"><div class="severity-mark medium">${icon("alert", "icon-sm")}</div><div><h3>Possible cyberbullying</h3><p>Detected yesterday · High-level signal · Resolved</p></div>${chip("amber", "Attention")}<button class="btn btn-outline" data-toast="This resolved event is kept as a brief summary; no private messages are shown.">Review summary</button></article><article class="card event-card"><div class="severity-mark low">${icon("check", "icon-sm")}</div><div><h3>Contact safety check completed</h3><p>Verification status refreshed · No action needed</p></div>${chip("safe", "Informational")}<button class="btn btn-outline" data-toast="This informational event requires no action.">View status</button></article></div><div class="guardian-lower" style="margin-top:22px"><section class="card privacy-panel"><h2 class="h3">Private conversations stay private.</h2><p>SafeSphere surfaces safety-related metadata, reports, and contextual signals—not chat logs.</p><div class="privacy-flow"><div>Conversation</div>${icon("arrow", "icon-sm")}<div>Actionable signal</div></div></section><section class="card section-card"><div class="eyebrow">What you can do</div><h2 class="h2" style="margin-top:6px">Respond with care.</h2><p class="muted">Review the safety event, restrict the contact, block the contact, or resolve the event. Choose the next step using the high-level context available here.</p><button class="btn btn-teal" data-toast="Contact review is a demo-only action in this prototype.">Review contact</button></section></div>`);
  }

  function guardianScreenTime() {
    shell("Screen Time", `${pageHead("Balanced connection", "Screen time", "See a high-level view of time spent in SafeSphere.")}<div class="guardian-overview-grid"><section class="card screen-time-visual"><div class="eyebrow" style="color:#8be3d4">Today’s connected time</div><h2 class="h2" style="margin-top:5px">On track with family goals.</h2><p>3h 42m across approved chats and shared study files.</p><div class="time-ring"><div class="time-ring-inner"><div><strong>3h 42m</strong><span>of 5h 40m goal</span></div></div></div></section><section class="card section-card"><div class="card-heading"><h2 class="h2">Healthy pattern</h2>${chip("safe", "Within target")}</div><div class="activity-feed">${activity("check", "Evening limit respected", "22 minutes remaining at 8:00 PM", false)}${activity("chat", "Most-used feature", "Approved chats with school friends", false)}${activity("file", "Study sharing", "47 minutes in homework collaboration", false)}</div></section></div>`);
  }

  function guardianContacts() {
    shell("Contacts", `${pageHead("Support network", "Emergency contacts", "Trusted people who can be alerted through the SOS flow.", '<button class="btn btn-primary" data-toast="Contact management is simulated in this frontend prototype.">'+icon("plus", "icon-sm")+' Add contact</button>')}<section class="people-grid">${[["PS","avatar-parent","Priya Sharma","Guardian · Primary contact"],["VS","a4","Vikram Sharma","Emergency contact"],["MD","a3","Dr. Mehta","School wellness contact"]].map(([i,cl,name,detail]) => `<article class="card person-card"><div class="person-top">${avatar(i,cl)}${chip("safe", "Verified", "check")}</div><h3 class="h3">${name}</h3><p>${detail}</p><button class="btn btn-outline" data-toast="Contact details are protected in this frontend prototype.">${icon("phone", "icon-sm")} View contact</button></article>`).join("")}</section>`);
  }

  function guardianSettings() {
    shell("Settings", `${pageHead("Family preferences", "Settings", "Manage security, communication and safety choices for this demo account.")}<div class="guardian-lower"><section class="card section-card"><div class="report-stack">${[["Account", "user"],["Child profile", "users"],["Notifications", "bell"],["Emergency contacts", "phone"],["Privacy", "lock"],["Security", "shield"]].map(([x,ic]) => `<button class="report-option" data-toast="${x} settings are a demo-only interaction."><span>${icon(ic, "icon-sm")} ${x}</span>${icon("chevron", "icon-sm")}</button>`).join("")}</div></section><aside class="card section-card"><div class="eyebrow">Security check</div><h2 class="h2" style="margin-top:6px">Your account is protected.</h2><p class="muted">Two-factor authentication is enabled. You’ll be asked to confirm any important change to Alex’s trusted contact network.</p>${chip("safe", "2FA enabled", "check")}</aside></div>`);
  }

  function emergencyView() {
    const content = state.sosSent ? `<div class="emergency-body"><div class="emergency-copy"><div class="eyebrow">Emergency alert received</div><h1 class="h1">Alex has triggered an SOS.</h1><p>A guardian and listed emergency contacts have been notified. The details below are a simulated alert for this frontend prototype.</p><div class="emergency-detail">${icon("clock", "icon-sm")}<div><span>Time</span><strong>8:42 PM</strong></div></div><div class="emergency-detail">${icon("map", "icon-sm")}<div><span>Location</span><strong>Shared by user</strong></div></div><div class="emergency-detail">${icon("phone", "icon-sm")}<div><span>Emergency phone</span><strong>+91 98765 43210</strong></div></div><div class="emergency-actions"><button class="btn btn-primary" data-toast="Location viewing is simulated in this prototype.">${icon("map", "icon-sm")} View location</button><button class="btn btn-outline" data-toast="Calling is not available in this frontend prototype.">${icon("phone", "icon-sm")} Call Alex</button></div></div><div class="emergency-map"><img src="${assets.sos}" alt="Abstract map card showing a protected shared location pin." /></div></div>` : `<div class="empty-emergency"><div class="empty-icon">${icon("shield")}</div><div class="eyebrow">No current emergency alerts</div><h1 class="h1" style="margin-top:8px">Your emergency view is ready.</h1><p>When an SOS is sent, this view will show the alert time, shared location status, and options to respond. Use the demo action to preview it.</p><button class="btn btn-teal" data-action="demo-emergency">${icon("sos", "icon-sm")} Preview an SOS alert</button></div>`;
    app.innerHTML = `<section class="emergency-page"><div class="emergency-frame"><header class="emergency-head">${brand(true)}<span class="emergency-status">${state.sosSent ? "SOS ACTIVE" : "EMERGENCY CONTACT"}</span></header>${content}<div style="padding:14px 26px;color:#71808f;background:#f7fafb;border-top:1px solid #e5eef2;font-size:11px">This screen is a visual frontend prototype. It does not place calls, share location, or notify real contacts.</div></div></section>`;
  }

  function render() {
    if (!state.role || state.view === "login") return loginView();
    if (state.role === "emergency") return emergencyView();
    const pages = state.role === "guardian" ? { Overview: guardianOverview, Requests: guardianRequests, Activity: guardianActivity, Safety: guardianSafety, "Screen Time": guardianScreenTime, Contacts: guardianContacts, Settings: guardianSettings } : { Home: childHome, Chats: childChats, Friends: childFriends, Safety: childSafety, Files: childFiles, Profile: childProfile };
    (pages[state.view] || (state.role === "guardian" ? guardianOverview : childHome))();
  }

  function openNotificationPanel() {
    const old = document.querySelector(".notification-panel");
    if (old) old.remove();
    const sosNotice = state.sosSent ? `<div class="notice"><div class="notice-icon sos">${icon("sos", "icon-sm")}</div><div><strong>SOS alert sent</strong><span>Guardian and emergency contact notified.</span></div></div>` : "";
    document.body.insertAdjacentHTML("beforeend", `<section class="notification-panel" role="dialog" aria-label="Notifications"><div class="card-heading"><h2 class="h3">Notifications</h2><button class="btn-quiet" data-action="clear-notifications">Mark read</button></div>${sosNotice}<div class="notice"><div class="notice-icon">${icon("users", "icon-sm")}</div><div><strong>New friend request</strong><span>Dhiya wants to connect with Alex.</span></div></div><div class="notice"><div class="notice-icon alert">${icon("shield", "icon-sm")}</div><div><strong>Safety event</strong><span>A potential safety concern requires attention.</span></div></div></section>`);
  }

  function showSosConfirm() {
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal" role="dialog" aria-modal="true" aria-labelledby="sos-title"><div class="modal-icon">${icon("sos")}</div><div class="eyebrow" style="color:#c43b44">Emergency SOS</div><h2 class="h2" id="sos-title" style="margin-top:6px">Are you in immediate danger?</h2><p>Sending an SOS will notify your guardian and configured emergency contacts.</p><div class="modal-note">${icon("map", "icon-sm")}<span>Your location can also be shared if location sharing is enabled. This demo does not access your location.</span></div><div class="modal-actions"><button class="btn btn-outline" data-close-modal="true">Cancel</button><button class="btn btn-danger" data-action="send-sos">${icon("sos", "icon-sm")} Send SOS</button></div></section></div>`;
  }

  function sendSos() {
    state.sosSent = true; notify("sos");
    modalRoot.innerHTML = `<div class="modal-backdrop"><section class="modal sos-sent" role="dialog" aria-modal="true"><div class="modal-icon">${icon("sos")}</div><div class="eyebrow" style="color:#c43b44">Emergency support activated</div><h2 class="h2" style="margin-top:7px">SOS sent</h2><p>Your emergency contacts have been notified. This frontend prototype does not send real alerts or location data.</p><div class="sos-checks"><div class="sos-check">${icon("check", "icon-sm")} Guardian <span style="margin-left:auto;color:#7b929e">Notified · Demo</span></div><div class="sos-check">${icon("check", "icon-sm")} Emergency contacts <span style="margin-left:auto;color:#7b929e">Notified · Demo</span></div><div class="sos-check">${icon("check", "icon-sm")} Location <span style="margin-left:auto;color:#7b929e">Shared · Demo</span></div></div><div class="modal-actions" style="justify-content:center"><button class="btn btn-primary" data-close-modal="true">Return to SafeSphere</button></div></section></div>`;
  }

  function eventDetail() {
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal event-detail" role="dialog" aria-modal="true" aria-labelledby="event-title"><div class="modal-icon">${icon("shield")}</div><div class="eyebrow">High-level safety signal</div><h2 class="h2" id="event-title" style="margin-top:6px">Potential grooming concern</h2><p>Detected today, 7:42 PM. This experience intentionally does not display private message content.</p><div class="event-reason"><strong>Contextual signals:</strong><br />• Repeated requests for personal information<br />• Secrecy-related language patterns<br />• An unusual interaction pattern<br /><br /><strong>Conversation content:</strong> ${icon("lock", "icon-sm")} Private</div><div class="modal-actions"><button class="btn btn-outline" data-close-modal="true">Close</button><button class="btn btn-teal" data-toast="Contact restriction is a demo-only action.">Restrict contact</button></div></section></div>`;
  }

  function chatSafetyMenu() {
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal safety-help-menu" role="dialog" aria-modal="true" aria-labelledby="help-title"><div class="modal-icon" style="color:#138a7a;background:#e4f7f4">${icon("shield")}</div><h2 class="h2" id="help-title">Safety & Help</h2><p>Tools for this conversation with Rahul.</p><div class="report-stack safety-menu-list" style="margin-top:17px"><button class="report-option" data-action="open-report"><span>${icon("alert", "icon-sm")} Report this user</span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-action="open-report" data-report-type="Cyberbullying"><span>${icon("chat", "icon-sm")} Report cyberbullying</span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-action="open-report" data-report-type="Suspicious behavior"><span>${icon("shield", "icon-sm")} Report suspicious behavior</span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-action="block-contact"><span>${icon("x", "icon-sm")} Block user</span>${icon("chevron", "icon-sm")}</button><button class="report-option emergency-option" data-action="sos"><span><i class="safety-menu-icon">${icon("sos", "icon-sm")}</i><span><strong>Emergency SOS</strong><small>Get immediate help</small></span></span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-action="privacy-help"><span>${icon("lock", "icon-sm")} Privacy & safety</span>${icon("chevron", "icon-sm")}</button></div></section></div>`;
  }

  function showAttachmentMenu() {
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal attachment-menu" role="dialog" aria-modal="true" aria-labelledby="attachment-title"><div class="modal-icon" style="color:#138a7a;background:#e4f7f4">${icon("paperclip")}</div><h2 class="h2" id="attachment-title">Share in this chat</h2><p>Choose a safe item to send to Rahul.</p><div class="attachment-grid"><button data-toast="Photo selection is simulated in this prototype.">${icon("map", "icon-sm")}<span>Photo</span></button><button data-toast="Document selection is simulated in this prototype.">${icon("file", "icon-sm")}<span>Document</span></button><button data-toast="Homework sharing is simulated in this prototype.">${icon("file", "icon-sm")}<span>Homework</span></button><button data-toast="File selection is simulated in this prototype.">${icon("upload", "icon-sm")}<span>File</span></button></div></section></div>`;
  }

  function showReportFlow(preselected = "") {
    state.reportReason = preselected;
    const choices = ["Cyberbullying", "Harassment", "Suspicious behavior", "Inappropriate content", "Grooming concern", "Something else"];
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal report-flow" role="dialog" aria-modal="true" aria-labelledby="report-title"><div class="modal-icon" style="color:#a56311;background:#fff3df">${icon("alert")}</div><div class="eyebrow">Conversation report</div><h2 class="h2" id="report-title" style="margin-top:6px">Report Rahul</h2><p>Why are you reporting this user?</p><form id="report-reason-form" class="report-form"><div class="report-choices">${choices.map(choice => `<label class="report-choice"><input type="radio" name="reportReason" value="${choice}" ${preselected === choice ? "checked" : ""} required /><span>${choice}</span></label>`).join("")}</div><div class="modal-actions"><button class="btn btn-outline" type="button" data-close-modal="true">Cancel</button><button class="btn btn-primary" type="submit">Continue ${icon("arrow", "icon-sm")}</button></div></form></section></div>`;
  }

  function showFriendOptions() {
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal" role="dialog" aria-modal="true" aria-labelledby="friend-options-title"><div class="modal-icon" style="color:#138a7a;background:#e4f7f4">${icon("users")}</div><h2 class="h2" id="friend-options-title">Dhiya’s request</h2><p>Manage this connection request in the way that feels right for you.</p><div class="report-stack" style="margin-top:17px"><button class="report-option" data-action="open-report" data-report-type="Something else"><span>${icon("alert", "icon-sm")} Report this account</span>${icon("chevron", "icon-sm")}</button><button class="report-option" data-action="friend-block"><span>${icon("x", "icon-sm")} Block this account</span>${icon("chevron", "icon-sm")}</button></div></section></div>`;
  }

  function showReportDetails() {
    modalRoot.innerHTML = `<div class="modal-backdrop" data-close-modal="true"><section class="modal report-flow" role="dialog" aria-modal="true" aria-labelledby="detail-title"><div class="modal-icon" style="color:#a56311;background:#fff3df">${icon("alert")}</div><div class="eyebrow">${state.reportReason}</div><h2 class="h2" id="detail-title" style="margin-top:6px">Additional information</h2><p>Tell us what happened. Your report becomes a high-level safety event; it does not give guardians unrestricted chat access.</p><form id="report-detail-form" class="report-form"><label class="report-textarea"><span>What happened?</span><textarea id="report-notes" rows="4" placeholder="Share anything that might help the safety team understand the situation."></textarea></label><div class="modal-actions"><button class="btn btn-outline" type="button" data-action="open-report" data-report-type="${state.reportReason}">Back</button><button class="btn btn-primary" type="submit">Submit report</button></div></form></section></div>`;
  }

  function submitReport() {
    state.reportSubmitted = true;
    notify("info");
    modalRoot.innerHTML = `<div class="modal-backdrop"><section class="modal sos-sent" role="dialog" aria-modal="true"><div class="modal-icon" style="background:var(--teal-dark)">${icon("check")}</div><div class="eyebrow">Report received</div><h2 class="h2" style="margin-top:7px">Report submitted</h2><p>Thank you for helping keep SafeSphere safe. The safety system will review this ${state.reportReason.toLowerCase()} report.</p><div class="modal-note">${icon("lock", "icon-sm")}<span>Guardians see a high-level safety event, not your complete private conversation.</span></div><div class="modal-actions" style="justify-content:center"><button class="btn btn-primary" data-close-modal="true">Return to chat</button></div></section></div>`;
  }

  function handleRequest(id, decision) {
    const req = state.requests.find(r => r.id === id);
    if (!req) return;
    state.requests = state.requests.filter(r => r.id !== id);
    if (decision === "accept") { state.friends.push({ name: req.name, initials: req.initials, className: req.className, status: "Just connected", approved: true }); toast("Friend request accepted", `${req.name} is now in your contacts.`); }
    else toast("Request declined", `${req.name} was not added to your contacts.`);
    render();
  }

  function sendMessage() {
    const input = document.getElementById("message-input");
    if (!input) return;
    const text = input.value.trim();
    if (!text) return;
    state.messages.push({ author: "You", text, time: "Now", you: true });
    input.value = "";
    const stream = document.getElementById("chat-stream");
    stream.innerHTML = `<div class="date-line">Today</div>${renderMessages()}`;
    stream.scrollTop = stream.scrollHeight;
    if (/secret|address|parents|where.*live/i.test(text)) state.notificationCount = Math.max(state.notificationCount, 1);
  }

  function escapeHtml(text) { const div = document.createElement("div"); div.textContent = text; return div.innerHTML; }

  document.addEventListener("click", e => {
    const target = e.target.closest("button, a");
    if (e.target.matches("[data-close-modal]") || target?.dataset.closeModal) { closeModal(); return; }
    if (!target) return;
    if (target.tagName === "A") e.preventDefault();
    if (target.dataset.role) { state.role = target.dataset.role; state.view = state.role === "guardian" ? "Overview" : state.role === "child" ? "Home" : "Emergency"; render(); return; }
    if (target.dataset.view) { state.view = target.dataset.view; state.notificationsOpen = false; document.querySelector(".notification-panel")?.remove(); render(); return; }
    if (target.dataset.action === "logout") { state.role = null; state.view = "login"; state.notificationsOpen = false; render(); return; }
    if (target.dataset.action === "notifications") { state.notificationsOpen = !state.notificationsOpen; if (state.notificationsOpen) state.notificationCount = 0; document.querySelector(".notification-panel")?.remove(); if (state.notificationsOpen) openNotificationPanel(); renderTopbarOnly(); return; }
    if (target.dataset.action === "clear-notifications") { state.notificationCount = 0; state.notificationsOpen = false; document.querySelector(".notification-panel")?.remove(); toast("Notifications marked read", "Your notification list is up to date."); return; }
    if (target.dataset.action === "sos") { showSosConfirm(); return; }
    if (target.dataset.action === "send-sos") { sendSos(); return; }
    if (target.dataset.action === "event-detail") { eventDetail(); return; }
    if (target.dataset.action === "chat-safety") { chatSafetyMenu(); return; }
    if (target.dataset.action === "attachments") { showAttachmentMenu(); return; }
    if (target.dataset.action === "open-report") { showReportFlow(target.dataset.reportType || ""); return; }
    if (target.dataset.action === "block-contact") { closeModal(); toast("User blocked", "Rahul has been blocked in this frontend demonstration."); return; }
    if (target.dataset.action === "privacy-help") { closeModal(); toast("Privacy in SafeSphere", "Safety actions are contextual; guardians receive high-level signals, not private chat access."); return; }
    if (target.dataset.action === "friend-options") { showFriendOptions(); return; }
    if (target.dataset.action === "friend-block") { closeModal(); toast("Account blocked", "Dhiya’s request has been removed from your inbox."); return; }
    if (target.dataset.action === "demo-emergency") { state.sosSent = true; render(); return; }
    if (target.dataset.request) { handleRequest(target.dataset.request, target.dataset.decision); return; }
    if (target.dataset.report) { showReportFlow(target.dataset.report); return; }
    if (target.dataset.toast !== undefined) { toast("Prototype interaction", target.dataset.toast); return; }
  });

  function renderTopbarOnly() {
    const dot = document.querySelector(".notification-dot");
    if (state.notificationCount === 0 && dot) dot.remove();
  }

  document.addEventListener("submit", e => {
    if (e.target.id === "login-form") { e.preventDefault(); state.role = "child"; state.view = "Home"; render(); }
    if (e.target.id === "message-form") { e.preventDefault(); sendMessage(); }
    if (e.target.id === "report-reason-form") { e.preventDefault(); const selected = new FormData(e.target).get("reportReason"); if (selected) { state.reportReason = selected; showReportDetails(); } }
    if (e.target.id === "report-detail-form") { e.preventDefault(); submitReport(); }
  });

  render();
})();
