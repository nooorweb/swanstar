<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#2a0408">
  <title>Recharge Legend</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@700;800&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body {
      min-height: 100vh;
      font-family: Nunito, system-ui, sans-serif;
      color: #fff;
      background: #120306;
    }
    .phone {
      width: min(440px, 100%);
      min-height: 100vh;
      margin: 0 auto;
      background: #3b0610;
      padding-bottom: calc(92px + env(safe-area-inset-bottom));
    }
    .hero-wrap { position: relative; line-height: 0; }
    .hero-wrap img, .tabs img, .dock-bg { width: 100%; display: block; }
    .rules-hit {
      position: absolute;
      right: 3%;
      top: 47%;
      width: 20%;
      height: 14%;
      border: 0;
      background: transparent;
      color: transparent;
    }
    .tabs { position: relative; margin-top: -1px; line-height: 0; }
    .tab-hit {
      position: absolute;
      top: 6%;
      height: 78%;
      width: 42%;
      border: 0;
      background: transparent;
      color: transparent;
    }
    .tab-hit.daily { left: 6%; }
    .tab-hit.weekly { right: 6%; }
    .tabs.weekly-on .tab-hit.weekly {
      box-shadow: inset 0 0 0 2px #ffe7a4;
      border-radius: 18px;
    }
    .cards { margin-top: -12px; }
    .tier {
      position: relative;
      width: 100%;
      aspect-ratio: 442 / 404;
      background: url("/uploads/recharge_legend/frame.png") center / 100% 100% no-repeat;
    }
    .tier-body {
      position: absolute;
      left: 12%;
      right: 12%;
      top: 23%;
      bottom: 19%;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
    }
    .meter {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      font-weight: 800;
      font-size: 15px;
      letter-spacing: .2px;
      text-shadow: 0 1px 2px rgba(0,0,0,.45);
    }
    .coin-dot {
      width: 16px;
      height: 16px;
      border-radius: 50%;
      background: radial-gradient(circle at 35% 30%, #fff6d0, #e2b23c 55%, #8a5a10);
      box-shadow: 0 0 0 1px rgba(255, 220, 140, .45);
    }
    .bar {
      width: 86%;
      height: 4px;
      margin: 10px 0 14px;
      border-radius: 99px;
      background: linear-gradient(#2a0a10, #120306);
      box-shadow: 0 0 0 1px rgba(232, 196, 110, .85);
      overflow: hidden;
    }
    .bar span {
      display: block;
      height: 100%;
      width: 0;
      background: linear-gradient(90deg, #8a6414, #ffe7a4);
    }
    .rewards {
      width: 100%;
      display: flex;
      justify-content: center;
      align-items: flex-start;
      gap: 4px;
    }
    .reward { width: 33%; text-align: center; }
    .rewards.single .reward { width: 46%; }
    .reward img {
      width: 86%;
      height: auto;
      display: block;
      margin: 0 auto 4px;
    }
    .reward p {
      margin: 0;
      font-size: 11px;
      font-weight: 800;
      line-height: 1.2;
    }
    .state {
      margin-top: 6px;
      font-size: 11px;
      letter-spacing: .4px;
      text-transform: uppercase;
      color: #ffe7a4;
    }
    .empty, .error {
      margin: 12px 18px;
      text-align: center;
      color: rgba(255, 236, 196, .85);
      font-size: 13px;
    }
    .dock {
      position: fixed;
      left: 50%;
      bottom: 0;
      transform: translateX(-50%);
      width: min(440px, 100%);
      z-index: 5;
      line-height: 0;
    }
    .brand {
      position: absolute;
      left: 3.5%;
      top: 50%;
      width: 13.5%;
      aspect-ratio: 1;
      transform: translateY(-54%);
      border-radius: 50%;
      object-fit: cover;
      border: 2px solid #f0d48a;
      background: #1a0a0c;
    }
    #gold {
      position: absolute;
      left: 28%;
      top: 50%;
      transform: translateY(-58%);
      font-weight: 800;
      font-size: 18px;
      line-height: 1;
      color: #fff;
      text-shadow: 0 1px 2px rgba(0,0,0,.7);
    }
    #rechargeBtn {
      position: absolute;
      right: 4%;
      top: 14%;
      width: 40%;
      height: 68%;
      border: 0;
      background: transparent;
      color: transparent;
    }
    .mask { position: fixed; inset: 0; z-index: 20; background: rgba(0,0,0,.62); }
    .sheet {
      position: fixed;
      left: 50%;
      bottom: 0;
      transform: translateX(-50%);
      width: min(440px, 100%);
      z-index: 21;
      background: linear-gradient(#5c1222, #2a0610);
      border-top: 2px solid #e8c86e;
      border-radius: 18px 18px 0 0;
      padding: 18px 18px calc(22px + env(safe-area-inset-bottom));
    }
    .sheet h2 { margin: 0 0 8px; color: #f3d48a; }
    .sheet li { color: rgba(255,244,220,.92); line-height: 1.45; font-size: 14px; }
    .sheet button, .toast button {
      margin-top: 8px;
      border: 0;
      border-radius: 999px;
      padding: 10px 18px;
      font-weight: 800;
      background: linear-gradient(#fff8dc, #e7c15a);
      color: #5c3708;
    }
    .hidden { display: none !important; }
    .toast {
      position: fixed;
      left: 50%;
      top: 18px;
      transform: translateX(-50%);
      width: min(400px, calc(100% - 24px));
      z-index: 30;
      background: linear-gradient(#6e1830, #3a0c16);
      border: 2px solid #f0d48a;
      border-radius: 16px;
      padding: 14px;
      line-height: 1.4;
    }
    .toast strong { color: #f3d48a; }
  </style>
</head>
<body>
  <div class="phone">
    <div class="hero-wrap">
      <img src="/uploads/recharge_legend/hero.png" alt="Recharge Legend">
      <button class="rules-hit" type="button" id="rulesBtn" aria-label="Rules">Rules</button>
    </div>
    <div class="tabs" id="tabs" role="tablist">
      <img src="/uploads/recharge_legend/tabs.png" alt="">
      <button class="tab-hit daily" type="button" id="tabDaily" role="tab" aria-selected="true">Daily</button>
      <button class="tab-hit weekly" type="button" id="tabWeekly" role="tab" aria-selected="false">Weekly</button>
    </div>
    <div class="cards" id="cards"></div>
    <footer class="dock">
      <img class="dock-bg" src="/uploads/recharge_legend/dock.png" alt="">
      <img class="brand" src="/uploads/logos/logo.jpeg" alt="Swan Star">
      <span id="gold">0</span>
      <button type="button" id="rechargeBtn" aria-label="Recharge">Recharge</button>
    </footer>
  </div>

  <div id="rulesMask" class="mask hidden"></div>
  <section id="rulesSheet" class="sheet hidden" role="dialog" aria-labelledby="rulesTitle">
    <h2 id="rulesTitle">Rules</h2>
    <ul>
      <li>Daily rewards reset at 00:00 Pakistan time. Weekly rewards reset every Monday at 00:00.</li>
      <li>Only coins you recharge count: coin seller transfers and Play Store purchases.</li>
      <li>Daily targets: 50,000,000 · 100,000,000 · 200,000,000. Each one sends Nobility for 3 days.</li>
      <li>Weekly targets: 500,000,000 · 1,000,000,000 · 1,500,000,000. Each one sends a Vehicle for 7 days, Nobility for 10 days, and Headwear for 7 days.</li>
      <li>Rewards are added automatically when your recharge reaches the target. Nobility time stacks. Vehicle and Headwear go to your backpack.</li>
    </ul>
    <button type="button" id="rulesClose">Close</button>
  </section>
  <div id="toast" class="toast hidden" role="status"></div>

  <script>
    var ART = "/uploads/recharge_legend/";
    var tab = (params().get("tab") === "weekly") ? "weekly" : "daily";
    var payload = null;
    var rechargeUrl = "/api-h5/?p=recharge";
    var nobility = [{ kind: "nobility", name: "Nobility", days: 3, label: "Nobility *3 Days" }];
    var weeklyPack = [
      { kind: "vehicle", name: "Vehicle", days: 7, label: "Vehicle *7 Days" },
      { kind: "nobility", name: "Nobility", days: 10, label: "Nobility *10 Days" },
      { kind: "headwear", name: "Headwear", days: 7, label: "Headwear *7 Days" }
    ];
    function tier(coins, rewards) {
      return { coins: coins, target_label: fmt(coins), recharged: 0, reached: false, claimed: false, rewards: rewards };
    }
    var fallback = {
      status: "success",
      user: { gold_coins: 0 },
      user_found: true,
      daily: { tiers: [tier(50000000, nobility), tier(100000000, nobility), tier(200000000, nobility)] },
      weekly: { tiers: [tier(500000000, weeklyPack), tier(1000000000, weeklyPack), tier(1500000000, weeklyPack)] }
    };

    function params() { return new URLSearchParams(location.search); }
    function userId() {
      var q = params();
      return q.get("user_id") || q.get("uid") || q.get("userId") || q.get("id") || "";
    }
    function fmt(n) {
      return Math.round(Number(n) || 0).toLocaleString("en-US");
    }
    function artFor(kind) {
      if (tab === "daily" && kind === "nobility") return ART + "icon_daily_nobility.png";
      if (kind === "vehicle") return ART + "icon_vehicle.png";
      if (kind === "headwear") return ART + "icon_headwear.png";
      return ART + "icon_nobility.png";
    }
    function card(tier) {
      var pct = tier.coins > 0 ? Math.max(0, Math.min(100, (tier.recharged / tier.coins) * 100)) : 0;
      var single = tier.rewards.length < 2;
      var rewards = tier.rewards.map(function (reward) {
        return '<div class="reward"><img src="' + artFor(reward.kind) + '" alt=""><p>' + reward.label + "</p></div>";
      }).join("");
      var state = tier.claimed ? "Received" : (tier.reached ? "Sending reward…" : "");
      return '<article class="tier">' +
        '<div class="tier-body">' +
          '<div class="meter"><i class="coin-dot"></i><span>' + fmt(tier.recharged) + "/" + tier.target_label + "</span></div>" +
          '<div class="bar"><span style="width:' + pct + '%"></span></div>' +
          '<div class="rewards' + (single ? " single" : "") + '">' + rewards + "</div>" +
          (state ? '<div class="state">' + state + "</div>" : "") +
        "</div></article>";
    }
    function showRules(open) {
      document.getElementById("rulesMask").classList.toggle("hidden", !open);
      document.getElementById("rulesSheet").classList.toggle("hidden", !open);
    }
    function showGranted(list) {
      if (!list || !list.length) return;
      var lines = list.map(function (grant) {
        var names = (grant.rewards || []).map(function (r) { return r.label; }).join(", ");
        return "<li>" + (grant.period === "weekly" ? "Weekly" : "Daily") + " " + grant.label + ": " + names + "</li>";
      }).join("");
      var toast = document.getElementById("toast");
      toast.innerHTML = "<strong>Rewards added</strong><ul>" + lines + '</ul><button type="button" id="toastClose">OK</button>';
      toast.classList.remove("hidden");
      document.getElementById("toastClose").onclick = function () { toast.classList.add("hidden"); };
    }
    function render() {
      var block = payload && payload[tab];
      var cards = document.getElementById("cards");
      document.getElementById("gold").textContent = fmt(payload && payload.user && payload.user.gold_coins);
      if (!payload || !block || !block.tiers) {
        cards.innerHTML = '<p class="error">Could not load this event.</p>';
        return;
      }
      var note = "";
      if (userId() && payload.user_found === false) {
        note = '<p class="empty">Open this event from your Swan Star banner so your recharge is counted.</p>';
      }
      cards.innerHTML = note + block.tiers.map(card).join("");
    }
    function setTab(next) {
      tab = next;
      document.getElementById("tabs").classList.toggle("weekly-on", next === "weekly");
      document.getElementById("tabDaily").setAttribute("aria-selected", next === "daily" ? "true" : "false");
      document.getElementById("tabWeekly").setAttribute("aria-selected", next === "weekly" ? "true" : "false");
      render();
    }
    function load() {
      var q = new URLSearchParams();
      q.set("action", "status");
      if (userId()) q.set("user_id", userId());
      fetch("recharge_legend_api.php?" + q.toString(), { cache: "no-store" })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (!data || data.status !== "success") throw new Error("bad");
          payload = data;
          if (data.recharge_url) rechargeUrl = data.recharge_url;
          render();
          showGranted(data.just_granted);
        })
        .catch(function () {
          if (!payload) payload = fallback;
          render();
        });
    }
    document.getElementById("tabDaily").onclick = function () { setTab("daily"); };
    document.getElementById("tabWeekly").onclick = function () { setTab("weekly"); };
    document.getElementById("rulesBtn").onclick = function () { showRules(true); };
    document.getElementById("rulesClose").onclick = function () { showRules(false); };
    document.getElementById("rulesMask").onclick = function () { showRules(false); };
    document.getElementById("rechargeBtn").onclick = function () {
      var id = userId();
      var url = rechargeUrl;
      if (url.indexOf("user_id=") === -1 && id) {
        url += (url.indexOf("?") === -1 ? "?" : "&") + "user_id=" + encodeURIComponent(id);
      }
      try {
        if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
          window.flutter_inappwebview.callHandler("openRecharge", { user_id: id });
        }
      } catch (e) {}
      location.href = url;
    };
    document.addEventListener("visibilitychange", function () {
      if (document.visibilityState === "visible") load();
    });
    window.addEventListener("pageshow", load);
    payload = fallback;
    setTab(tab);
    load();
  </script>
</body>
</html>
